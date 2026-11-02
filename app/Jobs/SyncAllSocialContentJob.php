<?php

namespace App\Jobs;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncAllSocialContentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected int $timeout = 300;
    protected int $tries = 2;

    public function __construct()
    {
        $this->onQueue = 'ai-low';
    }

    public function handle(): void
    {
        $tenants = Tenant::with('socialAccounts.platform')->get();

        foreach ($tenants as $tenant) {
            if ($tenant->socialAccounts()->exists()) {
                $this->syncTenantSocialContent($tenant);
            }
        }

        Log::channel('ai')->info('Global social content sync completed');
    }

    protected function syncTenantSocialContent(Tenant $tenant): void
    {
        $platforms = ['instagram', 'facebook', 'tiktok'];

        foreach ($platforms as $platform) {
            // Phase 4 fix: status enum is '1'/'0' (StatusEnum), not the
            // string 'connected'. Also dispatch ONE fan-out job per
            // platform (not per account — the old code dispatched N
            // identical jobs, each re-fanning-out to all accounts).
            $hasAccounts = $tenant->socialAccounts()
                ->whereHas('platform', fn($q) => $q->where('slug', $platform))
                ->where('social_accounts.is_connected', '1')
                ->exists();

            if (! $hasAccounts) {
                continue;
            }

            $job = new SyncSocialContentJob($tenant, $platform);
            $job->onQueue('ai-medium');
            dispatch($job);
        }
    }
}