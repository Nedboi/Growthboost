<?php

namespace App\Events\AI;

use App\Models\Tenant;

class SocialProductDraftCreated extends AiEvent
{
    public function __construct(
        Tenant $tenant,
        public readonly string $productDraftId,
        public readonly string $socialContentId,
        public readonly array $extractedData,
        public readonly array $confidenceScores
    ) {
        parent::__construct($tenant, 'social-extraction-worker', [
            'product_draft_id' => $productDraftId,
            'social_content_id' => $socialContentId,
            'extracted_data' => $extractedData,
            'confidence_scores' => $confidenceScores,
        ]);
    }
}