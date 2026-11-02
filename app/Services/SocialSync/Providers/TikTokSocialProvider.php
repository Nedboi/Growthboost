<?php

namespace App\Services\SocialSync\Providers;

use App\Enums\AccountType;
use App\Enums\StatusEnum;
use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\SocialSync\Contracts\ProviderException;
use App\Services\SocialSync\Contracts\SocialMediaProviderInterface;
use App\Services\SocialSync\Exceptions\TokenRefreshException;
use App\Services\SocialSync\TikTokOAuthStateStore;
use App\Services\SocialSync\TikTokPkceStore;
use App\Services\SocialSync\TokenVault;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * TikTokSocialProvider - inbound TikTok sync (official Display API only).
 *
 * Flow: connect() -> TikTok OAuth (Login Kit, PKCE S256 mandatory) ->
 * callback() exchanges the code for the access+refresh token pair, resolves
 * the viewer via GET /v2/user/info/, persists ONE tenant-scoped
 * SocialAccount (open_id) with encrypted tokens -> listMedia()/getMedia()
 * read POST /v2/video/list/ + /v2/video/query/ with TokenVault tokens ->
 * normalizeMedia() -> SocialContent rows (dedupe key tenant/platform/post).
 *
 * Display API constraints (full audit in docs/tiktok-inbound-sync.md):
 * - PUBLIC videos only - private/unlisted posts are never returned.
 * - No media-change webhook (only deauthorization) - polling-driven sync.
 * - max_count <= 20, cursor/has_more pagination, rate-limited responses.
 * - No video file URLs exposed - cover image (thumbnail) + permalink only.
 * - Unaudited apps only expose the developer account + testers' videos.
 *
 * Outbound publishing (Account\tiktok Account::send, PublisherService,
 * CoreController /account/tiktok/*) is NOT touched by this class - only the
 * SHARED token infrastructure is reused (TokenVault ->
 * Account::refreshAccessToken with grant_type=refresh_token).
 */
class TikTokSocialProvider implements SocialMediaProviderInterface
{
    /**
     * Inbound least-privilege scopes (Login Kit). video.list powers the
     * Display API; user.info.basic/profile power /v2/user/info/ identity.
     * NOTE: the app must have these scopes active in the TikTok developer
     * console - requesting a scope the app lacks fails the authorize step.
     */
    public const SCOPES = [
        'user.info.basic',
        'user.info.profile',
        'video.list',
    ];

    /** Display API video fields (POST /v2/video/list/ and /v2/video/query/). */
    public const VIDEO_FIELDS = 'id,create_time,title,video_description,cover_image_url,share_url,embed_link,duration,like_count,comment_count,share_count,view_count';

    /** GET /v2/user/info/ fields. */
    public const USER_FIELDS = 'open_id,union_id,display_name,avatar_url,username';

    /** Display API hard cap for max_count. */
    public const MAX_PAGE_SIZE = 20;

    public function __construct(
        protected TokenVault $vault,
    ) {}

    public function slug(): string
    {
        return 'tiktok';
    }

    public function supportsWebhooks(): bool
    {
        // Display API has no media-change webhook (only the deauthorization
        // event) - inbound sync is polling-driven (manual / scheduled), like
        // Facebook/Instagram.
        return false;
    }

    public function connect(MediaPlatform $platform, User $user): string
    {
        $cfg = $platform->configuration;
        $clientKey = (string) ($cfg->client_key ?? '');

        if ($clientKey === '') {
            throw new ProviderException('TikTok is not configured (missing client_key).', ProviderException::CONFIG);
        }

        // CSRF + tenant binding nonce (one-time, cache-backed).
        $state = bin2hex(random_bytes(16));
        TikTokOAuthStateStore::put($state, (int) $user->id, (int) $user->tenant_id, (int) $platform->id);

        // PKCE is MANDATORY for TikTok (S256) - the verifier is stored
        // server-side keyed by state (shared TikTokPkceStore, same store the
        // outbound connect flow uses; different state nonces never collide).
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        TikTokPkceStore::put($state, $verifier);

        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $params = http_build_query([
            'client_key' => $clientKey,
            'response_type' => 'code',
            'redirect_uri' => $this->callbackUrl(),
            'scope' => implode(',', self::SCOPES),
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);

        $base = rtrim((string) ($cfg->authorize_url ?? 'https://www.tiktok.com/v2/auth/authorize/'), '?');

        return $base . '?' . $params;
    }

    public function callback(MediaPlatform $platform, User $user, array $query): SocialAccount
    {
        if (! empty($query['error'])) {
            throw new ProviderException(
                'TikTok authorization was denied: ' . mb_substr((string) $query['error'], 0, 160),
                ProviderException::AUTH
            );
        }

        $code = (string) ($query['code'] ?? '');
        $state = (string) ($query['state'] ?? '');

        if ($code === '') {
            throw new ProviderException('TikTok callback missing authorization code.', ProviderException::AUTH);
        }

        // State must resolve to THIS user + platform (CSRF + tenant binding).
        $ctx = $state !== '' ? TikTokOAuthStateStore::pull($state) : null;

        if ($ctx === null
            || (int) $ctx['user_id'] !== (int) $user->id
            || (int) $ctx['platform_id'] !== (int) $platform->id) {
            throw new ProviderException('TikTok OAuth state invalid or expired - please reconnect.', ProviderException::AUTH);
        }

        // PKCE verifier is one-time and mandatory for the token exchange.
        $verifier = TikTokPkceStore::pull($state);

        if ($verifier === null || $verifier === '') {
            throw new ProviderException('TikTok PKCE verifier missing or expired - please reconnect.', ProviderException::AUTH);
        }

        $tokenPayload = $this->exchangeCode($platform, $code, $verifier);
        $accessToken = (string) ($tokenPayload['access_token'] ?? '');

        if ($accessToken === '') {
            throw new ProviderException('TikTok token exchange returned no access token.', ProviderException::AUTH);
        }

        // Fail fast when the granted scope set cannot run Display API sync
        // (e.g. the app lacks video.list, or scopes were not activated).
        $granted = strtolower(str_replace(',', ' ', (string) ($tokenPayload['scope'] ?? '')));

        if ($granted !== '' && ! preg_match('/\bvideo\.list\b/', $granted)) {
            throw new ProviderException('TikTok app was not granted the video.list scope - reconnect required.', ProviderException::AUTH);
        }

        $viewer = $this->resolveViewer($platform, $accessToken);

        return $this->persistAccount($platform, $user, $viewer, $tokenPayload);
    }

    public function refreshToken(SocialAccount $account): SocialAccount
    {
        return $this->vault->refresh($account->loadMissing('platform'));
    }

    /**
     * NOTE: social_accounts has BOTH a legacy `platform` VARCHAR column and
     * a `platform()` BelongsTo relation. Eloquent property access
     * ($account->platform) returns the COLUMN, shadowing the relation.
     * Always resolve via this helper - never $account->platform.
     */
    protected function resolvePlatform(SocialAccount $account): MediaPlatform
    {
        $account->loadMissing('platform');

        $platform = $account->getRelation('platform');

        if (! $platform) {
            $platform = $account->platform()->first();
        }

        if (! $platform) {
            throw new ProviderException('TikTok platform is not configured for this account.', ProviderException::CONFIG);
        }

        return $platform;
    }

    public function getAccount(SocialAccount $account): array
    {
        $token = $this->tokenFor($account);
        $platform = $this->resolvePlatform($account);

        $resp = Http::withToken($token)->timeout(30)
            ->get($this->userInfoUrl($platform));

        $payload = $resp->json() ?? [];
        $this->throwIfApiError($payload, $resp->status(), 'account profile');

        $user = (array) ($payload['data']['user'] ?? $payload['user'] ?? []);

        return [
            'id' => (string) ($user['open_id'] ?? $account->account_id),
            'username' => $user['username'] ?? null,
            'name' => $user['display_name'] ?? $account->name,
            'avatar_url' => $user['avatar_url'] ?? null,
        ];
    }

    /**
     * Vault-backed token access. TokenRefreshException is NOT a
     * ProviderException - translate it so the sync orchestrator applies the
     * same taxonomy (auth -> reconnect UX, otherwise retry later).
     *
     * @throws ProviderException
     */
    protected function tokenFor(SocialAccount $account): string
    {
        try {
            return $this->vault->validToken($account);
        } catch (TokenRefreshException $e) {
            throw new ProviderException(
                'TikTok token unavailable: ' . $e->getMessage(),
                $e->needsReconnect() ? ProviderException::AUTH : ProviderException::TRANSIENT,
                $e
            );
        }
    }

    /**
     * POST /v2/video/list/ - cursor/has_more pagination, max_count <= 20.
     * The first page omits `cursor`; subsequent pages resume with the opaque
     * cursor returned by the previous page.
     */
    public function listMedia(SocialAccount $account, ?string $cursor = null, int $limit = 25): array
    {
        $token = $this->tokenFor($account);
        $platform = $this->resolvePlatform($account);

        $body = ['max_count' => min(max($limit, 1), self::MAX_PAGE_SIZE)];

        if ($cursor !== null && $cursor !== '') {
            $body['cursor'] = is_numeric($cursor) ? (int) $cursor : $cursor;
        }

        $resp = Http::withToken($token)->timeout(60)
            ->asJson()
            ->post($this->videoListUrl($platform), $body);

        $payload = $resp->json() ?? [];
        $this->throwIfApiError($payload, $resp->status(), 'media list');

        $data = (array) ($payload['data'] ?? []);
        $hasMore = (bool) ($data['has_more'] ?? false);
        $nextCursor = $data['cursor'] ?? null;

        return [
            'items' => array_values((array) ($data['videos'] ?? [])),
            'next_cursor' => $hasMore && $nextCursor !== null && $nextCursor !== '' ? (string) $nextCursor : null,
            'has_more' => $hasMore,
        ];
    }

    /**
     * POST /v2/video/query/ - single-object lookup (the Display API has no
     * per-id GET endpoint). Returns the FIRST matching video as a flat raw
     * item ready for normalizeMedia().
     */
    public function getMedia(SocialAccount $account, string $platformMediaId): array
    {
        $token = $this->tokenFor($account);
        $platform = $this->resolvePlatform($account);

        $resp = Http::withToken($token)->timeout(30)
            ->asJson()
            ->post($this->videoQueryUrl($platform), [
                'filters' => ['video_ids' => [$platformMediaId]],
            ]);

        $payload = $resp->json() ?? [];
        $this->throwIfApiError($payload, $resp->status(), 'media detail');

        $video = array_values((array) ($payload['data']['videos'] ?? []))[0] ?? null;

        if (! is_array($video)) {
            throw new ProviderException("TikTok video {$platformMediaId} was not found.", ProviderException::TRANSIENT);
        }

        return $video;
    }

    /**
     * Normalize one raw Display API video into the shared SocialContent
     * shape (same media library as Instagram/Facebook - no TikTok-specific
     * schema). The Display API returns videos ONLY, so post_type is always
     * `video` and media_url stays NULL (no file URLs are exposed officially)
     * - the cover image lands in thumbnail_url and the official share link
     * keeps the row clickable, mirroring Instagram reels / Facebook feed
     * videos. caption = title + description (matches the legacy outbound
     * library rows so dedupe keys line up across pipelines).
     */
    public function normalizeMedia(array $raw): array
    {
        $permalink = (string) ($raw['share_url'] ?? '');

        if ($permalink === '') {
            $permalink = (string) ($raw['embed_link'] ?? '');
        }

        $title = trim((string) ($raw['title'] ?? ''));
        $description = trim((string) ($raw['video_description'] ?? ''));
        $captionParts = array_filter([$title, $description], fn (string $part) => $part !== '');

        return [
            'platform_post_id' => (string) ($raw['id'] ?? ''),
            'post_type' => 'video',
            'caption' => $captionParts !== [] ? implode(' ', $captionParts) : null,
            'description' => $description !== '' ? $description : null,
            // Display API exposes no video file URLs - cover + permalink only.
            'media_url' => null,
            'thumbnail_url' => $raw['cover_image_url'] ?? null,
            'permalink' => $permalink !== '' ? $permalink : null,
            'published_at' => $this->parseTimestamp($raw['create_time'] ?? null),
            'metadata' => [
                'duration' => (int) ($raw['duration'] ?? 0),
                'view_count' => (int) ($raw['view_count'] ?? 0),
                'like_count' => (int) ($raw['like_count'] ?? 0),
                'comment_count' => (int) ($raw['comment_count'] ?? 0),
                'share_count' => (int) ($raw['share_count'] ?? 0),
                'title' => $title !== '' ? $title : null,
                'cover_image_url' => $raw['cover_image_url'] ?? null,
                'share_url' => $raw['share_url'] ?? null,
                'embed_link' => $raw['embed_link'] ?? null,
                'create_time' => $raw['create_time'] ?? null,
            ],
        ];
    }

    public function disconnect(SocialAccount $account): void
    {
        // Local state is authoritative - the merchant disconnect succeeds even
        // when TikTok is unreachable. Best-effort OFFICIAL deauthorization:
        // POST /v2/oauth/revoke/ revokes the granted access token.
        try {
            $token = (string) $account->token;

            if ($token !== '') {
                $platform = $this->resolvePlatform($account);
                $cfg = $platform->configuration;

                Http::asForm()->timeout(15)->post($this->apiBase($platform) . '/oauth/revoke/', [
                    'token' => $token,
                    'client_key' => (string) ($cfg->client_key ?? ''),
                    'client_secret' => (string) ($cfg->client_secret ?? ''),
                ]);
            }
        } catch (\Throwable) {
            // Best-effort only - never fail the merchant's disconnect.
        }

        $account->forceFill(['is_connected' => StatusEnum::false->status()])->save();

        Log::channel('ai')->info('TikTok account disconnected', [
            'account_id' => $account->id,
            'tenant_id' => $account->tenant_id,
        ]);
    }

    protected function callbackUrl(): string
    {
        return url('/user/social/tiktok/callback');
    }

    /**
     * Versioned Display API base from this platform's configuration.
     * Configuration keys: client_key, client_secret, app_version (shipped in
     * config/settings.php) with optional api_base_url / authorize_url
     * overrides (sandbox endpoints, tests).
     */
    protected function apiBase(MediaPlatform $platform): string
    {
        $cfg = $platform->configuration;
        $base = rtrim((string) ($cfg->api_base_url ?? 'https://open.tiktokapis.com'), '/');
        $version = (string) ($cfg->app_version ?? 'v2');

        return $version !== '' ? "{$base}/{$version}" : $base;
    }

    protected function videoListUrl(MediaPlatform $platform): string
    {
        return $this->apiBase($platform) . '/video/list/?' . http_build_query(['fields' => self::VIDEO_FIELDS]);
    }

    protected function videoQueryUrl(MediaPlatform $platform): string
    {
        return $this->apiBase($platform) . '/video/query/?' . http_build_query(['fields' => self::VIDEO_FIELDS]);
    }

    protected function userInfoUrl(MediaPlatform $platform): string
    {
        return $this->apiBase($platform) . '/user/info/?' . http_build_query(['fields' => self::USER_FIELDS]);
    }

    /**
     * Exchange the authorization code for the access + refresh token pair
     * (PKCE verifier required, grant_type=authorization_code). The response
     * may be flat or `data`-wrapped depending on the API version - normalize
     * to a flat token array. Any error here is an AUTH failure (denied,
     * expired or replayed code).
     *
     * @throws ProviderException
     */
    protected function exchangeCode(MediaPlatform $platform, string $code, string $codeVerifier): array
    {
        $cfg = $platform->configuration;

        $resp = Http::asForm()->timeout(30)->post($this->apiBase($platform) . '/oauth/token/', [
            'client_key' => (string) ($cfg->client_key ?? ''),
            'client_secret' => (string) ($cfg->client_secret ?? ''),
            'code' => urldecode($code),
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->callbackUrl(),
            'code_verifier' => $codeVerifier,
        ]);

        $payload = $resp->json() ?? [];
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        $error = $data['error'] ?? $payload['error'] ?? '';
        $errorString = is_string($error) ? trim($error) : '';
        $errorArray = is_array($error) ? $error : [];
        $errorCode = $data['error_code'] ?? $payload['error_code'] ?? 0;
        $nestedCode = is_array($errorArray) ? trim((string) ($errorArray['code'] ?? '')) : '';

        $failed = $resp->failed()
            || ($errorString !== '' && strtolower($errorString) !== 'ok')
            || ($nestedCode !== '' && strtolower($nestedCode) !== 'ok')
            || (is_numeric($errorCode) && (int) $errorCode !== 0);

        if ($failed) {
            $description = (string) ($payload['error_description'] ?? $data['error_description'] ?? $payload['message'] ?? '');
            $detail = $errorString !== '' ? $errorString . ' ' . $description : "HTTP {$resp->status()}";

            throw new ProviderException(
                'TikTok token exchange failed: ' . mb_substr(trim($detail), 0, 160),
                ProviderException::AUTH
            );
        }

        return (array) $data;
    }

    /**
     * Official viewer identity via GET /v2/user/info/ (scopes
     * user.info.basic / user.info.profile). Kept in account_information for
     * display only - never used for tenant/user binding (that comes from the
     * authenticated session).
     *
     * @return array{id: string, union_id: ?string, display_name: ?string, avatar_url: ?string, username: ?string}
     * @throws ProviderException
     */
    protected function resolveViewer(MediaPlatform $platform, string $token): array
    {
        $resp = Http::withToken($token)->timeout(30)->get($this->userInfoUrl($platform));

        $payload = $resp->json() ?? [];
        $this->throwIfApiError($payload, $resp->status(), 'viewer resolution');

        $user = (array) ($payload['data']['user'] ?? $payload['user'] ?? []);
        $openId = (string) ($user['open_id'] ?? '');

        if ($openId === '') {
            throw new ProviderException('TikTok viewer identity could not be resolved.', ProviderException::AUTH);
        }

        return [
            'id' => $openId,
            'union_id' => isset($user['union_id']) && $user['union_id'] !== '' ? (string) $user['union_id'] : null,
            'display_name' => $user['display_name'] ?? null,
            'avatar_url' => $user['avatar_url'] ?? null,
            'username' => $user['username'] ?? null,
        ];
    }

    /**
     * Persist ONE tenant-scoped SocialAccount for the TikTok user (keying
     * like Instagram/Facebook: platform + account id + user = same row, so
     * reconnects are idempotent). Tenant/user come from the AUTHENTICATED
     * session - never from API responses.
     */
    protected function persistAccount(
        MediaPlatform $platform,
        User $user,
        array $viewer,
        array $tokenPayload
    ): SocialAccount {
        $openId = (string) ($viewer['id'] ?? '');
        $accessToken = (string) ($tokenPayload['access_token'] ?? '');
        $refreshToken = (string) ($tokenPayload['refresh_token'] ?? '');
        $expiresIn = (int) ($tokenPayload['expires_in'] ?? 0);
        $refreshExpiresIn = (int) ($tokenPayload['refresh_expires_in'] ?? 0);

        if ($openId === '' || $accessToken === '') {
            throw new ProviderException('TikTok authorization returned no token - reconnect required.', ProviderException::AUTH);
        }

        $account = SocialAccount::firstOrNew([
            'platform_id' => $platform->id,
            'account_id' => $openId,
            'user_id' => $user->id,
        ]);

        $info = (array) ($account->account_information ?? []);
        unset($info['token'], $info['refresh_token'], $info['access_token']);
        unset($info['needs_reconnect'], $info['needs_reconnect_at'], $info['needs_reconnect_reason']);
        $info = array_merge($info, [
            'name' => $viewer['display_name'] ?? null,
            'open_id' => $openId,
            'union_id' => $viewer['union_id'] ?? null,
            'display_name' => $viewer['display_name'] ?? null,
            'avatar_url' => $viewer['avatar_url'] ?? null,
            'username' => $viewer['username'] ?? null,
            'scope' => $tokenPayload['scope'] ?? null,
            'connected_via' => 'tiktok_provider',
            'token_refreshed_at' => now()->toIso8601String(),
        ]);

        $account->forceFill([
            'platform_id' => $platform->id,
            'user_id' => $user->id,
            'tenant_id' => $user->tenant_id,
            'subscription_id' => $user->runningSubscription?->id,
            'name' => $viewer['display_name'] ?? $account->name ?? 'TikTok',
            'account_id' => $openId,
            'account_information' => $info,
            'status' => StatusEnum::true->status(),
            'is_connected' => StatusEnum::true->status(),
            'is_official' => StatusEnum::true->status(),
            'account_type' => (string) AccountType::PROFILE->value,
            'token' => $accessToken,
            // TikTok access tokens live ~86400s; TokenVault refreshes via
            // grant_type=refresh_token inside the 24h window.
            'access_token_expire_at' => now()->addSeconds($expiresIn > 0 ? $expiresIn : 86400),
            'refresh_token' => $refreshToken,
            'refresh_token_expire_at' => now()->addSeconds($refreshExpiresIn > 0 ? $refreshExpiresIn : 365 * 24 * 60 * 60),
        ])->save();

        Log::channel('ai')->info('TikTok account connected', [
            'account_id' => $account->id,
            'tenant_id' => $account->tenant_id,
            'open_id' => $openId,
        ]);

        return $account->fresh(['platform']);
    }

    protected function parseTimestamp(mixed $ts): ?string
    {
        if ($ts === null || $ts === '') {
            return null;
        }

        if (is_numeric($ts)) {
            return \Carbon\Carbon::createFromTimestamp((int) $ts)->toDateTimeString();
        }

        try {
            return \Carbon\Carbon::parse((string) $ts)->toDateTimeString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Display API error taxonomy - same categories as every other provider:
     * 429/rate_limit* -> rate_limit (back off), token/scope/permission loss ->
     * auth (reconnect UX), everything else -> transient (retry later).
     *
     * TikTok shapes handled:
     * - Display API: HTTP 200/4xx with {"error": {"code": "...", "message": "..."}}
     * - token endpoint: {"error": "...", "error_description": "..."} flat or
     *   nested under `data`, plus numeric error_code variants.
     *
     * @throws ProviderException
     */
    protected function throwIfApiError(array $payload, int $httpStatus, string $op): void
    {
        $error = $payload['error'] ?? null;
        $errorArray = is_array($error) ? $error : [];

        $apiCode = strtolower(trim((string) ($errorArray['code'] ?? '')));
        $apiMessage = strtolower((string) ($errorArray['message'] ?? ''));
        $oauthError = is_string($error) ? strtolower(trim($error)) : '';
        $oauthDescription = strtolower((string) ($payload['error_description'] ?? ''));

        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $dataError = $data['error'] ?? null;
        $dataErrorString = is_string($dataError) ? strtolower($dataError) : '';
        $dataErrorArray = is_array($dataError) ? $dataError : [];
        $nestedCode = strtolower(trim((string) ($dataErrorArray['code'] ?? '')));
        $nestedMessage = strtolower((string) ($dataErrorArray['message'] ?? ''));
        $errorCodeNumeric = $data['error_code'] ?? $payload['error_code'] ?? null;

        $hasError = $httpStatus >= 400
            || ($apiCode !== '' && $apiCode !== 'ok')
            || ($oauthError !== '' && $oauthError !== 'ok')
            || $dataErrorString !== ''
            || ($nestedCode !== '' && $nestedCode !== 'ok')
            || (is_numeric($errorCodeNumeric) && (int) $errorCodeNumeric !== 0);

        if (! $hasError) {
            return;
        }

        $haystack = implode(' ', [
            $apiCode, $apiMessage, $oauthError, $oauthDescription,
            $dataErrorString, $nestedCode, $nestedMessage,
        ]);

        // Rate limits FIRST: HTTP 429 or any rate_limit style message -
        // back off without flagging reconnect.
        if ($httpStatus === 429
            || str_contains($haystack, 'rate_limit')
            || str_contains($haystack, 'rate limit')
            || str_contains($haystack, 'too many')) {
            throw new ProviderException("TikTok rate limited during {$op}.", ProviderException::RATE_LIMIT);
        }

        // Token/scope loss: 401/403, invalid_grant (refresh), access-token
        // errors, missing scope/permission, revocation/deauthorization,
        // expired tokens -> merchant must reconnect.
        if ($httpStatus === 401
            || $httpStatus === 403
            || in_array($oauthError, ['invalid_grant', 'invalid_client', 'invalid_code', 'unauthorized'], true)
            || str_contains($haystack, 'access_token')
            || str_contains($haystack, 'refresh_token')
            || str_contains($haystack, 'unauthorized')
            || str_contains($haystack, 'permission')
            || str_contains($haystack, 'scope')
            || str_contains($haystack, 'forbidden')
            || str_contains($haystack, 'revoked')
            || str_contains($haystack, 'deauthoriz')
            || str_contains($haystack, 'expired')
            || str_contains($haystack, 'invalid openid')
            || str_contains($haystack, 'openid not found')) {
            throw new ProviderException("TikTok auth failed during {$op}.", ProviderException::AUTH);
        }

        throw new ProviderException("TikTok API error during {$op}.", ProviderException::TRANSIENT);
    }
}
