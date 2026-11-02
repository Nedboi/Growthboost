<?php

namespace App\Events\AI;

use App\Models\Tenant;

class ContentAnalyzed extends AiEvent
{
    public function __construct(
        Tenant $tenant,
        public readonly string $contentId,
        public readonly string $analysisType,
        public readonly array $analysis,
        public readonly float $confidence = 0.0
    ) {
        parent::__construct($tenant, 'analytics-worker', [
            'content_id' => $contentId,
            'analysis_type' => $analysisType,
            'analysis' => $analysis,
            'confidence' => $confidence,
        ], priority: 4);
    }
}