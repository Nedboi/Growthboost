<?php

namespace App\Events\AI;

use App\Models\Tenant;

class ContentGenerated extends AiEvent
{
    public function __construct(
        Tenant $tenant,
        public readonly string $contentId,
        public readonly string $contentType,
        public readonly array $content,
        public readonly array $metadata = []
    ) {
        parent::__construct($tenant, 'content-worker', [
            'content_type' => $contentType,
            'content' => $content,
            'metadata' => $metadata,
        ]);
    }
}