<?php

namespace App\Workers\AI;

use App\Events\AI\SocialPostImported;
use App\Models\SocialAccount;
use App\Models\SocialContent;
use App\Models\SocialSyncRun;
use App\Models\Tenant;
use App\Services\AI\ServiceLevelEngine;
use App\Services\SocialSync\Exceptions\TokenRefreshException;
use App\Services\SocialSync\PlatformPaginator;
use App\Services\SocialSync\TokenVault;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Arr;

/**
 * SocialContentSyncWorker  (social-import-worker)
 *
 * Connects to a merchant's AUTHORIZED platform API (official APIs + OAuth
 * only — never scraping), retrieves eligible posts, normalizes them into the
 * internal SocialContent representation and stores them tenant-scoped.
 *
 * Platforms: Instagram (Meta Graph API), Facebook Page (Meta Graph API),
 * TikTok (Login Kit + Display API /v2/video/list/).
 */
class SocialContentSyncWorker extends AiWorker
{
    protected string $name = 'Social Content Sync Worker';
    protected string $type = 'social-import-worker';

    protected function execute($event): mixed
    {
        $tenant = $event->tenant;
        $platform = $event->payload['platform'] ?? null;
        $accountId = $event->payload['account_id'] ?? null;
        $trigger = (string) ($event->payload['trigger'] ?? 'hourly');
        $backfillCap = isset($event->payload['backfill_cap']) ? (int) $event->payload['backfill_cap'] : null;

        if ($backfillCap && $backfillCap > 0) {
            SocialContentSyncWorker::setBackfillCap(min($backfillCap, 1000));
        }

        if (!$platform || !$accountId) {
            return ['status' => 'error', 'message' => 'Missing platform or account identifier'];
        }

        // Tenant isolation: social_accounts now carries tenant_id directly.
        $account = SocialAccount::where('id', $accountId)
            ->where('tenant_id', $tenant->id)
            ->first();

        if (!$account) {
            return ['status' => 'error', 'message' => 'Account not found or not authorized for tenant'];
        }

        // Phase 5 kill-switch: SOCIAL_SYNC_V2=false restores legacy behaviour
        // (single-page fetch, fail on expired token, no run rows). Emergency
        // rollback only — default is true.
        $syncV2 = (bool) config('social-import.sync_v2', true);

        // Phase 2: resolve a usable token via the vault. Expired or
        // near-expiry tokens are refreshed in place (single-flight);
        // revoked tokens short-circuit with a reconnect message and the
        // account is flagged — no API call is attempted with a dead token.
        // Legacy mode (flag off): hard fail on expiry, no refresh attempt.
        if (! $syncV2 && $account->isExpired()) {
            return ['status' => 'error', 'message' => 'Access token expired — reconnect this account'];
        }

        try {
            $token = $syncV2
                ? app(TokenVault::class)->validToken($account->fresh('platform'))
                : (string) $account->token;
            $account->refresh();
            $account->loadMissing('platform');
        } catch (TokenRefreshException $e) {
            if ($e->needsReconnect()) {
                app(TokenVault::class)->markNeedsReconnect($account, $e->getMessage());
            }

            Log::channel('ai')->warning('Social sync skipped — token not usable', [
                'tenant_id' => $tenant->id,
                'account_id' => $account->id,
                'needs_reconnect' => $e->needsReconnect(),
            ]);

            return [
                'status' => 'error',
                'message' => $e->needsReconnect()
                    ? 'Access token expired — reconnect this account'
                    : 'Token refresh temporarily unavailable — will retry',
                'needs_reconnect' => $e->needsReconnect(),
            ];
        }

        $results = $this->syncPlatformContent($tenant, $account, strtolower($platform), $token, $trigger);

        return [
            'status' => isset($results['error']) ? 'error' : 'success',
            'synced_count' => count($results['items'] ?? []),
            'items' => $results['items'] ?? [],
            'error' => $results['error'] ?? null,
        ];
    }

    protected function syncPlatformContent(Tenant $tenant, SocialAccount $account, string $platform, ?string $token = null, string $trigger = 'hourly'): array
    {
        $syncResults = [];
        // Phase 2: prefer the vault-resolved token (already refreshed);
        // fall back to the model attribute for legacy direct callers.
        $token = $token ?? (string) $account->token;
        $platformSlug = strtolower($platform);
        $startedAt = now();

        try {
            $content = match ($platformSlug) {
                'instagram' => $this->syncInstagramContent($token, $account, $this->capFor($platformSlug)),
                'facebook' => $this->syncFacebookContent($token, $account, $this->capFor($platformSlug)),
                'tiktok' => $this->syncTikTokContent($token, $account, $this->capFor($platformSlug)),
                default => throw new \Exception("Unsupported platform: {$platform}"),
            };

            $newCount = 0;
            $existingCount = 0;

            foreach ($content['data'] ?? [] as $item) {
                $existing = SocialContent::where('tenant_id', $tenant->id)
                    ->where('platform', $platformSlug)
                    ->where('platform_post_id', $item['id'] ?? Arr::get($item, 'platform_post_id'))
                    ->first();

                if (!$existing) {
                    $socialContent = SocialContent::create([
                        'tenant_id' => $tenant->id,
                        'social_account_id' => $account->id,
                        'platform' => $platformSlug,
                        'platform_post_id' => $item['id'] ?? Arr::get($item, 'platform_post_id'),
                        'post_type' => Arr::get($item, 'post_type'),
                        'caption' => Arr::get($item, 'caption'),
                        'description' => Arr::get($item, 'description'),
                        'media_url' => Arr::get($item, 'media_url'),
                        'thumbnail_url' => Arr::get($item, 'thumbnail_url'),
                        'permalink' => Arr::get($item, 'permalink'),
                        'published_at' => Arr::get($item, 'published_at'),
                        'metadata' => Arr::get($item, 'metadata', []),
                        'platform_response' => $item,
                        'sync_status' => SocialContent::STATUS_SYNCED,
                        'conversion_status' => SocialContent::CONVERSION_NONE,
                        'media_storage' => SocialContent::MEDIA_REFERENCE,
                    ]);

                    {
                        event(new SocialPostImported(
                            $tenant,
                            (string) $socialContent->id,
                            $platformSlug,
                            [
                                'id' => $socialContent->platform_post_id,
                                'caption' => $socialContent->caption,
                                'description' => $socialContent->description,
                                'media_url' => $socialContent->media_url,
                                'thumbnail_url' => $socialContent->thumbnail_url,
                                'permalink' => $socialContent->permalink,
                                'published_at' => $socialContent->published_at,
                                'metadata' => $socialContent->metadata,
                            ],
                            [
                                'social_content_id' => $socialContent->id,
                                'account_id' => $account->id,
                            ]
                        ));

                        // SLE bookkeeping: SOCIAL_CONTENT_IMPORTED activity.
                        try {
                            app(ServiceLevelEngine::class)->trackActivity(
                                $tenant,
                                'social_content_imported',
                                $this->type,
                                [
                                    'activity_id' => (string) $socialContent->id,
                                    'status' => 'completed',
                                ]
                            );
                        } catch (\Throwable $e) {
                            Log::channel('ai')->warning('SLE tracking failed for social import', [
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }

                    $syncResults['items'][] = [
                        'id' => $socialContent->id,
                        'uid' => $socialContent->uid,
                        'platform' => $platformSlug,
                        'caption' => $socialContent->caption,
                    ];

                    $newCount++;

                    $account->update(['last_synced_at' => now()]);
                } else {
                    $syncResults['items'][] = [
                        'id' => $existing->id,
                        'uid' => $existing->uid,
                        'platform' => $platformSlug,
                        'caption' => $existing->caption,
                        'status' => 'already_exists',
                    ];

                    $existingCount++;
                }
            }

            $this->recordRun($tenant, $account, $platformSlug, $trigger, $startedAt, [
                'status' => isset($syncResults['error']) ? SocialSyncRun::STATUS_PARTIAL : SocialSyncRun::STATUS_SUCCESS,
                'items_found' => $newCount + $existingCount,
                'items_new' => $newCount,
                'items_existing' => $existingCount,
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->error('Social content sync failed', [
                'tenant_id' => $tenant->id,
                'platform' => $platform,
                'error' => $e->getMessage(),
            ]);

            $syncResults['error'] = $e->getMessage();

            $this->recordRun($tenant, $account, $platformSlug, $trigger, $startedAt, [
                'status' => SocialSyncRun::STATUS_ERROR,
                'error_message' => mb_substr($e->getMessage(), 0, 500),
            ]);
        }

        return $syncResults;
    }

    /**
     * Phase 4 — per-run cap. Hourly/webhook stay at the historic footprint;
     * backfill raises the cap via the BackfillSocialContent command which
     * sets the static override before dispatching targeted jobs.
     */
    protected static ?int $backfillCap = null;

    public static function setBackfillCap(?int $cap): void
    {
        static::$backfillCap = $cap;
    }

    protected function capFor(string $platformSlug): int
    {
        if (static::$backfillCap) {
            return static::$backfillCap;
        }

        return $platformSlug === 'tiktok' ? 20 : 25;
    }

    protected function recordRun(Tenant $tenant, SocialAccount $account, string $platform, string $trigger, $startedAt, array $attrs): void
    {
        try {
            SocialSyncRun::create([
                'tenant_id' => $tenant->id,
                'social_account_id' => $account->id,
                'platform' => $platform,
                'trigger' => $trigger,
                'status' => $attrs['status'] ?? SocialSyncRun::STATUS_SUCCESS,
                'items_found' => $attrs['items_found'] ?? 0,
                'items_new' => $attrs['items_new'] ?? 0,
                'items_existing' => $attrs['items_existing'] ?? 0,
                'pages_walked' => $attrs['pages_walked'] ?? 0,
                'error_message' => $attrs['error_message'] ?? null,
                'started_at' => $startedAt,
                'finished_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Observability must never break the sync pipeline.
            Log::channel('ai')->warning('Failed to record social sync run', [
                'tenant_id' => $tenant->id,
            ]);
        }
    }

    /**
     * Instagram — official Meta Graph API for authorized professional /
     * business accounts. No scraping.
     */
    protected function syncInstagramContent(string $token, SocialAccount $account, int $cap = 25): array
    {
        $baseApi = config('services.instagram.base_uri', 'https://graph.facebook.com');
        $apiVersion = config('services.instagram.api_version', 'v21.0');

        $igAccountId = $account->account_id;

        $fields = 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp,like_count,comments_count';

        // Phase 4: cursor pagination. Default cap preserves the historic
        // hourly footprint; backfill passes a larger cap.
        $paginator = app(PlatformPaginator::class);
        $paginator->setLastFields($fields);
        $walk = $paginator->paginateMeta(
            "{$baseApi}/{$apiVersion}/{$igAccountId}/media",
            $token,
            min(max($cap, 1), 50),
            max($cap, 1)
        );

        PlatformPaginator::logSummary('instagram', (int) $account->id, $account->tenant_id, $walk);

        $formattedItems = [];

        foreach ($walk['items'] as $post) {
            $formattedItems[] = [
                'id' => Arr::get($post, 'id'),
                'platform_post_id' => Arr::get($post, 'id'),
                'post_type' => $this->mapInstagramPostType(Arr::get($post, 'media_type')),
                'caption' => Arr::get($post, 'caption'),
                'media_url' => Arr::get($post, 'media_url'),
                'thumbnail_url' => Arr::get($post, 'thumbnail_url') ?: Arr::get($post, 'media_url'),
                'permalink' => Arr::get($post, 'permalink'),
                'published_at' => Arr::get($post, 'timestamp'),
                'metadata' => [
                    'like_count' => (int) Arr::get($post, 'like_count', 0),
                    'comment_count' => (int) Arr::get($post, 'comments_count', 0),
                    'media_type' => Arr::get($post, 'media_type'),
                ],
            ];
        }

        return ['data' => $formattedItems];
    }

    /**
     * Facebook — official Meta Graph API for authorized Pages.
     */
    protected function syncFacebookContent(string $token, SocialAccount $account, int $cap = 25): array
    {
        $baseApi = config('services.facebook.base_uri', 'https://graph.facebook.com');
        $apiVersion = config('services.facebook.api_version', 'v21.0');

        $pageId = $account->account_id;
        $fields = 'id,message,full_picture,permalink_url,created_time,type,attachments{media},reactions.summary(true).limit(0),comments.summary(true).limit(0)';

        // Phase 4: cursor pagination (same footprint by default).
        $paginator = app(PlatformPaginator::class);
        $paginator->setLastFields($fields);
        $walk = $paginator->paginateMeta(
            "{$baseApi}/{$apiVersion}/{$pageId}/feed",
            $token,
            min(max($cap, 1), 50),
            max($cap, 1)
        );

        PlatformPaginator::logSummary('facebook', (int) $account->id, $account->tenant_id, $walk);

        $formattedItems = [];

        foreach ($walk['items'] as $post) {
            $formattedItems[] = [
                'id' => Arr::get($post, 'id'),
                'platform_post_id' => Arr::get($post, 'id'),
                'post_type' => $this->mapFacebookPostType(Arr::get($post, 'type')),
                'caption' => Arr::get($post, 'message'),
                'description' => Arr::get($post, 'message'),
                'media_url' => $this->extractFacebookMediaUrl($post),
                'thumbnail_url' => Arr::get($post, 'full_picture'),
                'permalink' => Arr::get($post, 'permalink_url'),
                'published_at' => Arr::get($post, 'created_time'),
                'metadata' => [
                    'reactions_count' => (int) data_get($post, 'reactions.summary.total_count', 0),
                    'comments_count' => (int) data_get($post, 'comments.summary.total_count', 0),
                ],
            ];
        }

        return ['data' => $formattedItems];
    }

    /**
     * TikTok — official Login Kit + Display API (/v2/video/list/).
     */
    protected function syncTikTokContent(string $token, SocialAccount $account, int $cap = 20): array
    {
        $baseApi = config('services.tiktok.base_uri', 'https://open.tiktokapis.com');

        $fields = [
            'id',
            'title',
            'video_description',
            'create_time',
            'cover_image_url',
            'embed_link',
            'like_count',
            'comment_count',
            'view_count',
        ];

        // Phase 4: real cursor loop (was stuck at cursor=0, single page).
        $walk = app(PlatformPaginator::class)->paginateTikTok(
            $baseApi,
            $token,
            $fields,
            min(max($cap, 1), 20),
            max($cap, 1)
        );

        PlatformPaginator::logSummary('tiktok', (int) $account->id, $account->tenant_id, $walk);

        $formattedItems = [];
        $username = PlatformPaginator::tiktokUsername($account);

        foreach ($walk['items'] as $video) {
            $formattedItems[] = [
                'id' => Arr::get($video, 'id'),
                'platform_post_id' => Arr::get($video, 'id'),
                'post_type' => 'video',
                'caption' => trim(Arr::get($video, 'title', '') . ' ' . Arr::get($video, 'video_description', '')),
                'description' => Arr::get($video, 'video_description'),
                'media_url' => null, // Display API does not expose raw video files.
                'thumbnail_url' => Arr::get($video, 'cover_image_url'),
                'permalink' => "https://www.tiktok.com/@{$username}/video/" . Arr::get($video, 'id'),
                'published_at' => Arr::get($video, 'create_time')
                    ? date('Y-m-d H:i:s', (int) Arr::get($video, 'create_time'))
                    : null,
                'metadata' => [
                    'view_count' => (int) Arr::get($video, 'view_count', 0),
                    'like_count' => (int) Arr::get($video, 'like_count', 0),
                    'comment_count' => (int) Arr::get($video, 'comment_count', 0),
                    'embed_link' => Arr::get($video, 'embed_link'),
                ],
            ];
        }

        return ['data' => $formattedItems];
    }

    protected function mapInstagramPostType(?string $mediaType): ?string
    {
        return match ($mediaType) {
            'IMAGE' => 'image',
            'VIDEO' => 'video',
            'CAROUSEL_ALBUM', 'CAROUSEL' => 'image',
            default => 'feed',
        };
    }

    protected function mapFacebookPostType(?string $type): ?string
    {
        return match ($type) {
            'video' => 'video',
            'photo' => 'image',
            default => 'feed',
        };
    }

    protected function extractFacebookMediaUrl(array $post): ?string
    {
        if (isset($post['attachments']['data'][0]['media']['image']['src'])) {
            return $post['attachments']['data'][0]['media']['image']['src'];
        }

        if (isset($post['attachments']['data'][0]['media']['video']['thumbnail_src'])) {
            return $post['attachments']['data'][0]['media']['video']['thumbnail_src'];
        }

        return $post['full_picture'] ?? null;
    }
}