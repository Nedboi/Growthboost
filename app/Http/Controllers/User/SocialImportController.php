<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Jobs\SocialProductPublishJob;
use App\Models\ProductDraft;
use App\Models\SocialAccount;
use App\Models\SocialContent;
use App\Services\SocialImport\DuplicateDetectionService;
use App\Services\SocialImport\SocialImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * SocialImportController
 *
 * Web dashboard experience for "Turn Social Post into Product":
 *
 *   Products → + Add Product → Import from Social
 *     ├─ Social Content Library (tabs: All / Instagram / Facebook / TikTok)
 *     └─ Product Draft review screen ([Save Draft] [Edit] [Create Product] [Cancel])
 */
class SocialImportController extends Controller
{
    public function __construct(
        protected SocialImportService $importService,
        protected DuplicateDetectionService $duplicateDetection,
    ) {}

    /**
     * Social Content Library.
     */
    public function index(Request $request)
    {
        $tenantId = auth()->user()->tenant_id;

        $platform = strtolower((string) $request->query('platform', ''));

        $contents = SocialContent::forTenant($tenantId)
            ->with(['socialAccount:id,name,account_id,platform_id', 'product:id,name,slug', 'latestImport', 'socialSources'])
            ->when($platform && $platform !== 'all', fn ($q) => $q->byPlatform($platform))
            ->orderByDesc('published_at')
            ->paginate(12)
            ->withQueryString();

        // Connection status per platform.
        $accounts = SocialAccount::where('tenant_id', $tenantId)
            ->with('platform:id,slug,name,file')
            ->get()
            ->groupBy(fn ($a) => strtolower($a->platform?->slug ?? ''));

        $connectionStatus = [
            'instagram' => $accounts->get('instagram'),
            'facebook' => $accounts->get('facebook'),
            'tiktok' => $accounts->get('tiktok'),
        ];

        return view('user.products.social-import.index', [
            'meta_data' => ['title' => translate('Import from Social')],
            'contents' => $contents,
            'connectionStatus' => $connectionStatus,
            'activePlatform' => $platform ?: 'all',
        ]);
    }

    /**
     * Product draft review screen.
     */
    public function review(ProductDraft $draft)
    {
        if ((int) $draft->tenant_id !== (int) auth()->user()->tenant_id) {
            abort(404);
        }

        $draft->load(['socialContent.socialAccount.platform', 'socialContent.product']);

        return view('user.products.social-import.review', [
            'meta_data' => ['title' => translate('Review Product Draft')],
            'draft' => $draft,
            'fieldStates' => $draft->field_states,
            'missingFields' => $draft->missing_fields,
        ]);
    }

    /**
     * [Turn into Product] — duplicate check + queue AI extraction.
     */
    public function convert(Request $request, SocialContent $content)
    {
        if ((int) $content->tenant_id !== (int) auth()->user()->tenant_id) {
            abort(404);
        }

        $tenant = Auth::user()->tenant;
        $outcome = $this->importService->convertToDraft($tenant, $content, $request->boolean('force'));

        if ($outcome['status'] === 'duplicate') {
            return back()->with(response_status($outcome['message'], 'error'));
        }

        if ($outcome['status'] !== 'success') {
            return back()->with(response_status($outcome['message'], 'error'));
        }

        return redirect()
            ->route('user.social-import.index')
            ->with(response_status('AI extraction queued — your product draft will be ready shortly.'));
    }

    /**
     * Bulk import: multiple posts -> multiple drafts.
     */
    public function bulkConvert(Request $request)
    {
        $validated = $request->validate([
            'social_content_ids' => 'required|array|min:1|max:50',
            'social_content_ids.*' => 'integer',
        ]);

        $tenant = Auth::user()->tenant;
        $results = $this->importService->bulkConvert($tenant, $validated['social_content_ids']);

        return redirect()
            ->route('user.social-import.index')
            ->with(response_status("{$results['queued']} draft(s) queued, {$results['duplicates']} duplicate(s), {$results['skipped']} skipped."));
    }

    /**
     * [Save Draft] — merchant edits every AI-generated field.
     */
    public function updateDraft(Request $request, ProductDraft $draft)
    {
        if ((int) $draft->tenant_id !== (int) auth()->user()->tenant_id) {
            abort(404);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'short_description' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:191',
            'subcategory' => 'nullable|string|max:191',
            'brand' => 'nullable|string|max:191',
            'price' => 'nullable|numeric|min:0',
            'sale_price' => 'nullable|numeric|min:0',
            'currency' => 'nullable|string|size:3',
            'sku' => 'nullable|string|max:100',
            'stock' => 'nullable|integer|min:0',
            'video' => 'nullable|string|max:2048',
            'seo_title' => 'nullable|string|max:255',
            'seo_description' => 'nullable|string|max:500',
            'alt_text' => 'nullable|string|max:255',
        ]);

        $draft->update($validated);

        return back()->with(response_status('Draft saved.'));
    }

    /**
     * [Create Product] — apply any review-form edits, then publish via
     * commerce provider. The review screen posts the whole form to this
     * endpoint, so edits made alongside the click must be saved first;
     * previously they were silently discarded.
     */
    public function publish(Request $request, ProductDraft $draft)
    {
        if ((int) $draft->tenant_id !== (int) auth()->user()->tenant_id) {
            abort(404);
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
            $draft->update($editable);
            $draft->refresh();
        }

        if (!$draft->isComplete()) {
            return back()->with(response_status(
                'Cannot publish yet — required fields missing: ' . implode(', ', $draft->missing_fields),
                'error'
            ));
        }

        $draft->update(['status' => ProductDraft::STATUS_APPROVED]);

        SocialProductPublishJob::dispatch(Auth::user()->tenant, $draft->id);

        return redirect()
            ->route('user.social-import.drafts')
            ->with(response_status('Product publication queued — you will see the live URL once created.'));
    }

    /**
     * [Cancel]
     */
    public function reject(ProductDraft $draft)
    {
        if ((int) $draft->tenant_id !== (int) auth()->user()->tenant_id) {
            abort(404);
        }

        $this->importService->rejectDraft($draft);

        return redirect()
            ->route('user.social-import.drafts')
            ->with(response_status('Draft rejected.'));
    }

    /**
     * Drafts awaiting review.
     */
    public function drafts(Request $request)
    {
        $tenantId = auth()->user()->tenant_id;

        $drafts = ProductDraft::forTenant($tenantId)
            ->with(['socialContent:id,platform,caption,permalink,thumbnail_url'])
            ->when($request->query('status'), fn ($q, $s) => $q->byStatus($s), fn ($q) => $q->scopeAwaitingReview($q))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('user.products.social-import.drafts', [
            'meta_data' => ['title' => translate('Product Drafts')],
            'drafts' => $drafts,
            'statusFilter' => $request->query('status'),
        ]);
    }
}