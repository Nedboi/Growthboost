<?php

namespace App\Jobs;

use App\Models\SocialAccount;
use App\Models\Tenant;
use App\Services\SocialSync\InstagramSyncService;
use App\Services\SocialSync\SocialProviderRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * FacebookMediaSyncJob
 *
 * Queued inbound Facebook media sync for ONE tenant-scoped account (Page).
 * Resolves the provider via the registry and runs the SHARED sync
 * orchestrator (InstagramSyncService — it is provider-agnostic: platform,
 * cursor walk, dedupe upsert and run rows all come from the provider) and
 * records the outcome in social_sync_runs. Retries transient failures;
 * auth failures are recorded as skipped (reconnect UX) without retry spam.
 */
class FacebookMediaSyncJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected int $timeout = 300;
    protected int $tries = 3;
    protected $backoff = [30, 60, 120];

    public function __construct(
        public readonly Tenant $tenant,
        public readonly int $socialAccountId,
        public readonly string $trigger = 'hourly',
        public readonly ?string $since = null,
    ) {
        $this->onQueue('ai-medium');
    }

    public function handle(SocialProviderRegistry $registry): void
    {
        $account = SocialAccount::with('platform')
            ->where('id', $this->socialAccountId)
            ->where('tenant_id', $this->tenant->id)
            ->first();

        if (! $account) {
            Log::channel('ai')->warning('Facebook sync: account not found', [
                'tenant_id' => $this->tenant->id,
                'social_account_id' => $this->socialAccountId,
            ]);

            return;
        }

        $provider = $registry->get('facebook');
        $service = new InstagramSyncService($provider);

        $result = $service->syncAccount($this->tenant, $account, $this->trigger, $this->since);

        // Auth failures must not be retried — the merchant has to reconnect.
        if (($result['error'] ?? null) && str_contains(strtolower((string) $result['error']), 'auth')) {
            $this->fail(new \RuntimeException('Facebook auth failure — reconnect required.'));
        }

        Log::channel('ai')->info('Facebook media sync finished', [
            'tenant_id' => $this->tenant->id,
            'social_account_id' => $account->id,
            'trigger' => $this->trigger,
            'status' => $result['status'],
            'new' => $result['new'],
        ]);
    }
}
