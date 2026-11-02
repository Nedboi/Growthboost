<?php

namespace App\Console\Commands;

use App\Jobs\SyncSingleSocialAccountJob;
use App\Models\SocialAccount;
use Illuminate\Console\Command;

/**
 * One-off historical backfill (Phase 4).
 *
 * Walks cursor pages up to --cap items per account (default 200, max 1000
 * like the dymantic precedent) via targeted per-account jobs. The
 * (tenant,platform,post_id) unique key makes reruns safe — existing items
 * are counted, never duplicated.
 *
 * Usage:
 *   php artisan social:backfill --platform=instagram --cap=200
 *   php artisan social:backfill --tenant=7 --account=42 --cap=500
 */
class BackfillSocialContent extends Command
{
    protected $signature = 'social:backfill
        {--platform= : Only one platform slug (instagram|facebook|tiktok)}
        {--tenant= : Only one tenant id}
        {--account= : Only one social_accounts id}
        {--cap=200 : Max items per account (1-1000)}';

    protected $description = 'Backfill historical social posts per account with cursor pagination (idempotent)';

    public function handle(): int
    {
        $cap = min(1000, max(1, (int) $this->option('cap')));
        $platform = $this->option('platform') ? strtolower($this->option('platform')) : null;
        $tenantId = $this->option('tenant') ? (int) $this->option('tenant') : null;
        $accountId = $this->option('account') ? (int) $this->option('account') : null;

        $query = SocialAccount::with(['platform', 'tenant'])
            ->where('is_connected', '1');

        if ($platform) {
            $query->whereHas('platform', fn ($q) => $q->where('slug', $platform));
        }

        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        if ($accountId) {
            $query->where('id', $accountId);
        }

        $accounts = $query->get();

        if ($accounts->isEmpty()) {
            $this->warn('No connected accounts match the given filters.');

            return self::SUCCESS;
        }

        // The targeted job runs in a worker process; pass the cap through
        // the worker's static override is process-local, so instead stamp
        // the cap on the job payload via the queue — the worker reads
        // `backfill_cap` from the event payload (see SyncSingleSocialAccountJob).
        $count = 0;

        foreach ($accounts as $account) {
            if (! $account->tenant) {
                continue;
            }

            $slug = strtolower($account->platform?->slug ?? $platform ?? '');

            SyncSingleSocialAccountJob::dispatch(
                $account->tenant,
                (int) $account->id,
                $slug !== '' ? $slug : null,
                'backfill',
                $cap
            );

            $count++;
        }

        $this->info("Backfill queued for {$count} account(s) at cap {$cap} (reruns are idempotent).");

        return self::SUCCESS;
    }
}
