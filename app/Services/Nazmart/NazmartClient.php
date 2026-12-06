<?php

namespace App\Services\Nazmart;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * HMAC-signed server-to-server client for the Nazmart integration API.
 *
 * Signature = HMAC-SHA256 over:
 *   METHOD \n PATH(with query) \n TIMESTAMP \n NONCE \n SHA256(BODY)
 *
 * - Structured errors (NazmartClientException) — never leaks raw responses
 *   with potential internal details to end users.
 * - Bounded retries: network errors and 502/503/504 only; mutations are
 *   retried only when the caller supplied an idempotency key.
 * - Connection/request timeouts are explicit; long provisioning calls use
 *   a dedicated timeout.
 */
class NazmartClient
{
    public function __construct()
    {
        if (! $this->enabled()) {
            throw new NazmartClientException('Nazmart integration is not configured.', null, 'integration_disabled');
        }
    }

    public static function enabled(): bool
    {
        return (bool) config('nazmart.enabled')
            && (string) config('nazmart.signing_secret') !== ''
            && (string) config('nazmart.base_url') !== '';
    }

    public function health(): array
    {
        return $this->request('GET', '/api/integration/v1/health');
    }

    public function provisionAccount(int $gbUserId, string $email, string $name, string $idempotencyKey): array
    {
        return $this->request('POST', '/api/integration/v1/accounts/provision', [
            'source_application' => 'growthboost',
            'external_user_id' => $gbUserId,
            'email' => $email,
            'name' => $name,
        ], ['idempotency_key' => $idempotencyKey, 'timeout' => 'request']);
    }

    /**
     * Request store provisioning from Nazmart using the generalized
     * integration payload (source_application, external_user_id, …).
     */
    public function createStore(
        int $gbUserId,
        ?int $gbTenantId,
        string $email,
        string $name,
        ?string $phone,
        string $businessName,
        string $subdomain,
        ?string $businessCategory,
        ?string $theme,
        string $idempotencyKey,
        ?string $callbackUrl = null
    ): array {
        return $this->request('POST', '/api/integration/v1/stores', [
            'source_application' => 'growthboost',
            'external_user_id' => $gbUserId,
            'external_tenant_id' => $gbTenantId,
            'owner_name' => $name,
            'owner_email' => $email,
            'owner_phone' => $phone,
            'business_name' => $businessName,
            'preferred_store_slug' => $subdomain,
            'business_category' => $businessCategory,
            'callback_url' => $callbackUrl,
            'idempotency_key' => $idempotencyKey,
        ], ['idempotency_key' => $idempotencyKey, 'timeout' => 'provisioning']);
    }

    public function getStore(int $gbUserId, string $store): array
    {
        return $this->request('GET', '/api/integration/v1/stores/' . rawurlencode($store), [
            'source_application' => 'growthboost',
            'external_user_id' => $gbUserId,
        ]);
    }

    public function listStores(int $gbUserId): array
    {
        return $this->request('GET', '/api/integration/v1/stores', [
            'source_application' => 'growthboost',
            'external_user_id' => $gbUserId,
        ]);
    }

    public function listThemes(): array
    {
        return $this->request('GET', '/api/integration/v1/stores/themes');
    }

    public function createProduct(int $gbUserId, string $store, array $product, string $idempotencyKey): array
    {
        return $this->request(
            'POST',
            '/api/integration/v1/stores/' . rawurlencode($store) . '/products',
            array_merge(['source_application' => 'growthboost', 'external_user_id' => $gbUserId], $product),
            ['idempotency_key' => $idempotencyKey, 'timeout' => 'request']
        );
    }

    public function listProducts(int $gbUserId, string $store, array $query = []): array
    {
        return $this->request(
            'GET',
            '/api/integration/v1/stores/' . rawurlencode($store) . '/products',
            array_merge(['source_application' => 'growthboost', 'external_user_id' => $gbUserId], $query)
        );
    }

    public function listOrders(int $gbUserId, string $store, array $query = []): array
    {
        return $this->request(
            'GET',
            '/api/integration/v1/stores/' . rawurlencode($store) . '/orders',
            array_merge(['source_application' => 'growthboost', 'external_user_id' => $gbUserId], $query)
        );
    }

    public function analytics(int $gbUserId, string $store, array $query = []): array
    {
        return $this->request(
            'GET',
            '/api/integration/v1/stores/' . rawurlencode($store) . '/analytics',
            array_merge(['source_application' => 'growthboost', 'external_user_id' => $gbUserId], $query)
        );
    }

    public function issueSsoTicket(int $gbUserId, ?string $store = null): array
    {
        return $this->request('POST', '/api/integration/v1/sso/ticket', [
            'source_application' => 'growthboost',
            'external_user_id' => $gbUserId,
            'store' => $store,
        ], ['idempotency_key' => 'sso:' . $gbUserId . ':' . (string) Str::uuid(), 'timeout' => 'request']);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $options timeout: 'request'|'provisioning'|int seconds; idempotency_key?: string
     * @return array<string, mixed> decoded "data" payload
     *
     * @throws NazmartClientException
     */
    protected function request(string $method, string $path, array $query = [], array $options = []): array
    {
        $isMutation = ! in_array(strtoupper($method), ['GET', 'HEAD'], true);
        $idempotencyKey = $options['idempotency_key'] ?? null;
        if ($idempotencyKey === '') {
            $idempotencyKey = null;
        }

        if ($isMutation && $idempotencyKey === null) {
            throw new NazmartClientException('Mutating Nazmart requests require an idempotency key.', null, 'missing_idempotency_key');
        }

        $timeout = $this->resolveTimeout($options['timeout'] ?? 'request');
        $maxRetries = (int) config('nazmart.retries.max', 2);
        $backoffMs = (int) config('nazmart.retries.backoff_ms', 400);

        $url = rtrim((string) config('nazmart.base_url'), '/') . $path;
        if ($query !== [] && strtoupper($method) === 'GET') {
            $url .= (str_contains($path, '?') ? '&' : '?') . http_build_query($query);
        }

        $body = $isMutation ? $this->encodeMutationBody($query) : '';
        $correlationId = (string) Str::uuid();

        $attempt = 0;
        $lastException = null;

        while ($attempt <= $maxRetries) {
            $attempt++;

            try {
                $timestamp = (string) time();
                $nonce = (string) Str::uuid();

                $signature = $this->sign(
                    strtoupper($method),
                    parse_url($url, PHP_URL_PATH) . (parse_url($url, PHP_URL_QUERY) ? '?' . parse_url($url, PHP_URL_QUERY) : ''),
                    $timestamp,
                    $nonce,
                    $body
                );

                $pending = Http::withOptions([
                    'connect_timeout' => (int) config('nazmart.timeouts.connect', 5),
                    'timeout' => $timeout,
                ])->withHeaders([
                    'Accept' => 'application/json',
                    'X-Gb-Client-Id' => (string) config('nazmart.client_id'),
                    'X-Gb-Timestamp' => $timestamp,
                    'X-Gb-Nonce' => $nonce,
                    'X-Gb-Signature' => $signature,
                    'X-Gb-Correlation-Id' => $correlationId,
                    'X-Gb-Idempotency-Key' => (string) $idempotencyKey,
                ]);

                $response = strtoupper($method) === 'GET'
                    ? $pending->get($url)
                    : $pending->withBody($body, 'application/json')->send(strtoupper($method), $url);

                if ($response->successful()) {
                    $json = $response->json();

                    return is_array($json) && isset($json['data']) ? $json['data'] : (is_array($json) ? $json : []);
                }

                $json = $response->json();
                $errorCode = $json['error']['code'] ?? 'http_' . $response->status();
                $correlationId = $json['correlation_id'] ?? $correlationId;

                $exception = new NazmartClientException(
                    'Nazmart API error: ' . $errorCode,
                    $response->status(),
                    (string) $errorCode,
                    is_array($json) ? $json : null,
                    $correlationId,
                );

                if ($exception->isRetryable() && $attempt <= $maxRetries && ($isMutation ? $idempotencyKey !== null : true)) {
                    $lastException = $exception;
                    usleep($backoffMs * 1000 * $attempt);
                    continue;
                }

                throw $exception;
            } catch (NazmartClientException $e) {
                throw $e;
            } catch (\Throwable $e) {
                $exception = new NazmartClientException(
                    'Nazmart API unreachable: ' . $e->getMessage(),
                    null,
                    'network_error',
                    null,
                    $correlationId,
                    $e,
                );

                if ($attempt <= $maxRetries && ($isMutation ? $idempotencyKey !== null : true)) {
                    $lastException = $exception;
                    usleep($backoffMs * 1000 * $attempt);
                    continue;
                }

                throw $exception;
            }
        }

        throw $lastException ?? new NazmartClientException('Nazmart API request failed.', null, 'unknown_error', null, $correlationId);
    }

    protected function sign(string $method, string $pathWithQuery, string $timestamp, string $nonce, string $body): string
    {
        $payload = strtoupper($method) . "\n" . $pathWithQuery . "\n" . $timestamp . "\n" . $nonce . "\n" . hash('sha256', $body);

        return hash_hmac('sha256', $payload, (string) config('nazmart.signing_secret'));
    }

    protected function encodeMutationBody(array $query): string
    {
        return json_encode($query, JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    protected function resolveTimeout($spec): int
    {
        if (is_int($spec)) {
            return $spec;
        }

        return (int) config('nazmart.timeouts.' . $spec, 30);
    }
}
