<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\SocialProductPublishJob;
use App\Jobs\SocialSyncJob;
use App\Models\ProductDraft;
use App\Models\SocialAccount;
use App\Models\SocialContent;
use App\Models\Tenant;
use App\Services\SocialImport\DuplicateDetectionService;
use App\Services\SocialImport\SocialImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * SocialContentController
 *
 * API endpoints for "Turn Social Post into Product":
 *
 *   GET    /social-content                      — social content library (tabs: all|instagram|facebook|tiktok)
 *   GET    /social-content/connected-accounts   — connection status per platform
 *   POST   /social-content/sync                 — queue an authorized post sync
 *   GET    /social-content/{id}                 — single post detail
 *   POST   /social-content/{id}/check-duplicates — duplicate pre-check
 *   POST   /social-content/{id}/convert-to-draft — AI extraction -> product draft
 *   POST   /social-content/bulk-convert          — bulk import (drafts only)
 *   GET    /product-drafts                       — drafts awaiting review
 *   PUT    /product-drafts/{id}                  — merchant review/edit of every field
 *   POST   /product-drafts/{id}/publish          — [Create Product] via commerce provider
 *   POST   /product-drafts/{id}/reject           — [Cancel]
 */
class SocialContentController extends Controller
{
    public function __construct(
        protected SocialImportService $importService,
        protected DuplicateDetectionService $duplicateDetection,
    ) {}

    /**
     * Resolve the authenticated user's tenant.
     */
    protected function resolveTenant(): ?Tenant
    {
        return app('tenant') ?? Auth::user()?->tenant ?? Tenant::find(Auth::user()?->tenant_id);
    }

    public function index(Request $request)
    {
        $tenant = $this->resolveTenant();

        if (!$tenant) {
            return response()->json(['status' => 'error', 'message' => 'Tenant not resolved'], 403);
        }

        $query = SocialContent::forTenant($tenant->id)
            ->with(['socialAccount:id,name,account_id,platform_id,tenant_id', 'product:id,name,slug', 'latestImport', 'socialSources']);

        if ($platform = $request->query('platform')) {
            $query->byPlatform(strtolower($platform));
        }

        if ($status = $request->query('conversion_status')) {
            $query->where('conversion_status', $status);
        }

        // Only posts eligible for conversion unless explicitly asked otherwise.
        if ($request->boolean('convertible_only')) {
            $query->where(function ($q) {
                $q->whereNull('conversion_status')
                    ->orWhereIn('conversion_status', [
                        SocialContent::CONVERSION_NONE,
                        SocialContent::CONVERSION_FAILED,
                        SocialContent::CONVERSION_REJECTED,
                    ]);
            });
        }

        $contents = $query->orderByDesc('published_at')->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'status' => 'success',
            'data' => $contents->through(fn ($c) => $this->presentContent($c))->items(),
            'meta' => [
                'current_page' => $contents->currentPage(),
                'last_page' => $contents->lastPage(),
                'per_page' => $contents->perPage(),
                'total' => $contents->total(),
            ],
        ]);
    }

    public function show(SocialContent $socialContent)
    {
        $tenant = $this->resolveTenant();

        if (!$tenant || (int) $socialContent->tenant_id !== (int) $tenant->id) {
            return response()->json(['status' => 'error', 'message' => 'Social content not found'], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => $this->presentContent($socialContent->load(['socialAccount', 'product', 'latestImport', 'socialSources'])),
        ]);
    }

    /**
     * Connection status per platform (Instagram / Facebook / TikTok).
     */
    public function connectedAccounts()
    {
        $tenant = $this->resolveTenant();

        if (!$tenant) {
            return response()->json(['status' => 'error', 'message' => 'Tenant not resolved'], 403);
        }

        $accounts = SocialAccount::where('tenant_id', $tenant->id)
            ->with('platform:id,slug,name')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'name' => $a->name,
                'account_id' => $a->account_id,
                'platform' => strtolower($a->platform?->slug ?? ''),
                'platform_name' => $a->platform?->name,
                'is_connected' => (bool) $a->is_connected,
                'token_expired' => $a->isExpired(),
                'last_synced_at' => $a->last_synced_at?->toIso8601String(),
            ])
            ->groupBy('platform');

        // Tokens are hidden by the model ($hidden) — never serialized here.
        return response()->json([
            'status' => 'success',
            'data' => [
                'instagram' => $accounts->get('instagram', collect())->values(),
                'facebook' => $accounts->get('facebook', collect())->values(),
                'tiktok' => $accounts->get('tiktok', collect())->values(),
            ],
        ]);
    }

    /**
     * Sync health per account (Phase 4 observability).
     *
     * GET /social-content/sync-health?days=7 — latest run per account plus
     * 7-day rollups, so merchants distinguish "nothing new" from "broken".
     */
    public function syncHealth(Request $request)
    {
        $tenant = $this->resolveTenant();

        if (!$tenant) {
            return response()->json(['status' => 'error', 'message' => 'Tenant not resolved'], 403);
        }

        $days = min(30, max(1, (int) $request->query('days', 7)));

        $accounts = SocialAccount::where('tenant_id', $tenant->id)
            ->with('platform:id,slug,name')
            ->get();

        $runs = \App\Models\SocialSyncRun::forTenant($tenant->id)
            ->recent($days)
            ->orderByDesc('created_at')
            ->get()
            ->groupBy('social_account_id');

        $data = $accounts->map(function ($account) use ($runs) {
            $accountRuns = $runs->get($account->id, collect());
            $latest = $accountRuns->first();

            return [
                'account_id' => $account->id,
                'name' => $account->name,
                'platform' => strtolower($account->platform?->slug ?? ''),
                'is_connected' => (bool) $account->is_connected,
                'token_expired' => $account->isExpired(),
                'needs_reconnect' => (bool) (($account->account_information->needs_reconnect ?? false)),
                'last_synced_at' => $account->last_synced_at?->toIso8601String(),
                'latest_run' => $latest ? [
                    'trigger' => $latest->trigger,
                    'status' => $latest->status,
                    'items_found' => $latest->items_found,
                    'items_new' => $latest->items_new,
                    'items_existing' => $latest->items_existing,
                    'error_message' => $latest->error_message,
                    'finished_at' => $latest->finished_at?->toIso8601String(),
                ] : null,
                'rollup_7d' => [
                    'runs' => $accountRuns->count(),
                    'new_items' => $accountRuns->sum('items_new'),
                    'errors' => $accountRuns->where('status', \App\Models\SocialSyncRun::STATUS_ERROR)->count(),
                ],
            ];
        });

        return response()->json(['status' => 'success', 'data' => $data->values()]);
    }

    /**
     * Queue a sync of authorized posts for one connected account.
     */
    public function sync(Request $request)
    {
        $tenant = $this->resolveTenant();

        if (!$tenant) {
            return response()->json(['status' => 'error', 'message' => 'Tenant not resolved'], 403);
        }

        $validated = $request->validate([
            'platform' => 'required|in:instagram,facebook,tiktok',
            'account_id' => 'required|integer',
        ]);

        $account = SocialAccount::where('id', $validated['account_id'])
            ->where('tenant_id', $tenant->id)
            ->first();

        if (!$account) {
            return response()->json([
                'status' => 'error',
                'message' => 'Account not found or not authorized for this workspace',
            ], 404);
        }

        // Large imports must run through the queue, never synchronously.
        SocialSyncJob::dispatch($tenant, $account->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Social content sync queued',
        ]);
    }

    /**
     * Duplicate pre-check before conversion.
     */
    public function checkDuplicates(SocialContent $socialContent)
    {
        $tenant = $this->resolveTenant();

        if (!$tenant || (int) $socialContent->tenant_id !== (int) $tenant->id) {
            return response()->json(['status' => 'error', 'message' => 'Social content not found'], 404);
        }

        $result = $this->duplicateDetection->check($socialContent);

        return response()->json([
            'status' => 'success',
            'data' => [
                'has_duplicates' => $result['has_duplicates'],
                'matches' => $result['matches']->values(),
            ],
        ]);
    }

    /**
     * "Turn into Product" — duplicate check then queued AI extraction.
     */
    public function convertToDraft(Request $request, SocialContent $socialContent)
    {
        $tenant = $this->resolveTenant();

        if (!$tenant) {
            return response()->json(['status' => 'error', 'message' => 'Tenant not resolved'], 403);
        }

        // Tenant isolation: never reveal or act on another tenant's post.
        if ((int) $socialContent->tenant_id !== (int) $tenant->id) {
            return response()->json(['status' => 'error', 'message' => 'Social content not found'], 404);
        }

        $force = $request->boolean('force');

        $outcome = $this->importService->convertToDraft($tenant, $socialContent, $force);

        $httpStatus = match ($outcome['status']) {
            'success' => 200,
            'duplicate' => 409,
            default => 400,
        };

        return response()->json($outcome, $httpStatus);
    }

    /**
     * Bulk import: select multiple posts -> multiple product drafts.
     */
    public function bulkConvert(Request $request)
    {
        $tenant = $this->resolveTenant();

        if (!$tenant) {
            return response()->json(['status' => 'error', 'message' => 'Tenant not resolved'], 403);
        }

        $validated = $request->validate([
            'social_content_ids' => 'required|array|min:1|max:50',
            'social_content_ids.*' => 'integer',
        ]);

        $results = $this->importService->bulkConvert($tenant, $validated['social_content_ids']);

        return response()->json([
            'status' => 'success',
            'message' => "{$results['queued']} draft(s) queued, {$results['duplicates']} duplicate(s), {$results['skipped']} skipped",
            'data' => $results,
        ]);
    }

    public function productDrafts(Request $request)
    {
        $tenant = $this->resolveTenant();

        if (!$tenant) {
            return response()->json(['status' => 'error', 'message' => 'Tenant not resolved'], 403);
        }

        $drafts = ProductDraft::forTenant($tenant->id)
            ->with(['socialContent:id,platform,caption,permalink,thumbnail_url,media_url'])
            ->when($request->query('status'), fn ($q, $s) => $q->byStatus($s))
            ->latest()
            ->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'status' => 'success',
            'data' => $drafts->items(),
            'meta' => [
                'current_page' => $drafts->currentPage(),
                'last_page' => $drafts->lastPage(),
                'per_page' => $drafts->perPage(),
                'total' => $drafts->total(),
            ],
        ]);
    }

    public function showDraft(ProductDraft $productDraft)
    {
        $tenant = $this->resolveTenant();

        if (!$tenant || (int) $productDraft->tenant_id !== (int) $tenant->id) {
            return response()->json(['status' => 'error', 'message' => 'Product draft not found'], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => array_merge($productDraft->toArray(), [
                'field_states' => $productDraft->field_states,
                'missing_fields' => $productDraft->missing_fields,
                'confidence_level' => $productDraft->confidence_level,
            ]),
        ]);
    }

    /**
     * Merchant review/edit: every AI-generated field can be modified.
     */
    public function updateDraft(Request $request, ProductDraft $productDraft)
    {
        $tenant = $this->resolveTenant();

        if (!$tenant || (int) $productDraft->tenant_id !== (int) $tenant->id) {
            return response()->json(['status' => 'error', 'message' => 'Product draft not found'], 404);
        }

        if ($productDraft->status === ProductDraft::STATUS_REJECTED) {
            return response()->json(['status' => 'error', 'message' => 'Draft was rejected'], 400);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'sometimes|nullable|string',
            'short_description' => 'sometimes|nullable|string|max:500',
            'category' => 'sometimes|nullable|string|max:191',
            'subcategory' => 'sometimes|nullable|string|max:191',
            'brand' => 'sometimes|nullable|string|max:191',
            'price' => 'sometimes|nullable|numeric|min:0',
            'sale_price' => 'sometimes|nullable|numeric|min:0',
            'currency' => 'sometimes|nullable|string|size:3',
            'sku' => 'sometimes|nullable|string|max:100',
            'stock' => 'sometimes|nullable|integer|min:0',
            'video' => 'sometimes|nullable|string|max:2048',
            'images' => 'sometimes|array',
            'images.*' => 'string',
            'variants' => 'sometimes|array',
            'tags' => 'sometimes|array',
            'attributes' => 'sometimes|array',
            'sizes' => 'sometimes|array',
            'colors' => 'sometimes|array',
            'keywords' => 'sometimes|array',
            'hashtags' => 'sometimes|array',
            'seo_title' => 'sometimes|nullable|string|max:255',
            'seo_description' => 'sometimes|nullable|string|max:500',
            'alt_text' => 'sometimes|nullable|string|max:255',
        ]);

        $productDraft->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Draft updated',
            'data' => array_merge($productDraft->fresh()->toArray(), [
                'missing_fields' => $productDraft->fresh()->missing_fields,
            ]),
        ]);
    }

    /**
     * [Create Product] — apply any API-supplied field edits, then publish
     * through the commerce provider (queued). Same contract as the web
     * review screen: edits shipped with the call must be saved first.
     */
    public function publishDraft(Request $request, ProductDraft $productDraft)
    {
        $tenant = $this->resolveTenant();

        if (!$tenant || (int) $productDraft->tenant_id !== (int) $tenant->id) {
            return response()->json(['status' => 'error', 'message' => 'Product draft not found'], 404);
        }

        if ($productDraft->status === ProductDraft::STATUS_REJECTED) {
            return response()->json(['status' => 'error', 'message' => 'Draft was rejected'], 400);
        }

        $editable = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|nullable|string',
            'short_description' => 'sometimes|nullable|string|max:500',
            'category' => 'sometimes|nullable|string|max:191',
            'subcategory' => 'sometimes|nullable|string|max:191',
            'brand' => 'sometimes|nullable|string|max:191',
            'price' => 'sometimes|nullable|numeric|min:0',
            'sale_price' => 'sometimes|nullable|numeric|min:0',
            'currency' => 'sometimes|nullable|string|size:3',
            'sku' => 'sometimes|nullable|string|max:100',
            'stock' => 'sometimes|nullable|integer|min:0',
            'video' => 'sometimes|nullable|string|max:2048',
            'seo_title' => 'sometimes|nullable|string|max:255',
            'seo_description' => 'sometimes|nullable|string|max:500',
            'alt_text' => 'sometimes|nullable|string|max:255',
        ]);

        if (!empty($editable)) {
            $productDraft->update($editable);
            $productDraft->refresh();
        }

        // Required-field gate BEFORE queueing.
        if (!$productDraft->isComplete()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot publish: required fields missing (' . implode(', ', $productDraft->missing_fields) . ')',
                'missing_fields' => $productDraft->missing_fields,
            ], 422);
        }

        $productDraft->update(['status' => ProductDraft::STATUS_APPROVED]);

        SocialProductPublishJob::dispatch($tenant, $productDraft->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Product publication queued',
            'product_draft_id' => $productDraft->id,
        ]);
    }

    /**
     * [Cancel] — merchant rejects the generated draft.
     */
    public function rejectDraft(ProductDraft $productDraft)
    {
        $tenant = $this->resolveTenant();

        if (!$tenant || (int) $productDraft->tenant_id !== (int) $tenant->id) {
            return response()->json(['status' => 'error', 'message' => 'Product draft not found'], 404);
        }

        $this->importService->rejectDraft($productDraft);

        return response()->json([
            'status' => 'success',
            'message' => 'Draft rejected',
        ]);
    }

    /**
     * Import analytics (section 26).
     */
    public function analytics(Request $request)
    {
        $tenant = $this->resolveTenant();

        if (!$tenant) {
            return response()->json(['status' => 'error', 'message' => 'Tenant not resolved'], 403);
        }

        $days = min(365, max(1, (int) $request->query('days', 30)));

        return response()->json([
            'status' => 'success',
            'data' => $this->importService->getStats($tenant->id, $days),
        ]);
    }

    protected function presentContent(SocialContent $content): array
    {
        return [
            'id' => $content->id,
            'uid' => $content->uid,
            'platform' => $content->platform,
            'platform_label' => $content->platformLabel(),
            'merchant_account' => $content->socialAccount?->name,
            'post_type' => $content->post_type,
            'caption' => $content->caption,
            'thumbnail_url' => $content->thumbnail_url ?: $content->media_url,
            'media_url' => $content->media_url,
            'media_storage' => $content->media_storage,
            'permalink' => $content->permalink,
            'published_at' => $content->published_at?->toIso8601String(),
            'sync_status' => $content->sync_status,
            'conversion_status' => $content->conversion_status,
            'is_converted' => $content->isConverted(),
            'can_convert' => $content->isAwaitingConversion(),
            'product' => $content->product ? [
                'id' => $content->product->id,
                'name' => $content->product->name,
                'slug' => $content->product->slug,
            ] : null,
            // Source provenance: answers "which social post created this
            // product?" straight from the library payload.
            'source' => $content->socialSources->map(fn ($s) => [
                'product_id' => $s->product_id,
                'platform' => $s->platform,
                'external_media_id' => $s->external_media_id,
                'social_content_id' => $s->social_media_item_id,
            ])->values()->all(),
            'import' => $content->latestImport ? [
                'id' => $content->latestImport->id,
                'status' => $content->latestImport->status,
                'product_url' => $content->latestImport->product_url,
            ] : null,
            'duplicate_matches' => $content->duplicate_matches,
        ];
    }
}