<?php

namespace App\Services\SocialSync;

use Illuminate\Support\Facades\Cache;

/**
 * TikTokPkceStore
 *
 * Phase 2 — replaces session(['tiktok_code_verifier']) with a cache-backed
 * store so the OAuth callback works on multi-server / queue / stateless
 * deployments where the callback may land on a different node than the
 * authorize redirect.
 *
 * Keyed by the OAuth `state` value (random per authorize call), so concurrent
 * connects from the same user do not clobber each other — the old session
 * key did.
 */
class TikTokPkceStore
{
    public const TTL_SECONDS = 600;

    public static function put(string $state, string $codeVerifier): void
    {
        Cache::put(self::key($state), $codeVerifier, self::TTL_SECONDS);
    }

    public static function pull(string $state): ?string
    {
        $key = self::key($state);
        $value = Cache::get($key);
        Cache::forget($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function peek(string $state): ?string
    {
        $value = Cache::get(self::key($state));

        return is_string($value) && $value !== '' ? $value : null;
    }

    protected static function key(string $state): string
    {
        return 'tiktok_pkce:' . preg_replace('/[^A-Za-z0-9_-]/', '', $state);
    }
}
