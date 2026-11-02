<?php

namespace App\Events\AI;

use App\Models\Tenant;

class ContentScheduled extends AiEvent
{
    public function __construct(
        Tenant $tenant,
        public readonly string $contentId,
        public readonly string $platform,
        public readonly \DateTime $scheduledAt,
        public readonly array $content = []
    ) {
        parent::__construct($tenant, 'scheduler', [
            'content_id' => $contentId,
            'platform' => $platform,
            'scheduled_at' => $scheduledAt->toIso8601String(),
            'content' => $content,
        ], priority: 3);
    }
}