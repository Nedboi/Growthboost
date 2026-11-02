<?php

namespace App\Events\AI;

use App\Models\Tenant;

/**
 * SOCIAL_CONTENT_SYNC_REQUESTED
 *
 * Fired when a merchant (or the scheduler) asks GrowthBoost to synchronize
 * the authorized posts of one connected social account. Routed to the
 * social-import-worker.
 */
class SocialSyncRequested extends AiEvent
{
    public function __construct(
        Tenant $tenant,
        public readonly int $socialAccountId,
        public readonly string $platform,
    ) {
        parent::__construct($tenant, 'social-import-worker', [
            'account_id' => $socialAccountId,
            'platform' => $platform,
        ]);
    }
}