<?php

namespace App\Services\SocialSync\Contracts;

use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Models\Tenant;
use App\Models\User;

/**
 * SocialMediaProviderInterface
 *
 * Platform adapter contract for INBOUND social-media synchronization.
 * Instagram is the first provider; TikTok/Facebook follow the same shape.
 *
 * Design rules:
 * - Every method is tenant-scoped. Tenant/user are resolved server-side
 *   from the authenticated session — never from request input.
 * - Tokens are NEVER returned to callers that render views/API output.
 *   validToken() stays inside the provider via TokenVault.
 * - Only official platform APIs. No scraping, no private-login endpoints.
 * - Outbound publishing (PublisherService / Account::send) is untouched.
 */
interface SocialMediaProviderInterface
{
    /**
     * Platform slug, e.g. 'instagram'. Must match media_platforms.slug.
     */
    public function slug(): string;

    /**
     * Build the OAuth authorize URL and persist any one-time state
     * (PKCE verifier, state nonce) server-side. Returns the URL the
     * merchant's browser must be redirected to.
     */
    public function connect(MediaPlatform $platform, User $user): string;

    /**
     * Handle the OAuth callback: exchange code for tokens, resolve the
     * platform account identity, persist/refresh the SocialAccount row
     * (encrypted credentials, tenant-scoped). Returns the account.
     *
     * @param array{code?: string, state?: string, error?: string, ...} $query
     */
    public function callback(MediaPlatform $platform, User $user, array $query): SocialAccount;

    /**
     * Force a token refresh for one tenant-scoped account.
     */
    public function refreshToken(SocialAccount $account): SocialAccount;

    /**
     * Resolve the connected platform account profile
     * (id, username, followers/media counts where available).
     *
     * @return array{id: string, username?: string, name?: string, ...}
     */
    public function getAccount(SocialAccount $account): array;

    /**
     * Fetch one page of the authenticated user's authorized media.
     *
     * @return array{items: array<int, array>, next_cursor: ?string, has_more: bool}
     *   Each item is RAW platform JSON; normalization is normalizeMedia()'s job.
     */
    public function listMedia(SocialAccount $account, ?string $cursor = null, int $limit = 25): array;

    /**
     * Fetch a single media object by platform id (detail/children lookup).
     */
    public function getMedia(SocialAccount $account, string $platformMediaId): array;

    /**
     * Normalize one RAW platform item into the SocialContent shape.
     *
     * @return array{platform_post_id: string, post_type: string, caption: ?string,
     *   description: ?string, media_url: ?string, thumbnail_url: ?string,
     *   permalink: ?string, published_at: ?string, metadata: array}
     */
    public function normalizeMedia(array $raw): array;

    /**
     * Disconnect: mark is_connected=0 server-side. Best-effort platform
     * deauthorization; local state change is authoritative.
     */
    public function disconnect(SocialAccount $account): void;

    /**
     * Whether this provider supports webhook-driven realtime sync.
     */
    public function supportsWebhooks(): bool;
}
