<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Models\SocialAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncSocialContentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected int $timeout = 120;
    protected int $tries = 3;
    protected $backoff = [30, 60, 120];

    public function __construct(
        public readonly Tenant $tenant,
        public readonly string $platform
    ) {
        // Phase 5 fix: typed $queue property fatals against Queueable trait.
        $this->onQueue('ai-medium');
    }

    public function handle(): void
    {
        // Phase 4 fix: social_accounts has NO `platform` column — the slug
        // lives on media_platforms. The old where('platform', …) matched
        // zero rows, so hourly sync silently did nothing.
        $accounts = SocialAccount::with('platform')
            ->where('tenant_id', $this->tenant->id)
            ->whereHas('platform', fn ($q) => $q->where('slug', strtolower($this->platform)))
            ->where('is_connected', '1')
            ->get();

        foreach ($accounts as $account) {
            $this->syncAccountContent($account);
        }

        Log::channel('ai')->info('Social content sync completed', [
            'tenant_id' => $this->tenant->id,
            'platform' => $this->platform,
            'accounts' => $accounts->count(),
        ]);
    }

    protected function syncAccountContent(SocialAccount $account): void
    {
        $event = new \App\Events\AI\AiEvent(
            $this->tenant,
            'social-import-worker',
            [
                'platform' => $this->platform,
                'account_id' => $account->id,
            ]
        );

        dispatch($event);
    }
}