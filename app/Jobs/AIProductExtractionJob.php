<?php

namespace App\Jobs;

use App\Events\AI\SocialProductExtractionRequested;
use App\Models\SocialContent;
use App\Models\SocialProductImport;
use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * AIProductExtractionJob
 *
 * Queued AI product extraction for one social post:
 *   QUEUED -> PROCESSING -> READY_FOR_REVIEW | FAILED
 *
 * Carries tenant context; all queries inside are tenant-scoped.
 */
class AIProductExtractionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 600;

    public function __construct(
        public Tenant $tenant,
        public int $socialContentId,
        public ?int $importId = null,
    ) {}

    public function handle(): void
    {
        $socialContent = SocialContent::where('id', $this->socialContentId)
            ->where('tenant_id', $this->tenant->id)
            ->first();

        if (!$socialContent || $socialContent->isConverted()) {
            return;
        }

        $import = $this->importId
            ? SocialProductImport::where('id', $this->importId)->where('tenant_id', $this->tenant->id)->first()
            : null;

        // Mark PROCESSING.
        $socialContent->update(['conversion_status' => SocialContent::CONVERSION_PROCESSING]);
        $import?->update(['status' => SocialProductImport::STATUS_PROCESSING]);

        try {
            app(\App\Services\AI\AIOrchestrator::class)
                ->route(new SocialProductExtractionRequested(
                    $this->tenant,
                    (string) $socialContent->id,
                    $socialContent->platform,
                    [
                        'id' => $socialContent->platform_post_id,
                        'caption' => $socialContent->caption,
                        'description' => $socialContent->description,
                        'media_url' => $socialContent->media_url,
                        'thumbnail_url' => $socialContent->thumbnail_url,
                        'permalink' => $socialContent->permalink,
                        'published_at' => $socialContent->published_at?->toIso8601String(),
                        'metadata' => $socialContent->metadata,
                    ]
                ));

            // The extraction worker flips status to ready_for_review on success.
            if ($import && !$import->fresh()?->isPublished()) {
                $draftExists = \App\Models\ProductDraft::where('tenant_id', $this->tenant->id)
                    ->where('social_content_id', $socialContent->id)
                    ->exists();

                $import->update([
                    'status' => $draftExists
                        ? SocialProductImport::STATUS_READY_FOR_REVIEW
                        : SocialProductImport::STATUS_FAILED,
                    'failure_reason' => $draftExists ? null : 'Extraction worker produced no draft',
                ]);
            }
        } catch (\Throwable $e) {
            $socialContent->update(['conversion_status' => SocialContent::CONVERSION_FAILED]);
            $import?->update([
                'status' => SocialProductImport::STATUS_FAILED,
                'failure_reason' => mb_substr($e->getMessage(), 0, 500),
            ]);

            throw $e;
        }
    }
}