<?php

namespace App\Services\SocialImport;

use App\Jobs\AIProductExtractionJob;
use App\Models\ProductDraft;
use App\Models\SocialContent;
use App\Models\SocialProductImport;
use App\Models\Tenant;
use App\Services\AnalyticsService;
use Illuminate\Support\Facades\Log;

/**
 * SocialImportService
 *
 * Orchestrates "Turn Social Post into Product":
 *
 *   Social post -> duplicate check -> AI import queue (job) ->
 *   AI extraction -> product draft -> merchant review -> publish.
 *
 * Every step is tenant-scoped and tracked in analytics. Duplicates are never
 * silently created; required missing fields block publishing.
 */
class SocialImportService
{
    public function __construct(
        protected DuplicateDetectionService $duplicateDetection,
        protected AnalyticsService $analytics,
    ) {}

    /**
     * Queue a single social post for AI product extraction.
     *
     * @return array{status: string, message: string, import?: SocialProductImport, duplicates?: array}
     */
    public function convertToDraft(Tenant $tenant, SocialContent $socialContent, bool $force = false): array
    {
        // Tenant isolation guard.
        if ((int) $socialContent->tenant_id !== (int) $tenant->id) {
            return ['status' => 'error', 'message' => 'Social content not found'];
        }

        if ($socialContent->isConverted()) {
            return ['status' => 'error', 'message' => 'This post has already been converted into a product'];
        }

        if (!$socialContent->isAwaitingConversion()) {
            return [
                'status' => 'error',
                'message' => 'This post is already in the import pipeline (' . $socialContent->conversion_status . ')',
            ];
        }

        // Duplicate detection — never silently create duplicates.
        $duplicates = $this->duplicateDetection->check($socialContent);

        $socialContent->update([
            'duplicate_checked_at' => now(),
            'duplicate_matches' => $duplicates['matches']->values()->all(),
        ]);

        if ($duplicates['has_duplicates'] && !$force) {
            $this->track($tenant, 'social_import_duplicate', $socialContent);

            return [
                'status' => 'duplicate',
                'message' => 'Possible existing product found.',
                'duplicates' => $duplicates['matches']->values()->all(),
            ];
        }

        return $this->queueExtraction($tenant, $socialContent);
    }

    /**
     * Bulk import: multiple posts -> multiple product drafts (never direct publishing).
     */
    public function bulkConvert(Tenant $tenant, array $socialContentIds): array
    {
        $results = [
            'queued' => 0,
            'skipped' => 0,
            'duplicates' => 0,
            'details' => [],
        ];

        foreach (array_unique(array_map('intval', $socialContentIds)) as $socialContentId) {
            $socialContent = SocialContent::forTenant($tenant->id)->find($socialContentId);

            if (!$socialContent) {
                $results['skipped']++;
                continue;
            }

            $outcome = $this->convertToDraft($tenant, $socialContent, force: false);

            match ($outcome['status']) {
                'success' => $results['queued']++,
                'duplicate' => $results['duplicates']++,
                default => $results['skipped']++,
            };

            $results['details'][] = [
                'social_content_id' => $socialContentId,
                'status' => $outcome['status'],
                'message' => $outcome['message'],
            ];
        }

        return $results;
    }

    /**
     * Push the post onto the AI import queue and create the tracking record.
     */
    protected function queueExtraction(Tenant $tenant, SocialContent $socialContent): array
    {
        $import = SocialProductImport::updateOrCreate(
            ['tenant_id' => $tenant->id, 'social_content_id' => $socialContent->id],
            ['status' => SocialProductImport::STATUS_QUEUED]
        );

        $socialContent->update(['conversion_status' => SocialContent::CONVERSION_QUEUED]);

        // Large imports must not run synchronously through HTTP requests.
        AIProductExtractionJob::dispatch($tenant, $socialContent->id, $import->id);

        $this->track($tenant, 'social_post_imported', $socialContent);

        Log::channel('ai')->info('Social content queued for product extraction', [
            'tenant_id' => $tenant->id,
            'social_content_id' => $socialContent->id,
            'platform' => $socialContent->platform,
        ]);

        return [
            'status' => 'success',
            'message' => 'Product draft creation queued',
            'import' => $import,
        ];
    }

    /**
     * Reject a draft (merchant chose Cancel).
     */
    public function rejectDraft(ProductDraft $draft): void
    {
        $draft->update(['status' => ProductDraft::STATUS_REJECTED]);

        if ($draft->social_content_id) {
            SocialContent::where('id', $draft->social_content_id)
                ->where('tenant_id', $draft->tenant_id)
                ->update(['conversion_status' => SocialContent::CONVERSION_REJECTED]);
        }

        SocialProductImport::where('tenant_id', $draft->tenant_id)
            ->where('product_draft_id', $draft->id)
            ->update(['status' => SocialProductImport::STATUS_REJECTED]);

        $this->analytics->recordEvent(
            (int) $draft->tenant_id,
            'social_import_rejected',
            1,
            $draft->socialContent?->platform,
            null,
            $draft->id,
            'product_draft'
        );
    }

    /**
     * Import analytics for dashboards (section 26).
     */
    public function getStats(int $tenantId, int $days = 30): array
    {
        $since = now()->subDays($days);

        $imports = SocialProductImport::forTenant($tenantId)
            ->where('created_at', '>=', $since)
            ->get();

        $byPlatform = SocialContent::forTenant($tenantId)
            ->whereHas('imports')
            ->where('created_at', '>=', $since)
            ->selectRaw('platform, count(*) as total')
            ->groupBy('platform')
            ->pluck('total', 'platform');

        $published = $imports->where('status', SocialProductImport::STATUS_PUBLISHED)->count();
        $converted = $imports->count();
        $rejected = $imports->where('status', SocialProductImport::STATUS_REJECTED)->count();
        $duplicated = $imports->where('status', SocialProductImport::STATUS_DUPLICATE)->count();

        return [
            'period_days' => $days,
            'posts_imported' => $converted + $duplicated,
            'converted_to_drafts' => $converted,
            'published' => $published,
            'rejected' => $rejected,
            'duplicates' => $duplicated,
            'conversion_rate' => $converted > 0 ? round(($published / $converted) * 100, 1) : 0,
            'by_platform' => $byPlatform,
        ];
    }

    protected function track(Tenant $tenant, string $eventType, SocialContent $socialContent): void
    {
        try {
            $this->analytics->recordEvent(
                (int) $tenant->id,
                $eventType,
                1,
                $socialContent->platform,
                null,
                $socialContent->id,
                'social_content',
                ['platform_post_id' => $socialContent->platform_post_id]
            );
        } catch (\Throwable $e) {
            // Analytics must never break the import pipeline.
            Log::warning('Social import analytics failed', ['error' => $e->getMessage()]);
        }
    }
}