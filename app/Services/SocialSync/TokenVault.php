<?php

namespace App\Services\SocialSync;

use App\Enums\StatusEnum;
use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Services\SocialSync\Exceptions\TokenRefreshException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

// PART1
/**
 * TokenVault — Phase 2 single owner of social OAuth token health.
 *
 * - validToken(): usable access token, refreshing when expired/near-expiry.
 * - refresh(): force refresh for one account (single-flight via cache lock).
 * - refreshDueAccounts(): batch helper for the scheduled command.
 *
 * Outbound publishing (PublisherService / Account::send) is untouched.
 * Token values are NEVER logged.
 */
class TokenVault
{
    public const REFRESH_WINDOW_HOURS = 24;

    public const LOCK_TTL = 60;

    /** @throws TokenRefreshException */
    public function validToken(SocialAccount $account): string
    {
        $account->loadMissing('platform');

        if (! $account->token) {
            throw new TokenRefreshException(
                "Social account {$account->id} has no access token — reconnect required.",
                needsReconnect: true
            );
        }

        if ($this->shouldRefresh($account)) {
            $this->refresh($account);
            $account->refresh();
            $account->loadMissing('platform');
        }

        $token = (string) $account->token;

        if ($token === '') {
            throw new TokenRefreshException(
                "Social account {$account->id} token is empty after refresh — reconnect required.",
                needsReconnect: true
            );
        }

        return $token;
    }

    /** @throws TokenRefreshException */
    public function refresh(SocialAccount $account): SocialAccount
    {
        $account->loadMissing('platform');

        $lockKey = "social-token-refresh:{$account->id}";
        $lock = Cache::lock($lockKey, self::LOCK_TTL);

        if (! $lock->get()) {
            $lock->block(30);

            /** @var SocialAccount $fresh */
            $fresh = SocialAccount::with('platform')->findOrFail($account->id);

            if ($this->markedNeedsReconnect($fresh)) {
                throw new TokenRefreshException(
                    "Social account {$account->id} needs reconnect.",
                    needsReconnect: true
                );
            }

            if ($this->shouldRefresh($fresh)) {
                throw new TokenRefreshException(
                    "Concurrent refresh for account {$account->id} did not produce a fresh token.",
                    needsReconnect: false
                );
            }

            return $fresh;
        }

        try {
            /** @var SocialAccount $fresh */
            $fresh = SocialAccount::with('platform')->findOrFail($account->id);

            if (! $this->shouldRefresh($fresh)) {
                return $fresh;
            }

            return $this->performRefresh($fresh);
        } finally {
            optional($lock)->release();
        }
    }
// PART2
    public function refreshDueAccounts(?string $platformSlug = null, int $limit = 200): array
    {
        $stats = ['checked' => 0, 'refreshed' => 0, 'skipped' => 0, 'needs_reconnect' => 0, 'failed' => 0];

        $query = SocialAccount::with('platform')
            ->where('is_connected', StatusEnum::true->status())
            ->whereNotNull('access_token_expire_at')
            ->where('access_token_expire_at', '<=', now()->addHours(self::REFRESH_WINDOW_HOURS))
            ->orderBy('access_token_expire_at');

        if ($platformSlug) {
            $slug = strtolower($platformSlug);
            $query->whereHas('platform', fn ($q) => $q->where('slug', $slug));
        }

        foreach ($query->limit($limit)->get() as $account) {
            $stats['checked']++;

            try {
                if ($this->markedNeedsReconnect($account)) {
                    $stats['skipped']++;
                    continue;
                }

                $this->refresh($account);
                $stats['refreshed']++;
            } catch (TokenRefreshException $e) {
                if ($e->needsReconnect()) {
                    $this->markNeedsReconnect($account, $e->getMessage());
                    $stats['needs_reconnect']++;
                } else {
                    $stats['failed']++;
                    Log::channel('ai')->warning('Scheduled token refresh transient failure', [
                        'account_id' => $account->id,
                        'tenant_id' => $account->tenant_id,
                    ]);
                }
            } catch (\Throwable $e) {
                $stats['failed']++;
                Log::channel('ai')->warning('Scheduled token refresh unexpected failure', [
                    'account_id' => $account->id,
                    'tenant_id' => $account->tenant_id,
                ]);
            }
        }

        return $stats;
    }

    /**
     * Uses copies of the expiry timestamp — never mutates the model's
     * Carbon instance (old SocialAccount::needsRefresh() called subHours()
     * on the live cast attribute).
     */
    public function shouldRefresh(SocialAccount $account): bool
    {
        $expiresAt = $account->access_token_expire_at;

        if (! $expiresAt) {
            return false;
        }

        $copy = $expiresAt->copy();

        return $copy->isPast()
            || $copy->copy()->subHours(self::REFRESH_WINDOW_HOURS)->isPast();
    }
// PART3
    protected function performRefresh(SocialAccount $account): SocialAccount
    {
        // The legacy `platform` VARCHAR column shadows the BelongsTo relation
        // on property access ($account->platform returns the column or null),
        // which made this guard reject EVERY row. Resolve the MediaPlatform
        // via the relation — same rule as SocialMediaProvider::resolvePlatform.
        $account->loadMissing('platform');
        $platform = $account->getRelationValue('platform');
        $slug = strtolower($platform?->slug ?? '');

        if (! $platform || $slug === '') {
            throw new TokenRefreshException(
                "Social account {$account->id} has no platform — cannot refresh.",
                needsReconnect: true
            );
        }

        if (in_array($slug, ['facebook', 'instagram'], true) && ! $account->refresh_token && ! $account->token) {
            throw new TokenRefreshException(
                "Meta account {$account->id} has no token to exchange — reconnect required.",
                needsReconnect: true
            );
        }

        if ($slug === 'tiktok' && ! $account->refresh_token) {
            throw new TokenRefreshException(
                "TikTok account {$account->id} has no refresh token — reconnect required.",
                needsReconnect: true
            );
        }

        $accountClass = $this->accountServiceClass($slug);

        if (! $accountClass || ! method_exists($accountClass, 'refreshAccessToken')) {
            Log::channel('ai')->info('Token refresh not supported for platform', [
                'account_id' => $account->id,
                'platform' => $slug,
            ]);

            return $account;
        }

        try {
            $response = $accountClass::refreshAccessToken(
                $platform,
                (string) ($slug === 'tiktok' ? $account->refresh_token : $account->token)
            );
        } catch (\Throwable $e) {
            throw new TokenRefreshException(
                "Refresh request failed for account {$account->id}.",
                needsReconnect: false,
                previous: $e
            );
        }

        $payload = $response instanceof \Illuminate\Http\Client\Response
            ? ($response->json() ?? [])
            : (array) $response;

        if ($response instanceof \Illuminate\Http\Client\Response && $response->failed()) {
            $this->handleFailedResponse($account, $slug, is_array($payload) ? $payload : []);
        }

        $this->applyRefreshedToken($account, $slug, is_array($payload) ? $payload : []);

        Log::channel('ai')->info('Social token refreshed', [
            'account_id' => $account->id,
            'tenant_id' => $account->tenant_id,
            'platform' => $slug,
        ]);

        return $account->fresh('platform');
    }

    protected function handleFailedResponse(SocialAccount $account, string $slug, array $payload): void
    {
        if ($this->isNeedsReconnectError($slug, $payload)) {
            throw new TokenRefreshException(
                "Platform rejected refresh for account {$account->id} — reconnect required.",
                needsReconnect: true
            );
        }

        throw new TokenRefreshException(
            "Refresh failed (transient) for account {$account->id}.",
            needsReconnect: false
        );
    }
// PART4
    protected function isNeedsReconnectError(string $slug, array $payload): bool
    {
        $metaError = data_get($payload, 'error', []);
        if (is_array($metaError)) {
            $code = (int) data_get($metaError, 'code', 0);
            $subcode = (int) data_get($metaError, 'error_subcode', 0);

            if (in_array($code, [190, 102, 10, 200, 298], true)) {
                return true;
            }

            if (in_array($subcode, [458, 459, 460, 461, 463, 464, 467, 492], true)) {
                return true;
            }

            $message = strtolower((string) data_get($metaError, 'message', ''));
            foreach (['invalid token', 'expired', 'revoked', 'permission', 'deauthorized', 'not authorized'] as $needle) {
                if (str_contains($message, $needle)) {
                    return true;
                }
            }
        }

        $tiktokCode = strtolower((string) (data_get($payload, 'error.code') ?? data_get($payload, 'error_code', '')));
        $tiktokMessage = strtolower((string) (data_get($payload, 'error.message') ?? data_get($payload, 'message', '') ?? data_get($payload, 'description', '')));

        foreach (['invalid_grant', 'invalid_refresh', 'refresh_token_expired', 'refresh_token_invalid'] as $needle) {
            if ($tiktokCode !== '' && str_contains($tiktokCode, $needle)) {
                return true;
            }
            if ($tiktokMessage !== '' && str_contains($tiktokMessage, $needle)) {
                return true;
            }
        }

        return false;
    }

    protected function applyRefreshedToken(SocialAccount $account, string $slug, array $payload): void
    {
        $updates = match ($slug) {
            'facebook', 'instagram' => [
                'token' => Arr::get($payload, 'access_token', (string) $account->token),
                'access_token_expire_at' => $this->expiryFromExpiresIn(
                    Arr::get($payload, 'expires_in'), 60 * 24 * 60 * 60, $account->access_token_expire_at
                ),
                'refresh_token' => Arr::get($payload, 'access_token', (string) $account->refresh_token),
                'refresh_token_expire_at' => $this->expiryFromExpiresIn(
                    Arr::get($payload, 'expires_in'), 60 * 24 * 60 * 60, $account->refresh_token_expire_at
                ),
                'is_connected' => StatusEnum::true->status(),
            ],
            'tiktok' => [
                'token' => Arr::get($payload, 'access_token', (string) $account->token),
                'access_token_expire_at' => $this->expiryFromExpiresIn(
                    Arr::get($payload, 'expires_in'), 24 * 60 * 60, $account->access_token_expire_at
                ),
                'refresh_token' => Arr::get($payload, 'refresh_token', (string) $account->refresh_token),
                'refresh_token_expire_at' => $this->expiryFromExpiresIn(
                    Arr::get($payload, 'refresh_expires_in'), 365 * 24 * 60 * 60, $account->refresh_token_expire_at
                ),
                'is_connected' => StatusEnum::true->status(),
            ],
            default => [
                'token' => Arr::get($payload, 'access_token', (string) $account->token),
                'is_connected' => StatusEnum::true->status(),
            ],
        };

        $info = (array) ($account->account_information ?? []);
        unset($info['token'], $info['refresh_token'], $info['access_token'], $info['needs_reconnect'], $info['needs_reconnect_at'], $info['needs_reconnect_reason']);
        $info['token_refreshed_at'] = now()->toIso8601String();

        $account->forceFill(array_merge($updates, ['account_information' => $info]))->save();
    }

    protected function expiryFromExpiresIn(mixed $expiresIn, int $fallbackSeconds, mixed $current): ?\Carbon\Carbon
    {
        if (is_numeric($expiresIn) && (int) $expiresIn > 0) {
            return now()->addSeconds((int) $expiresIn);
        }

        if ($current instanceof \Carbon\Carbon) {
            return $current;
        }

        if ($current) {
            return \Carbon\Carbon::parse($current);
        }

        if ($fallbackSeconds > 0) {
            return now()->addSeconds($fallbackSeconds);
        }

        return null;
    }

    protected function accountServiceClass(string $slug): ?string
    {
        $class = 'App\\Http\\Services\\Account\\' . $slug . '\\Account';

        return class_exists($class) ? $class : null;
    }

    public function markedNeedsReconnect(SocialAccount $account): bool
    {
        $info = (array) ($account->account_information ?? []);

        return (bool) ($info['needs_reconnect'] ?? false);
    }

    public function markNeedsReconnect(SocialAccount $account, string $reason): void
    {
        $info = (array) ($account->account_information ?? []);
        $info['needs_reconnect'] = true;
        $info['needs_reconnect_at'] = now()->toIso8601String();
        $info['needs_reconnect_reason'] = mb_substr($reason, 0, 160);

        $account->forceFill([
            'is_connected' => StatusEnum::false->status(),
            'account_information' => $info,
        ])->save();

        Log::channel('ai')->warning('Social account flagged for reconnect', [
            'account_id' => $account->id,
            'tenant_id' => $account->tenant_id,
        ]);
    }

    public function platformFor(string $slug): ?MediaPlatform
    {
        return MediaPlatform::where('slug', strtolower($slug))->first();
    }
}




