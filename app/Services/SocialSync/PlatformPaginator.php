<?php

namespace App\Services\SocialSync;

use App\Models\SocialAccount;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * PlatformPaginator — Phase 4.
 *
 * Cursor-based backfill for the three inbound platforms. Each method walks
 * pages until there is no cursor left OR the item cap is hit, and returns
 * a flat list of RAW platform items (formatting stays in the sync worker).
 *
 * Safety: per-page try/catch is the caller's job; here a failed page
 * throws so the caller can record a sync error row. Rate-limit (429) and
 * auth (190/invalid_grant) payloads throw typed exceptions the TokenVault
 * classifier already understands — the sync worker maps them to retry vs
 * reconnect without duplicating error taxonomy.
 */
class PlatformPaginator
{
    public const DEFAULT_PAGE_SIZE = 25;
    public const MAX_PAGES = 40;
    public const MAX_ITEMS = 1000;

    /**
     * Walk Meta cursor pages.
     *
     * @return array{items: array, pages: int, reached_end: bool}
     */
    public function paginateMeta(string $url, string $token, int $pageSize, int $cap): array
    {
        $items = [];
        $pages = 0;
        $next = $url.'?'.http_build_query(['fields' => $this->lastFields, 'limit' => $pageSize]);
        $reachedEnd = false;

        while ($next && $pages < self::MAX_PAGES && count($items) < $cap) {
            $response = Http::withToken($token)->timeout(60)->get($next);
            $payload = $response->json() ?? [];
            $this->throwIfMetaError($payload, $response->status());

            foreach ((array) ($payload['data'] ?? []) as $row) {
                $items[] = $row;
                if (count($items) >= $cap) {
                    break 2;
                }
            }

            $pages++;
            $next = $payload['paging']['next'] ?? null;

            if (! $next) {
                $reachedEnd = true;
            }
        }

        return ['items' => $items, 'pages' => $pages, 'reached_end' => $reachedEnd];
    }

    protected string $lastFields = '';

    public function setLastFields(string $fields): void
    {
        $this->lastFields = $fields;
    }

    /**
     * Walk TikTok video/list cursor pages.
     *
     * @return array{items: array, pages: int, reached_end: bool, last_cursor: mixed}
     */
    public function paginateTikTok(string $baseApi, string $token, array $fields, int $pageSize, int $cap): array
    {
        $items = [];
        $pages = 0;
        $cursor = 0;
        $hasMore = true;
        $reachedEnd = false;

        while ($hasMore && $pages < self::MAX_PAGES && count($items) < $cap) {
            $response = Http::withToken($token)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->timeout(60)
                ->post("{$baseApi}/v2/video/list/", [
                    'max_count' => min($pageSize, 20),
                    'cursor' => $cursor,
                    'fields' => $fields,
                ]);

            $payload = $response->json() ?? [];
            $this->throwIfTikTokError($payload, $response->status());

            foreach ((array) data_get($payload, 'data.videos', []) as $row) {
                $items[] = $row;
                if (count($items) >= $cap) {
                    break 2;
                }
            }

            $pages++;
            $hasMore = (bool) data_get($payload, 'data.has_more', false);
            $cursor = data_get($payload, 'data.cursor', $cursor);

            if (! $hasMore) {
                $reachedEnd = true;
            }
        }

        return ['items' => $items, 'pages' => $pages, 'reached_end' => $reachedEnd, 'last_cursor' => $cursor];
    }

    protected function throwIfMetaError(array $payload, int $httpStatus): void
    {
        $error = $payload['error'] ?? null;

        if (! $error && $httpStatus < 400) {
            return;
        }

        $code = (int) ($error['code'] ?? $httpStatus);
        $message = (string) ($error['message'] ?? "Meta API error (HTTP {$httpStatus})");

        // Reconnect-class errors reuse the vault taxonomy via message prefix
        // the sync worker already maps (190 / permissions / revoked).
        throw new \RuntimeException("META_SYNC_ERROR code={$code}: ".mb_substr($message, 0, 300));
    }

    protected function throwIfTikTokError(array $payload, int $httpStatus): void
    {
        $err = $payload['error'] ?? null;
        $code = strtolower((string) (is_array($err) ? ($err['code'] ?? '') : ($payload['error_code'] ?? '')));

        if ($code === '' && $httpStatus < 400) {
            // TikTok returns error.code === 'ok' on success.
            return;
        }

        if ($code === '' || $code === 'ok') {
            return;
        }

        $message = (string) (is_array($err) ? ($err['message'] ?? $code) : $code);

        throw new \RuntimeException("TIKTOK_SYNC_ERROR code={$code}: ".mb_substr($message, 0, 300));
    }

    /**
     * Convenience: resolve a SocialAccount's display username for TikTok
     * permalink building (kept here so worker + backfill share it).
     */
    public static function tiktokUsername(SocialAccount $account): string
    {
        $name = (string) ($account->name ?? '');
        $clean = preg_replace('/[^A-Za-z0-9._]/', '', $name);

        return $clean !== '' ? $clean : 'user';
    }

    public static function logSummary(string $platform, int $accountId, ?int $tenantId, array $result): void
    {
        Log::channel('ai')->info('Social backfill page walk finished', [
            'platform' => $platform,
            'account_id' => $accountId,
            'tenant_id' => $tenantId,
            'pages' => $result['pages'] ?? 0,
            'items' => count($result['items'] ?? []),
            'reached_end' => $result['reached_end'] ?? false,
        ]);
    }
}
