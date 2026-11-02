<?php

namespace App\Jobs;

use App\Events\AI\AiEvent;
use App\Models\ProductDraft;
use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * SocialProductPublishJob
 *
 * Queued publication of a reviewed product draft to the merchant's connected
 * commerce platform (Nazmart / WooCommerce / future providers) through the
 * social-publish-worker.
 *
 * Publishing is blocked when required fields (name, price, image) are
 * missing — the worker enforces this and the draft stays in review.
 */
class SocialProductPublishJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 600;

    public function __construct(
        public Tenant $tenant,
        public int $productDraftId,
    ) {}

    public function handle(): void
    {
        $draft = ProductDraft::where('id', $this->productDraftId)
            ->where('tenant_id', $this->tenant->id)
            ->first();

        if (!$draft || $draft->status === ProductDraft::STATUS_REJECTED) {
            return;
        }

        // Required-field gate: never auto-publish incomplete products.
        if (!$draft->isComplete()) {
            $draft->update(['status' => ProductDraft::STATUS_REVIEW]);

            return;
        }

        $event = new class($this->tenant, (string) $draft->id, (string) ($draft->social_content_id ?? '')) extends AiEvent {
            public function __construct(Tenant $tenant, string $productDraftId, string $socialContentId)
            {
                parent::__construct($tenant, 'social-publish-worker', [
                    'product_draft_id' => $productDraftId,
                    'social_content_id' => $socialContentId,
                ]);
            }
        };

        app(\App\Services\AI\AIOrchestrator::class)->route($event);
    }
}