<?php

namespace App\Events\AI;

use App\Models\Tenant;

class SocialPostImported extends AiEvent
{
    public function __construct(
        Tenant $tenant,
        public readonly string $socialContentId,
        public readonly string $platform,
        public readonly array $content,
        public readonly array $source
    ) {
        parent::__construct($tenant, 'social-import-worker', [
            'social_content_id' => $socialContentId,
            'platform' => $platform,
            'content' => $content,
            'source' => $source,
        ]);
    }
}