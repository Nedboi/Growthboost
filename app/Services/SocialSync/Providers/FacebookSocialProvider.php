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
use App\Services\SocialSync\FacebookOAuthStateStore;
use App\Services\SocialSync\TokenVault;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

// P1
/**
 * FacebookSocialProvider — inbound Facebook sync (official Graph API only).
 *
 * Flow: connect() → Meta OAuth (Page permissions) → callback() exchanges the
 * code for a long-lived USER token, resolves every authorized Page via
 * /me/accounts, persists ONE tenant-scoped SocialAccount per Page with the
 * encrypted Page access token → listMedia()/getMedia() read {page}/feed with
 * TokenVault tokens → normalizeMedia() → SocialContent rows (dedupe key
 * tenant/platform/post).
 *
 * Officially authorized surfaces ONLY: Pages the merchant's user token
 * legitimately granted (pages_show_list / pages_read_engagement /
 * pages_read_user_content). No scraping, no private-login endpoints.
 *
 * Token model: the Page token (non-expiring when derived from a long-lived
 * user token) lives in `token` with access_token_expire_at = NULL so
 * TokenVault never exchanges it; the long-lived USER token lives in
 * `refresh_token` for identity re-resolution and disconnect revocation.
 *
 * Outbound publishing (Account::send/post*, PublisherService) is NOT
 * touched by this class.
 */
class FacebookSocialProvider implements SocialMediaProviderInterface
{
    public const SCOPES = [
        'pages_show_list',
        'pages_read_engagement',
        'pages_read_user_content',
    ];

    /** Fields for {page-id}/feed (and single-post detail lookups). */
    public const POST_FIELDS = 'id,message,created_time,permalink_url,status_type,full_picture,attachments{type,media{image{src}},subattachments{type,media{image{src}}}}';

    public const PAGE_FIELDS = 'id,name,access_token,category';

    public function __construct(
        protected TokenVault $vault,
    ) {}

    public function slug(): string
    {
        return 'facebook';
    }

    public function supportsWebhooks(): bool
    {
        // No Facebook webhook endpoint is registered yet — inbound sync is
        // polling-driven (manual / scheduled re-sync), like TikTok.
        return false;
    }

    public function connect(MediaPlatform $platform, User $user): string
    {
        $cfg = $platform->configuration;
        $clientId = (string) ($cfg->client_id ?? '');

        if ($clientId === '') {
            throw new ProviderException('Facebook is not configured (missing client_id).', ProviderException::CONFIG);
        }

        $state = bin2hex(random_bytes(16));
        FacebookOAuthStateStore::put($state, (int) $user->id, (int) $user->tenant_id, (int) $platform->id);

        $params = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $this->callbackUrl(),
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
                'Facebook authorization was denied: ' . mb_substr((string) $query['error'], 0, 160),
                ProviderException::AUTH
            );
        }

        $code = (string) ($query['code'] ?? '');
        $state = (string) ($query['state'] ?? '');

        if ($code === '') {
            $detail = '';
            if (!empty($query['error_reason'])) {
                $detail = ' (' . $query['error_reason'];
                if (!empty($query['error_description'])) {
                    $detail .= ': ' . mb_substr((string) $query['error_description'], 0, 200);
                }
                $detail .= ')';
            }
            Log::warning('Facebook callback received without code', ['query' => $query]);
            throw new ProviderException(
                'Facebook callback missing authorization code. This usually means the redirect URI is not registered in your Facebook App settings. Ensure ' . url('/user/social/facebook/callback') . ' is listed as a Valid OAuth Redirect URI.' . $detail,
                ProviderException::AUTH
            );
        }

        // State must resolve to THIS user + platform (CSRF + tenant binding).
        $ctx = $state !== '' ? FacebookOAuthStateStore::pull($state) : null;

        if ($ctx === null
            || (int) $ctx['user_id'] !== (int) $user->id
            || (int) $ctx['platform_id'] !== (int) $platform->id) {
            throw new ProviderException('Facebook OAuth state invalid or expired - please reconnect.', ProviderException::AUTH);
        }

        $tokenPayload = $this->exchangeCode($platform, $code);
        $longLived = $this->exchangeLongLived($platform, (string) ($tokenPayload['access_token'] ?? ''));

        $userToken = (string) ($longLived['access_token'] ?? $tokenPayload['access_token'] ?? '');
        $expiresIn = (int) ($longLived['expires_in'] ?? $tokenPayload['expires_in'] ?? 0);

        if ($userToken === '') {
            throw new ProviderException('Facebook token exchange returned no access token.', ProviderException::AUTH);
        }

        // Official surfaces only: the viewer's identity plus the Pages their
        // user token legitimately grants. One SocialAccount per Page.
        $viewer = $this->resolveViewer($platform, $userToken);
        $pages = $this->resolvePages($platform, $userToken);

        $primary = null;

        foreach ($pages as $page) {
            $account = $this->persistAccount($platform, $user, $page, $viewer, $userToken, $expiresIn);
            $primary ??= $account;
        }

        return $primary;
    }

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
            throw new ProviderException('Facebook platform is not configured for this account.', ProviderException::CONFIG);
        }

        return $platform;
    }

    public function getAccount(SocialAccount $account): array
    {
        $token = $this->tokenFor($account);
        $platform = $this->resolvePlatform($account);

        $resp = Http::withToken($token)->timeout(30)
            ->get("{$this->graphBase($platform)}/{$account->account_id}", [
                'fields' => 'id,name,category,link,followers_count,fan_count',
            ]);

        $payload = $resp->json() ?? [];
        $this->throwIfApiError($payload, $resp->status(), 'account profile');

        return [
            'id' => (string) ($payload['id'] ?? $account->account_id),
            'name' => $payload['name'] ?? $account->name,
            'category' => $payload['category'] ?? null,
            'link' => $payload['link'] ?? null,
            'followers_count' => (int) ($payload['followers_count'] ?? $payload['fan_count'] ?? 0),
            'fan_count' => (int) ($payload['fan_count'] ?? 0),
        ];
    }

    /**
     * Vault-backed token access. TokenRefreshException is NOT a
     * ProviderException — translate it so the sync orchestrator applies the
     * same taxonomy (auth → reconnect UX, otherwise retry later).
     *
     * @throws ProviderException
     */
    protected function tokenFor(SocialAccount $account): string
    {
        try {
            return $this->vault->validToken($account);
        } catch (TokenRefreshException $e) {
            throw new ProviderException(
                'Facebook token unavailable: ' . $e->getMessage(),
                $e->needsReconnect() ? ProviderException::AUTH : ProviderException::TRANSIENT,
                $e
            );
        }
    }

    public function listMedia(SocialAccount $account, ?string $cursor = null, int $limit = 25): array
    {
        $token = $this->tokenFor($account);
        $platform = $this->resolvePlatform($account);

        // Cursor resumes a previous page URL; otherwise start at the edge.
        $url = $cursor
            ?? "{$this->graphBase($platform)}/{$account->account_id}/feed?" . http_build_query([
                'fields' => self::POST_FIELDS,
                'limit' => min(max($limit, 1), 100),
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
        $token = $this->tokenFor($account);
        $platform = $this->resolvePlatform($account);

        $resp = Http::withToken($token)->timeout(30)
            ->get("{$this->graphBase($platform)}/{$platformMediaId}", ['fields' => self::POST_FIELDS]);

        $payload = $resp->json() ?? [];
        $this->throwIfApiError($payload, $resp->status(), 'media detail');

        return $payload;
    }

    /**
     * Normalize one raw {page}/feed item into the SocialContent shape used by
     * the Instagram sync — same media library, no Facebook-specific schema.
     *
     * Maps: single photo → image, single video → video, multi-photo album →
     * carousel (ALL subattachments kept as children), text/share → feed.
     * Feed attachments expose image previews only — videos keep thumbnail +
     * permalink (media_url null), mirroring Instagram reels.
     */
    public function normalizeMedia(array $raw): array
    {
        $permalink = (string) ($raw['permalink_url'] ?? '');
        $statusType = strtolower((string) ($raw['status_type'] ?? ''));
        $fullPicture = $raw['full_picture'] ?? null;

        // Flatten attachments: albums expose subattachments, single posts
        // expose one attachment. media.image.src is the official image URL
        // Graph returns for the photo / video preview.
        $items = [];

        foreach ((array) data_get($raw, 'attachments.data', []) as $attachment) {
            $subattachments = array_values((array) data_get($attachment, 'subattachments.data', []));

            foreach ($subattachments !== [] ? $subattachments : [$attachment] as $item) {
                $items[] = [
                    'type' => strtolower((string) data_get($item, 'type', '')),
                    'media_url' => data_get($item, 'media.image.src'),
                ];
            }
        }

        $mediaCount = count($items);
        $photoCount = count(array_filter($items, fn (array $item) => $item['type'] === 'photo'));
        $videoCount = count(array_filter($items, fn (array $item) => $item['type'] === 'video'));

        $postType = match (true) {
            $mediaCount > 1 => 'carousel',
            $mediaCount === 1 && $items[0]['type'] === 'photo' => 'image',
            $mediaCount === 1 && $items[0]['type'] === 'video' => 'video',
            $statusType === 'photo' => 'image',
            $statusType === 'video' => 'video',
            default => 'feed',
        };

        $firstImage = collect($items)->first(fn (array $item) => $item['media_url'] !== null);
        $firstPhoto = collect($items)->first(fn (array $item) => $item['type'] === 'photo');

        $children = [];
        foreach ($items as $item) {
            $children[] = [
                'id' => '',
                'media_type' => strtoupper((string) $item['type']),
                'media_url' => $item['type'] === 'photo' ? $item['media_url'] : null,
                'thumbnail_url' => $item['media_url'] ?? null,
                'permalink' => null,
                'timestamp' => null,
            ];
        }

        return [
            'platform_post_id' => (string) ($raw['id'] ?? ''),
            'post_type' => $postType,
            'caption' => isset($raw['message']) ? (string) $raw['message'] : null,
            'description' => null,
            'media_url' => in_array($postType, ['image', 'carousel'], true)
                ? ($firstPhoto['media_url'] ?? null)
                : null,
            'thumbnail_url' => $fullPicture ?? ($firstImage['media_url'] ?? null),
            'permalink' => $permalink !== '' ? $permalink : null,
            'published_at' => $this->parseTimestamp($raw['created_time'] ?? null),
            'metadata' => [
                'status_type' => $statusType,
                'media_count' => $mediaCount,
                'photo_count' => $photoCount,
                'video_count' => $videoCount,
                'children_count' => count($children),
                'children' => $children,
            ],
        ];
    }

    public function disconnect(SocialAccount $account): void
    {
        // Local state is authoritative — the merchant disconnect succeeds even
        // when Meta is unreachable. Best-effort OFFICIAL revocation: delete the
        // app's permissions from the long-lived USER token stored at connect
        // time, which withdraws the Page access GrowthBoost was granted.
        try {
            $info = (array) ($account->account_information ?? []);
            $userFbid = (string) ($info['user_fbid'] ?? '');
            $userToken = (string) $account->refresh_token;

            if ($userFbid !== '' && $userToken !== '') {
                $platform = $this->resolvePlatform($account);

                Http::withToken($userToken)->timeout(15)
                    ->delete("{$this->graphBase($platform)}/{$userFbid}/permissions");
            }
        } catch (\Throwable) {
            // Best-effort only — never fail the merchant's disconnect.
        }

        $account->forceFill(['is_connected' => StatusEnum::false->status()])->save();

        Log::channel('ai')->info('Facebook account disconnected', [
            'account_id' => $account->id,
            'tenant_id' => $account->tenant_id,
        ]);
    }

    protected function callbackUrl(): string
    {
        return url('/user/social/facebook/callback');
    }

    /** Versioned Graph API base for this platform's configuration. */
    protected function graphBase(MediaPlatform $platform): string
    {
        $cfg = $platform->configuration;
        $base = rtrim((string) ($cfg->graph_api_url ?? 'https://graph.facebook.com'), '/');
        $version = (string) ($cfg->app_version ?? 'v21.0');

        return "{$base}/{$version}";
    }

    /** Exchange the authorization code for a short-lived USER token. */
    protected function exchangeCode(MediaPlatform $platform, string $code): array
    {
        $cfg = $platform->configuration;

        $resp = Http::asForm()->timeout(30)->post("{$this->graphBase($platform)}/oauth/access_token", [
            'client_id' => (string) ($cfg->client_id ?? ''),
            'client_secret' => (string) ($cfg->client_secret ?? ''),
            'redirect_uri' => $this->callbackUrl(),
            'code' => $code,
        ]);

        $payload = $resp->json() ?? [];
        $this->throwIfApiError($payload, $resp->status(), 'token exchange');

        return $payload;
    }

    /** Extend the short-lived USER token to a long-lived one (60 days). */
    protected function exchangeLongLived(MediaPlatform $platform, string $shortToken): array
    {
        if ($shortToken === '') {
            return [];
        }

        $cfg = $platform->configuration;

        $resp = Http::timeout(30)->get("{$this->graphBase($platform)}/oauth/access_token", [
            'grant_type' => 'fb_exchange_token',
            'client_id' => (string) ($cfg->client_id ?? ''),
            'client_secret' => (string) ($cfg->client_secret ?? ''),
            'fb_exchange_token' => $shortToken,
        ]);

        $payload = $resp->json() ?? [];
        $this->throwIfApiError($payload, $resp->status(), 'token extension');

        return $payload;
    }

    /**
     * Resolve the viewing user's identity (kept in account_information for
     * disconnect revocation; never used for tenant/user binding — that comes
     * from the authenticated session).
     *
     * @return array{id: string, name: ?string}
     */
    protected function resolveViewer(MediaPlatform $platform, string $token): array
    {
        $resp = Http::withToken($token)->timeout(30)
            ->get("{$this->graphBase($platform)}/me", ['fields' => 'id,name']);

        $payload = $resp->json() ?? [];
        $this->throwIfApiError($payload, $resp->status(), 'viewer resolution');

        $viewerId = (string) ($payload['id'] ?? '');

        if ($viewerId === '') {
            throw new ProviderException('Facebook viewer identity could not be resolved.', ProviderException::AUTH);
        }

        return ['id' => $viewerId, 'name' => $payload['name'] ?? null];
    }

    /**
     * Resolve the Pages this user token legitimately grants access to.
     * This is the ONLY account surface we sync — Pages, never arbitrary
     * profiles.
     *
     * @return array<int, array{id: string, name: ?string, access_token: string, category: ?string}>
     */
    protected function resolvePages(MediaPlatform $platform, string $token): array
    {
        $resp = Http::withToken($token)->timeout(30)
            ->get("{$this->graphBase($platform)}/me/accounts", [
                'fields' => self::PAGE_FIELDS,
                'limit' => 100,
            ]);

        $payload = $resp->json() ?? [];
        $this->throwIfApiError($payload, $resp->status(), 'page resolution');

        $pages = array_values((array) ($payload['data'] ?? []));

        if ($pages === []) {
            throw new ProviderException(
                'Facebook returned no Pages. Connect a Facebook Page you manage.',
                ProviderException::AUTH
            );
        }

        return $pages;
    }

    /**
     * Persist ONE tenant-scoped SocialAccount per Page (keying like Instagram:
     * platform + platform account id + user = same row, so reconnects are
     * idempotent). Tenant/user come from the AUTHENTICATED session — never
     * from Graph API responses.
     */
    protected function persistAccount(
        MediaPlatform $platform,
        User $user,
        array $page,
        array $viewer,
        string $userToken,
        int $expiresIn
    ): SocialAccount {
        $pageId = (string) ($page['id'] ?? '');
        $pageToken = (string) ($page['access_token'] ?? '');

        if ($pageId === '' || $pageToken === '') {
            throw new ProviderException('Facebook Page authorization returned no Page token - reconnect required.', ProviderException::AUTH);
        }

        $account = SocialAccount::firstOrNew([
            'platform_id' => $platform->id,
            'account_id' => $pageId,
            'user_id' => $user->id,
        ]);

        $info = (array) ($account->account_information ?? []);
        unset($info['token'], $info['refresh_token'], $info['access_token']);
        unset($info['needs_reconnect'], $info['needs_reconnect_at'], $info['needs_reconnect_reason']);
        $info = array_merge($info, [
            'name' => $page['name'] ?? null,
            'page_id' => $pageId,
            'page_name' => $page['name'] ?? null,
            'category' => $page['category'] ?? null,
            'user_fbid' => $viewer['id'] ?? null,
            'user_name' => $viewer['name'] ?? null,
            'connected_via' => 'facebook_provider',
            'token_refreshed_at' => now()->toIso8601String(),
        ]);

        $account->forceFill([
            'platform_id' => $platform->id,
            'user_id' => $user->id,
            'tenant_id' => $user->tenant_id,
            'subscription_id' => $user->runningSubscription?->id,
            'name' => $page['name'] ?? $account->name,
            'account_id' => $pageId,
            'account_information' => $info,
            'status' => StatusEnum::true->status(),
            'is_connected' => StatusEnum::true->status(),
            'is_official' => StatusEnum::true->status(),
            'account_type' => (string) AccountType::PAGE->value,
            'token' => $pageToken,
            // Page tokens derived from a long-lived user token do NOT expire —
            // NULL keeps TokenVault from exchanging (and breaking) them.
            'access_token_expire_at' => null,
            // Long-lived USER token: identity re-resolution + disconnect revocation.
            'refresh_token' => $userToken,
            'refresh_token_expire_at' => $expiresIn > 0
                ? now()->addSeconds($expiresIn)
                : now()->addDays(60),
        ])->save();

        Log::channel('ai')->info('Facebook account connected', [
            'account_id' => $account->id,
            'tenant_id' => $account->tenant_id,
            'page_id' => $pageId,
        ]);

        return $account->fresh(['platform']);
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

    /**
     * Graph error taxonomy — same categories as every other provider:
     * 429/quota → rate_limit (back off), token/permission loss → auth
     * (reconnect UX), everything else → transient (retry later).
     *
     * @throws ProviderException
     */
    protected function throwIfApiError(array $payload, int $httpStatus, string $op): void
    {
        $error = $payload['error'] ?? null;

        if (! $error && $httpStatus < 400) {
            return;
        }

        $code = (int) (is_array($error) ? ($error['code'] ?? $httpStatus) : $httpStatus);
        $subcode = (int) (is_array($error) ? ($error['error_subcode'] ?? 0) : 0);
        $message = (string) (is_array($error) ? ($error['message'] ?? "HTTP {$httpStatus}") : "HTTP {$httpStatus}");
        $lower = strtolower($message);

        // HTTP 429 + Graph throttle codes: 4 (limit reached), 17 (too many
        // calls), 32/613 (page-level), 80004 (app-level rate limit).
        if ($httpStatus === 429
            || in_array($code, [4, 17, 32, 613, 80004], true)
            || str_contains($lower, 'rate limit')
            || str_contains($lower, 'too many calls')) {
            throw new ProviderException("Facebook rate limited during {$op}.", ProviderException::RATE_LIMIT);
        }

        // Invalid/expired/revoked tokens (190 + session subcodes 458-492),
        // deauthorization, lost permissions → merchant must reconnect.
        if (in_array($code, [190, 102, 10, 200, 298], true)
            || in_array($subcode, [458, 459, 460, 461, 463, 464, 467, 492], true)
            || str_contains($lower, 'invalid oauth')
            || str_contains($lower, 'error validating access token')
            || str_contains($lower, 'expired')
            || str_contains($lower, 'revoked')
            || str_contains($lower, 'deauthoriz')
            || str_contains($lower, 'permission')) {
            throw new ProviderException("Facebook auth failed during {$op}.", ProviderException::AUTH);
        }

        throw new ProviderException("Facebook API error during {$op} (code {$code}).", ProviderException::TRANSIENT);
    }
}





