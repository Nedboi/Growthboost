<?php

namespace App\Jobs;

use App\Events\AI\AiEvent;
use App\Models\SocialAccount;
use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Targeted per-account sync (Phase 3 webhook path).
 *
 * Unlike SyncSocialContentJob (tenant+platform fan-out with a known-buggy
 * platform-column filter), this job addresses ONE tenant-scoped account
 * row directly — exactly what a verified webhook event resolves to.
 * Idempotent: the sync worker dedupes on (tenant,platform,post_id).
 */
class SyncSingleSocialAccountJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected int $timeout = 120;
    protected int $tries = 3;
    protected $backoff = [30, 60, 120];

    public function __construct(
        public readonly Tenant $tenant,
        public readonly int $socialAccountId,
        public readonly ?string $platform = null,
        public readonly string $trigger = 'webhook',
        public readonly ?int $backfillCap = null,
    ) {
        // Phase 5 fix: typed `protected string $queue` fatals against the
        // Queueable trait's untyped $queue. Set via constructor instead.
        $this->onQueue('ai-medium');
    }

    public function handle(): void
    {
        $account = SocialAccount::with('platform')
            ->where('id', $this->socialAccountId)
            ->where('tenant_id', $this->tenant->id)
            ->first();

        if (! $account) {
            Log::channel('ai')->warning('Targeted social sync: account not found', [
                'tenant_id' => $this->tenant->id,
                'social_account_id' => $this->socialAccountId,
            ]);

            return;
        }

        $slug = strtolower($this->platform ?? $account->platform?->slug ?? '');

        dispatch(new AiEvent($this->tenant, 'social-import-worker', [
            'platform' => $slug,
            'account_id' => $account->id,
            'trigger' => $this->trigger,
            'backfill_cap' => $this->backfillCap,
        ]));

        Log::channel('ai')->info('Targeted social sync dispatched', [
            'tenant_id' => $this->tenant->id,
            'social_account_id' => $account->id,
            'platform' => $slug,
        ]);
    }
}
