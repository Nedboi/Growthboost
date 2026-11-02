<?php

namespace App\Events\AI;

use App\Models\Tenant;

/**
 * SOCIAL_PRODUCT_EXTRACTION_REQUESTED
 *
 * Fired when a merchant selects "Turn into Product". Routed to the
 * social-extraction-worker which generates the AI product draft.
 */
class SocialProductExtractionRequested extends AiEvent
{
    public function __construct(
        Tenant $tenant,
        public readonly string $socialContentId,
        public readonly string $platform,
        public readonly array $content
    ) {
        parent::__construct($tenant, 'social-extraction-worker', [
            'social_content_id' => $socialContentId,
            'platform' => $platform,
            'content' => $content,
        ]);
    }
}