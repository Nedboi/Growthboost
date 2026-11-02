<?php

namespace App\Services\SocialSync;

use Illuminate\Support\Facades\Cache;

/**
 * TikTokOAuthStateStore
 *
 * Cache-backed one-time store for the TikTok OAuth handshake — same shape
 * as Instagram/FacebookOAuthStateStore, namespaced under `tiktok_oauth:`
 * so the platform handshakes never share state entries.
 *
 * Keyed by the `state` nonce so concurrent connects never clobber each
 * other, and so the callback works when it lands on a different node than
 * the authorize redirect. The PKCE verifier itself lives in
 * TikTokPkceStore (shared with the outbound connect flow).
 *
 * Stored value: ['user_id' => int, 'tenant_id' => int, 'platform_id' => int].
 * Tokens are NEVER stored here — only routing context.
 */
class TikTokOAuthStateStore
{
    public const TTL_SECONDS = 600;

    public static function put(string $state, int $userId, int $tenantId, int $platformId): void
    {
        Cache::put(self::key($state), [
            'user_id' => $userId,
            'tenant_id' => $tenantId,
            'platform_id' => $platformId,
        ], self::TTL_SECONDS);
    }

    /**
     * @return array{user_id: int, tenant_id: int, platform_id: int}|null
     */
    public static function pull(string $state): ?array
    {
        $value = Cache::pull(self::key($state));

        if (! is_array($value)) {
            return null;
        }

        $userId = (int) ($value['user_id'] ?? 0);
        $tenantId = (int) ($value['tenant_id'] ?? 0);
        $platformId = (int) ($value['platform_id'] ?? 0);

        if ($userId <= 0 || $platformId <= 0) {
            return null;
        }

        return ['user_id' => $userId, 'tenant_id' => $tenantId, 'platform_id' => $platformId];
    }

    protected static function key(string $state): string
    {
        return 'tiktok_oauth:' . preg_replace('/[^A-Za-z0-9_-]/', '', $state);
    }
}