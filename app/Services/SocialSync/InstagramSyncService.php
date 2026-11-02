<?php

namespace App\Services\SocialSync;

use App\Models\SocialAccount;
use App\Models\SocialContent;
use App\Models\SocialSyncRun;
use App\Models\Tenant;
use App\Services\SocialSync\Contracts\ProviderException;
use App\Services\SocialSync\Contracts\SocialMediaProviderInterface;
use Illuminate\Support\Facades\Log;

// P1
/**
 * InstagramSyncService — queue-safe orchestrator for one account sync.
 * (Provider-agnostic despite the name: the platform comes from the injected
 * SocialMediaProviderInterface — the Facebook inbound sync runs through this
 * same orchestrator, so cursor walks, dedupe and run rows stay identical.)
 *
 * Vault token → provider.listMedia cursor walk → normalize → idempotent
 * SocialContent upsert → SocialSyncRun observability row.
 *
 * Incremental: $since stops the newest-first walk early. Dedupe key
 * (tenant_id, platform, platform_post_id) makes reruns safe. Tenant comes
 * from the SocialAccount row + passed Tenant — never request input.
 */
class InstagramSyncService
{
    public const PAGE_SIZE = 25;
    public const MAX_PAGES = 40;
    public const MAX_ITEMS = 1000;

    public function __construct(
        protected SocialMediaProviderInterface $provider,
    ) {}

    public function syncAccount(Tenant $tenant, SocialAccount $account, string $trigger = 'hourly', ?string $since = null): array
    {
        $startedAt = now();
        $platform = $this->provider->slug();

        if ((int) $account->tenant_id !== (int) $tenant->id) {
            return $this->finish($tenant, $account, $platform, $trigger, $startedAt, [
                'status' => SocialSyncRun::STATUS_SKIPPED,
                'error_message' => 'Account does not belong to tenant',
            ], ['status' => 'error', 'found' => 0, 'new' => 0, 'existing' => 0, 'pages' => 0]);
        }

        $found = 0;
        $created = 0;
        $existing = 0;
        $pages = 0;
        $cursor = null;

        try {
            do {
                $page = $this->provider->listMedia($account, $cursor, self::PAGE_SIZE);
                $pages++;

                foreach ($page['items'] as $raw) {
                    $normalized = $this->provider->normalizeMedia($raw);

                    if ($normalized['platform_post_id'] === '') {
                        continue;
                    }

                    if ($since && ($normalized['published_at'] ?? null) && $normalized['published_at'] < $since) {
                        $cursor = null;
                        break;
                    }

                    $found++;

                    if ($this->upsertContent($tenant, $account, $platform, $normalized, $raw)) {
                        $created++;
                    } else {
                        $existing++;
                    }

                    if ($found >= self::MAX_ITEMS) {
                        break 2;
                    }
                }

                $cursor = $page['has_more'] ? $page['next_cursor'] : null;
            } while ($cursor && $pages < self::MAX_PAGES);

            $account->update(['last_synced_at' => now()]);

            return $this->finish($tenant, $account, $platform, $trigger, $startedAt, [
                'status' => SocialSyncRun::STATUS_SUCCESS,
                'items_found' => $found,
                'items_new' => $created,
                'items_existing' => $existing,
                'pages_walked' => $pages,
            ], ['status' => 'success', 'found' => $found, 'new' => $created, 'existing' => $existing, 'pages' => $pages]);
        } catch (ProviderException $e) {
            if ($e->isAuth()) {
                app(TokenVault::class)->markNeedsReconnect($account, $e->getMessage());
            }

            Log::channel('ai')->warning('Social sync provider error', [
                'tenant_id' => $tenant->id,
                'account_id' => $account->id,
                'platform' => $platform,
                'category' => $e->category(),
            ]);

            $status = $e->isAuth() ? SocialSyncRun::STATUS_SKIPPED : SocialSyncRun::STATUS_ERROR;

            return $this->finish($tenant, $account, $platform, $trigger, $startedAt, [
                'status' => $status,
                'items_found' => $found,
                'items_new' => $created,
                'items_existing' => $existing,
                'pages_walked' => $pages,
                'error_message' => mb_substr($e->getMessage(), 0, 500),
            ], ['status' => 'error', 'found' => $found, 'new' => $created, 'existing' => $existing, 'pages' => $pages, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Log::channel('ai')->error('Social sync failed', [
                'tenant_id' => $tenant->id,
                'account_id' => $account->id,
                'platform' => $platform,
                'error' => $e->getMessage(),
            ]);

            return $this->finish($tenant, $account, $platform, $trigger, $startedAt, [
                'status' => SocialSyncRun::STATUS_ERROR,
                'items_found' => $found,
                'items_new' => $created,
                'items_existing' => $existing,
                'pages_walked' => $pages,
                'error_message' => mb_substr($e->getMessage(), 0, 500),
            ], ['status' => 'error', 'found' => $found, 'new' => $created, 'existing' => $existing, 'pages' => $pages, 'error' => $e->getMessage()]);
        }
    }
// P2
    protected function upsertContent(Tenant $tenant, SocialAccount $account, string $platform, array $normalized, array $raw): bool
    {
        $exists = SocialContent::where('tenant_id', $tenant->id)
            ->where('platform', $platform)
            ->where('platform_post_id', $normalized['platform_post_id'])
            ->exists();

        if ($exists) {
            return false;
        }

        SocialContent::create([
            'tenant_id' => $tenant->id,
            'social_account_id' => $account->id,
            'platform' => $platform,
            'platform_post_id' => $normalized['platform_post_id'],
            'post_type' => $normalized['post_type'] ?? 'feed',
            'caption' => $normalized['caption'],
            'description' => $normalized['description'],
            'media_url' => $normalized['media_url'],
            'thumbnail_url' => $normalized['thumbnail_url'],
            'permalink' => $normalized['permalink'],
            'published_at' => $normalized['published_at'],
            'metadata' => $normalized['metadata'] ?? [],
            'platform_response' => $raw,
            'sync_status' => SocialContent::STATUS_SYNCED,
            'conversion_status' => SocialContent::CONVERSION_NONE,
            'media_storage' => SocialContent::MEDIA_REFERENCE,
        ]);

        return true;
    }

    protected function finish(Tenant $tenant, SocialAccount $account, string $platform, string $trigger, $startedAt, array $runAttrs, array $result): array
    {
        try {
            SocialSyncRun::create(array_merge([
                'tenant_id' => $tenant->id,
                'social_account_id' => $account->id,
                'platform' => $platform,
                'trigger' => $trigger,
                'started_at' => $startedAt,
                'finished_at' => now(),
            ], $runAttrs));
        } catch (\Throwable) {
            // Observability must never break sync.
        }

        return $result;
    }
}


