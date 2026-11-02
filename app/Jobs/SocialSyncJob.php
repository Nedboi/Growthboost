<?php

namespace App\Jobs;

use App\Events\AI\SocialSyncRequested;
use App\Models\SocialAccount;
use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * SocialSyncJob
 *
 * Queued sync of a merchant's authorized social posts for one connected
 * account. Carries full tenant context so the worker can never cross tenant
 * boundaries. Runs the existing social-import-worker through the AI
 * Orchestrator.
 */
class SocialSyncJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;

    public function __construct(
        public Tenant $tenant,
        public int $socialAccountId,
    ) {}

    public function handle(): void
    {
        $account = SocialAccount::where('id', $this->socialAccountId)
            ->where('tenant_id', $this->tenant->id)
            ->first();

        if (!$account) {
            return; // Account not owned by this tenant — nothing to do.
        }

        $platform = strtolower($account->platform->slug ?? $account->platform->name ?? '');

        app(\App\Services\AI\AIOrchestrator::class)
            ->route(new SocialSyncRequested($this->tenant, $account->id, $platform));
    }
}
