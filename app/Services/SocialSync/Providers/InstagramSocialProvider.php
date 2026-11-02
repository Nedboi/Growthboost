<?php

namespace App\Services\SocialSync\Providers;

use App\Enums\AccountType;
use App\Enums\StatusEnum;
use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\SocialSync\Contracts\ProviderException;
use App\Services\SocialSync\Contracts\SocialMediaProviderInterface;
use App\Services\SocialSync\InstagramOAuthStateStore;
use App\Services\SocialSync\TokenVault;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

// P1
/**
 * InstagramSocialProvider — inbound Instagram sync (official Graph API only).
 *
 * Flow: connect() → Meta OAuth → callback() exchanges code, resolves the
 * IG professional account, persists the tenant-scoped SocialAccount with
 * encrypted credentials → listMedia()/getMedia() via TokenVault tokens →
 * normalizeMedia() → SocialContent rows (dedupe key tenant/platform/post).
 *
 * Outbound publishing (Account::send/post*) is NOT touched by this class.
 */
class InstagramSocialProvider implements SocialMediaProviderInterface
{
    public const SCOPES = [
        'instagram_basic',
        'instagram_manage_insights',
        'pages_show_list',
        'pages_read_engagement',
        'business_management',
    ];

    public const MEDIA_FIELDS = 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp,like_count,comments_count,children{id,media_type,media_url,thumbnail_url,permalink,timestamp}';

    public function __construct(
        protected TokenVault $vault,
    ) {}

    public function slug(): string
    {
        return 'instagram';
    }

    public function supportsWebhooks(): bool
    {
        return true;
    }

    public function connect(MediaPlatform $platform, User $user): string
    {
        $cfg = $platform->configuration;
        $clientId = (string) ($cfg->client_id ?? '');

        if ($clientId === '') {
            throw new ProviderException('Instagram is not configured (missing client_id).', ProviderException::CONFIG);
        }

        $state = bin2hex(random_bytes(16));
        InstagramOAuthStateStore::put($state, (int) $user->id, (int) $user->tenant_id, (int) $platform->id);

        $params = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $this->callbackUrl($platform),
            'response_type' => 'code',
            'scope' => implode(',', self::SCOPES),
            'state' => $state,
        ]);

        return 'https://www.facebook.com/' . ($cfg->app_version ?? 'v21.0') . '/dialog/oauth?' . $params;
    }

    public function callback(MediaPlatform $platform, User $user, array $query): SocialAccount
    {
        if (! empty($query['error'])) {
            throw new ProviderException(
                'Instagram authorization was denied: ' . mb_substr((string) $query['error'], 0, 160),
                ProviderException::AUTH
            );
        }

        $code = (string) ($query['code'] ?? '');
        $state = (string) ($query['state'] ?? '');

        if ($code === '') {
            throw new ProviderException('Instagram callback missing authorization code.', ProviderException::AUTH);
        }

        // State must resolve to THIS user (CSRF + tenant binding).
        $ctx = $state !== '' ? InstagramOAuthStateStore::pull($state) : null;

        if ($ctx === null || (int) $ctx['user_id'] !== (int) $user->id) {
            throw new ProviderException('Instagram OAuth state invalid or expired — please reconnect.', ProviderException::AUTH);
        }

        $tokenPayload = $this->exchangeCode($platform, $code);
        $longLived = $this->exchangeLongLived($platform, (string) ($tokenPayload['access_token'] ?? ''));

        $accessToken = (string) ($longLived['access_token'] ?? $tokenPayload['access_token'] ?? '');
        $expiresIn = (int) ($longLived['expires_in'] ?? $tokenPayload['expires_in'] ?? 0);

        if ($accessToken === '') {
            throw new ProviderException('Instagram token exchange returned no access token.', ProviderException::AUTH);
        }

        $identity = $this->resolveIdentity($platform, $accessToken);

        return $this->persistAccount($platform, $user, $identity, $accessToken, $expiresIn);
    }
// P2
    public function refreshToken(SocialAccount $account): SocialAccount
    {
        return $this->vault->refresh($account->loadMissing('platform'));
    }

    /**
     * Resolve the MediaPlatform row explicitly.
     *
     * NOTE: social_accounts has BOTH a legacy `platform` VARCHAR column and
     * a `platform()` BelongsTo relation. Eloquent property access
     * ($account->platform) returns the COLUMN, shadowing the relation.
     * Always resolve via this helper — never $account->platform.
     */
    protected function resolvePlatform(SocialAccount $account): MediaPlatform
    {
        $account->loadMissing('platform');

        $platform = $account->getRelation('platform');

        if (! $platform) {
            $platform = $account->platform()->first();
        }

        if (! $platform) {
            throw new ProviderException('Instagram platform is not configured for this account.', ProviderException::CONFIG);
        }

        return $platform;
    }

    public function getAccount(SocialAccount $account): array
    {
        $token = $this->vault->validToken($account);
        $platform = $this->resolvePlatform($account);
        $cfg = $platform->configuration;
        $base = rtrim((string) ($cfg->graph_api_url ?? 'https://graph.facebook.com'), '/');
        $version = (string) ($cfg->app_version ?? 'v21.0');

        $igId = (string) $account->account_id;
        $resp = Http::withToken($token)->timeout(30)
            ->get("{$base}/{$version}/{$igId}", [
                'fields' => 'id,username,name,account_type,profile_picture_url,followers_count,follows_count,media_count',
            ]);

        $payload = $resp->json() ?? [];
        $this->throwIfApiError($payload, $resp->status(), 'profile');

        return [
            'id' => (string) ($payload['id'] ?? $igId),
            'username' => $payload['username'] ?? null,
            'name' => $payload['name'] ?? $account->name,
            'account_type' => $payload['account_type'] ?? null,
            'profile_picture_url' => $payload['profile_picture_url'] ?? null,
            'followers_count' => (int) ($payload['followers_count'] ?? 0),
            'follows_count' => (int) ($payload['follows_count'] ?? 0),
            'media_count' => (int) ($payload['media_count'] ?? 0),
        ];
    }

    public function listMedia(SocialAccount $account, ?string $cursor = null, int $limit = 25): array
    {
        $token = $this->vault->validToken($account);
        $platform = $this->resolvePlatform($account);
        $cfg = $platform->configuration;
        $base = rtrim((string) ($cfg->graph_api_url ?? 'https://graph.facebook.com'), '/');
        $version = (string) ($cfg->app_version ?? 'v21.0');

        // Cursor resumes a previous walk; otherwise start at the edge.
        $url = $cursor
            ?? "{$base}/{$version}/{$account->account_id}/media?" . http_build_query([
                'fields' => self::MEDIA_FIELDS,
                'limit' => min(max($limit, 1), 50),
            ]);

        $resp = Http::withToken($token)->timeout(60)->get($url);
        $payload = $resp->json() ?? [];
        $this->throwIfApiError($payload, $resp->status(), 'media list');

        return [
            'items' => array_values((array) ($payload['data'] ?? [])),
            'next_cursor' => $payload['paging']['next'] ?? null,
            'has_more' => isset($payload['paging']['next']),
        ];
    }

    public function getMedia(SocialAccount $account, string $platformMediaId): array
    {
        $token = $this->vault->validToken($account);
        $platform = $this->resolvePlatform($account);
        $cfg = $platform->configuration;
        $base = rtrim((string) ($cfg->graph_api_url ?? 'https://graph.facebook.com'), '/');
        $version = (string) ($cfg->app_version ?? 'v21.0');

        $resp = Http::withToken($token)->timeout(30)
            ->get("{$base}/{$version}/{$platformMediaId}", ['fields' => self::MEDIA_FIELDS]);

        $payload = $resp->json() ?? [];
        $this->throwIfApiError($payload, $resp->status(), 'media detail');

        return $payload;
    }
// P3
    /**
     * Normalize: IMAGE | VIDEO | CAROUSEL_ALBUM (+ REELS via VIDEO w/ permalink).
     * Carousel keeps ALL children (not just the first) for the media library.
     */
    public function normalizeMedia(array $raw): array
    {
        $mediaType = strtoupper((string) ($raw['media_type'] ?? ''));
        $permalink = (string) ($raw['permalink'] ?? '');

        $postType = match ($mediaType) {
            'IMAGE' => 'image',
            'VIDEO' => str_contains($permalink, '/reel/') ? 'reel' : 'video',
            'CAROUSEL_ALBUM', 'CAROUSEL' => 'carousel',
            'REELS' => 'reel',
            'STORY' => 'story',
            default => 'feed',
        };

        $children = [];
        foreach ((array) ($raw['children']['data'] ?? []) as $child) {
            $children[] = [
                'id' => (string) ($child['id'] ?? ''),
                'media_type' => (string) ($child['media_type'] ?? ''),
                'media_url' => $child['media_url'] ?? null,
                'thumbnail_url' => $child['thumbnail_url'] ?? null,
                'permalink' => $child['permalink'] ?? null,
                'timestamp' => $child['timestamp'] ?? null,
            ];
        }

        return [
            'platform_post_id' => (string) ($raw['id'] ?? ''),
            'post_type' => $postType,
            'caption' => isset($raw['caption']) ? (string) $raw['caption'] : null,
            'description' => null,
            'media_url' => $raw['media_url'] ?? null,
            'thumbnail_url' => $raw['thumbnail_url'] ?? null,
            'permalink' => $permalink !== '' ? $permalink : null,
            'published_at' => $this->parseTimestamp($raw['timestamp'] ?? null),
            'metadata' => [
                'media_type' => $mediaType,
                'like_count' => (int) ($raw['like_count'] ?? 0),
                'comments_count' => (int) ($raw['comments_count'] ?? 0),
                'children_count' => count($children),
                'children' => $children,
            ],
        ];
    }

    public function disconnect(SocialAccount $account): void
    {
        // Local state is authoritative. Best-effort platform deauth would go
        // here (Meta has no generic per-user revoke for IG); we never fail
        // the merchant disconnect because a remote call failed.
        $account->forceFill(['is_connected' => StatusEnum::false->status()])->save();

        Log::channel('ai')->info('Instagram account disconnected', [
            'account_id' => $account->id,
            'tenant_id' => $account->tenant_id,
        ]);
    }
// P4
    protected function callbackUrl(MediaPlatform $platform): string
    {
        return url('/user/social/instagram/callback');
    }

    protected function exchangeCode(MediaPlatform $platform, string $code): array
    {
        $cfg = $platform->configuration;
        $base = rtrim((string) ($cfg->graph_api_url ?? 'https://graph.facebook.com'), '/');
        $version = (string) ($cfg->app_version ?? 'v21.0');

        $resp = Http::asForm()->timeout(30)->post("{$base}/{$version}/oauth/access_token", [
            'client_id' => (string) ($cfg->client_id ?? ''),
            'client_secret' => (string) ($cfg->client_secret ?? ''),
            'redirect_uri' => $this->callbackUrl($platform),
            'code' => $code,
        ]);

        $payload = $resp->json() ?? [];
        $this->throwIfApiError($payload, $resp->status(), 'token exchange');

        return $payload;
    }

    protected function exchangeLongLived(MediaPlatform $platform, string $shortToken): array
    {
        if ($shortToken === '') {
            return [];
        }

        $cfg = $platform->configuration;
        $base = rtrim((string) ($cfg->graph_api_url ?? 'https://graph.facebook.com'), '/');
        $version = (string) ($cfg->app_version ?? 'v21.0');

        $resp = Http::timeout(30)->get("{$base}/{$version}/oauth/access_token", [
            'grant_type' => 'fb_exchange_token',
            'client_id' => (string) ($cfg->client_id ?? ''),
            'client_secret' => (string) ($cfg->client_secret ?? ''),
            'fb_exchange_token' => $shortToken,
        ]);

        if ($resp->failed()) {
            return [];
        }

        return $resp->json() ?? [];
    }

    protected function resolveIdentity(MediaPlatform $platform, string $token): array
    {
        $cfg = $platform->configuration;
        $base = rtrim((string) ($cfg->graph_api_url ?? 'https://graph.facebook.com'), '/');
        $version = (string) ($cfg->app_version ?? 'v21.0');

        $pagesResp = Http::withToken($token)->timeout(30)
            ->get("{$base}/{$version}/me/accounts", ['fields' => 'id,name,instagram_business_account{id,username,name}']);

        $pagesPayload = $pagesResp->json() ?? [];
        $this->throwIfApiError($pagesPayload, $pagesResp->status(), 'page list');

        foreach ((array) ($pagesPayload['data'] ?? []) as $page) {
            $ig = $page['instagram_business_account'] ?? null;

            if (is_array($ig) && ! empty($ig['id'])) {
                return [
                    'ig_id' => (string) $ig['id'],
                    'username' => (string) ($ig['username'] ?? ''),
                    'name' => (string) ($ig['name'] ?? $page['name'] ?? ''),
                    'page_id' => (string) ($page['id'] ?? ''),
                ];
            }
        }

        throw new ProviderException(
            'No Instagram professional account is linked to your Facebook Pages. Link one in Page Settings, then reconnect.',
            ProviderException::CONFIG
        );
    }
// P5
    protected function persistAccount(
        MediaPlatform $platform,
        User $user,
        array $identity,
        string $accessToken,
        int $expiresIn
    ): SocialAccount {
        $expiry = $expiresIn > 0 ? now()->addSeconds($expiresIn) : now()->addDays(60);

        // Tenant/user come from the AUTHENTICATED session — never the query.
        $account = SocialAccount::firstOrNew([
            'platform_id' => $platform->id,
            'account_id' => $identity['ig_id'],
            'user_id' => $user->id,
        ]);

        $info = (array) ($account->account_information ?? []);
        unset($info['token'], $info['refresh_token'], $info['access_token']);
        unset($info['needs_reconnect'], $info['needs_reconnect_at'], $info['needs_reconnect_reason']);
        $info = array_merge($info, [
            'name' => $identity['name'] ?? $identity['username'] ?? null,
            'username' => $identity['username'] ?? null,
            'ig_id' => $identity['ig_id'],
            'page_id' => $identity['page_id'] ?? null,
            'connected_via' => 'instagram_provider',
            'token_refreshed_at' => now()->toIso8601String(),
        ]);

        $account->forceFill([
            'platform_id' => $platform->id,
            'user_id' => $user->id,
            'tenant_id' => $user->tenant_id,
            'subscription_id' => $user->runningSubscription?->id,
            'name' => $identity['name'] ?? $identity['username'] ?? $account->name,
            'account_id' => $identity['ig_id'],
            'account_information' => $info,
            'status' => StatusEnum::true->status(),
            'is_connected' => StatusEnum::true->status(),
            'is_official' => StatusEnum::true->status(),
            'account_type' => (string) AccountType::PROFILE->value,
            'token' => $accessToken,
            'access_token_expire_at' => $expiry,
            'refresh_token' => $accessToken,
            'refresh_token_expire_at' => $expiry,
        ])->save();

        Log::channel('ai')->info('Instagram account connected', [
            'account_id' => $account->id,
            'tenant_id' => $account->tenant_id,
        ]);

        return $account->fresh('platform');
    }

    protected function parseTimestamp(mixed $ts): ?string
    {
        if (! $ts) {
            return null;
        }

        try {
            return \Carbon\Carbon::parse((string) $ts)->toDateTimeString();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @throws ProviderException */
    protected function throwIfApiError(array $payload, int $httpStatus, string $op): void
    {
        $error = $payload['error'] ?? null;

        if (! $error && $httpStatus < 400) {
            return;
        }

        $code = (int) (is_array($error) ? ($error['code'] ?? $httpStatus) : $httpStatus);
        $message = (string) (is_array($error) ? ($error['message'] ?? "HTTP {$httpStatus}") : "HTTP {$httpStatus}");
        $lower = strtolower($message);

        if ($httpStatus === 429 || $code === 4 || $code === 17 || str_contains($lower, 'rate limit')) {
            throw new ProviderException("Instagram rate limited during {$op}.", ProviderException::RATE_LIMIT);
        }

        if (in_array($code, [190, 102, 10, 200, 298], true)
            || str_contains($lower, 'invalid oauth')
            || str_contains($lower, 'expired')
            || str_contains($lower, 'revoked')
            || str_contains($lower, 'permission')) {
            throw new ProviderException("Instagram auth failed during {$op}.", ProviderException::AUTH);
        }

        throw new ProviderException("Instagram API error during {$op} (code {$code}).", ProviderException::TRANSIENT);
    }
}





