<?php

namespace App\Events\AI;

use App\Models\Tenant;

class ContentPublished extends AiEvent
{
    public function __construct(
        Tenant $tenant,
        public readonly string $contentId,
        public readonly string $platform,
        public readonly string $postId,
        public readonly array $response
    ) {
        parent::__construct($tenant, 'smo-worker', [
            'content_id' => $contentId,
            'platform' => $platform,
            'post_id' => $postId,
            'response' => $response,
        ], priority: 2);
    }
}