<?php

namespace App\Console\Commands;

use App\Services\SocialSync\TokenVault;
use Illuminate\Console\Command;

/**
 * Refresh due social OAuth tokens (Phase 2).
 *
 * Proactively exchanges tokens that are expired or inside the 24h refresh
 * window so the hourly content sync rarely hits an expired token.
 * Revoked accounts are flagged needs_reconnect + disconnected; transient
 * failures are left for the next run (and for per-sync lazy refresh).
 *
 * Usage:
 *   php artisan social:refresh-tokens
 *   php artisan social:refresh-tokens --platform=tiktok --limit=100
 */
class RefreshSocialTokens extends Command
{
    protected $signature = 'social:refresh-tokens
        {--platform= : Only refresh one platform slug (instagram|facebook|tiktok)}
        {--limit=200 : Max accounts to process}';

    protected $description = 'Refresh expiring social OAuth tokens before the content sync needs them';

    public function handle(TokenVault $vault): int
    {
        $platform = $this->option('platform') ?: null;
        $limit = max(1, (int) $this->option('limit'));

        $stats = $vault->refreshDueAccounts($platform, $limit);

        $this->info(sprintf(
            'Checked %d, refreshed %d, skipped %d (already flagged), needs reconnect %d, transient failures %d.',
            $stats['checked'],
            $stats['refreshed'],
            $stats['skipped'],
            $stats['needs_reconnect'],
            $stats['failed']
        ));

        return self::SUCCESS;
    }
}
