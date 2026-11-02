<?php

namespace App\Services\WhatsJet;

use App\Models\Tenant;
use App\Models\GrowthBoostWhatsappIntegration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * IntegrationGateway
 *
 * GrowthBoost's only transport integration point for WhatsJet.
 * All communication with WhatsJet goes through this service — never
 * direct HTTP calls from controllers, AI workers, or frontend JavaScript.
 *
 * Authentication: API key + HMAC-SHA256 signature + timestamp + nonce,
 * matching the WhatsJet GrowthBoostIntegrationAuth middleware.
 *
 * Signature = HMAC-SHA256 over:
 *   METHOD \n PATH \n TIMESTAMP \n NONCE \n SHA256(BODY)
 *
 * using the per-integration webhook_secret stored in
 * growthboost_whatsapp_integrations.webhook_secret.
 *
 * All configuration comes from config/services.php ('whatjet' key) —
 * never env() called directly from this service.
 */
class IntegrationGateway
{
    protected string $baseUrl;
    protected string $apiVersion;
    protected int $timeout;
    protected int $maxRetries;
    protected int $backoffMs;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('whatjet.base_url'), '/');
        $this->apiVersion = (string) config('whatjet.api_version', 'v1');
        $this->timeout = (int) config('whatjet.timeout', 30);
        $this->maxRetries = (int) config('whatjet.retries.max', 2);
        $this->backoffMs = (int) config('whatjet.retries.backoff_ms', 400);
    }

    /* ========================================================================
     * ACCOUNT PROVISIONING & MANAGEMENT
     * ======================================================================== */

    /**
     * Provision a WhatsJet account for a GrowthBoost tenant.
     */
    public function provisionAccount(Tenant $tenant, array $onboardingDetails): array
    {
        $integration = $this->resolveIntegration($tenant);

        if (! $integration['success']) {
            return $integration;
        }

        $apiKey = $integration['api_key'];
        $webhookSecret = $integration['webhook_secret'];

        $payload = [
            'growthboost_tenant_id' => (string) $tenant->id,
            'growthboost_tenant_name' => $tenant->company_name,
            'growthboost_tenant_domain' => $tenant->domain,
            'waba_id' => $onboardingDetails['waba_id'] ?? null,
            'phone_number_id' => $onboardingDetails['phone_number_id'] ?? null,
            'display_phone_number' => $onboardingDetails['display_phone_number'] ?? null,
            'business_email' => $onboardingDetails['business_email'] ?? null,
            'meta_onboarding_status' => $onboardingDetails['meta_onboarding_status'] ?? 'authorized',
        ];

        $idempotencyKey = 'gb_provision_' . $tenant->id;

        return $this->signedRequest(
            'POST',
            '/api/integrations/growthboost/v1/accounts',
            $payload,
            ['idempotency_key' => $idempotencyKey, 'api_key' => $apiKey, 'webhook_secret' => $webhookSecret, 'timeout' => 'provisioning']
        );
    }

    /**
     * Get account details for a tenant.
     */
    public function getAccount(Tenant $tenant): array
    {
        $integration = $this->resolveIntegration($tenant);

        if (! $integration['success']) {
            return $integration;
        }

        return $this->signedRequest(
            'GET',
            '/api/integrations/growthboost/v1/accounts/' . urlencode((string) $tenant->id),
            [],
            ['api_key' => $integration['api_key'], 'webhook_secret' => $integration['webhook_secret']]
        );
    }

    /**
     * Update account status (suspend/activate/disconnect/failed).
     */
    public function updateAccountStatus(Tenant $tenant, string $status): array
    {
        $integration = $this->resolveIntegration($tenant);

        if (! $integration['success']) {
            return $integration;
        }

        return $this->signedRequest(
            'PATCH',
            '/api/integrations/growthboost/v1/accounts/' . urlencode((string) $tenant->id) . '/status',
            ['status' => $status],
            ['api_key' => $integration['api_key'], 'webhook_secret' => $integration['webhook_secret'], 'idempotency_key' => 'gb_status_' . $tenant->id . '_' . $status]
        );
    }

    /**
     * Disconnect a WhatsApp account.
     */
    public function disconnectAccount(Tenant $tenant): array
    {
        $integration = $this->resolveIntegration($tenant);

        if (! $integration['success']) {
            return $integration;
        }

        return $this->signedRequest(
            'POST',
            '/api/integrations/growthboost/v1/accounts/' . urlencode((string) $tenant->id) . '/disconnect',
            [],
            ['api_key' => $integration['api_key'], 'webhook_secret' => $integration['webhook_secret'], 'idempotency_key' => 'gb_disconnect_' . $tenant->id]
        );
    }

    /* ========================================================================
     * MESSAGING
     * ======================================================================== */

    /**
     * Send a message via WhatsJet.
     */
    public function sendMessage(Tenant $tenant, array $messageData): array
    {
        $integration = $this->resolveIntegration($tenant);

        if (! $integration['success']) {
            return $integration;
        }

        $payload = [
            'phone_number' => $messageData['phone_number'],
            'message_body' => $messageData['message_body'],
            'message_type' => $messageData['message_type'] ?? 'text',
        ];

        if (isset($messageData['media_url'])) {
            $payload['media_url'] = $messageData['media_url'];
        }
        if (isset($messageData['media_type'])) {
            $payload['media_type'] = $messageData['media_type'];
        }

        $idempotencyKey = 'gb_msg_' . $tenant->id . '_' . $messageData['phone_number'] . '_' . md5($messageData['message_body']);

        return $this->signedRequest(
            'POST',
            '/api/integrations/growthboost/v1/messages/send',
            $payload,
            ['api_key' => $integration['api_key'], 'webhook_secret' => $integration['webhook_secret'], 'idempotency_key' => $idempotencyKey, 'timeout' => 'request']
        );
    }

    /**
     * Get conversations for a tenant.
     */
    public function getConversations(Tenant $tenant, array $filters = []): array
    {
        $integration = $this->resolveIntegration($tenant);

        if (! $integration['success']) {
            return $integration;
        }

        $query = array_merge([
            'page' => $filters['page'] ?? 1,
            'per_page' => $filters['per_page'] ?? 20,
        ], $filters);

        return $this->signedRequest(
            'GET',
            '/api/integrations/growthboost/v1/accounts/' . urlencode((string) $tenant->id) . '/conversations',
            $query,
            ['api_key' => $integration['api_key'], 'webhook_secret' => $integration['webhook_secret']]
        );
    }

    /**
     * Get messages for a conversation.
     */
    public function getMessages(Tenant $tenant, string $contactPhone, array $filters = []): array
    {
        $integration = $this->resolveIntegration($tenant);

        if (! $integration['success']) {
            return $integration;
        }

        $query = array_merge([
            'page' => $filters['page'] ?? 1,
            'per_page' => $filters['per_page'] ?? 50,
        ], $filters);

        return $this->signedRequest(
            'GET',
            '/api/integrations/growthboost/v1/conversations/' . urlencode($contactPhone) . '/messages',
            $query,
            ['api_key' => $integration['api_key'], 'webhook_secret' => $integration['webhook_secret']]
        );
    }

    /* ========================================================================
     * TEMPLATES
     * ======================================================================== */

    /**
     * Get templates for a tenant.
     */
    public function getTemplates(Tenant $tenant): array
    {
        $integration = $this->resolveIntegration($tenant);

        if (! $integration['success']) {
            return $integration;
        }

        return $this->signedRequest(
            'GET',
            '/api/integrations/growthboost/v1/templates',
            [],
            ['api_key' => $integration['api_key'], 'webhook_secret' => $integration['webhook_secret']]
        );
    }

    /**
     * Create/submit a template for approval.
     */
    public function createTemplate(Tenant $tenant, array $templateData): array
    {
        $integration = $this->resolveIntegration($tenant);

        if (! $integration['success']) {
            return $integration;
        }

        return $this->signedRequest(
            'POST',
            '/api/integrations/growthboost/v1/templates',
            $templateData,
            ['api_key' => $integration['api_key'], 'webhook_secret' => $integration['webhook_secret'], 'idempotency_key' => 'gb_template_' . $tenant->id . '_' . md5(json_encode($templateData))]
        );
    }

    /* ========================================================================
     * HEALTH
     * ======================================================================== */

    /**
     * Health check for a tenant's WhatsApp connection.
     */
    public function health(Tenant $tenant): array
    {
        $integration = $this->resolveIntegration($tenant);

        if (! $integration['success']) {
            return $integration;
        }

        return $this->signedRequest(
            'GET',
            '/api/integrations/growthboost/v1/health',
            [],
            ['api_key' => $integration['api_key'], 'webhook_secret' => $integration['webhook_secret'], 'timeout' => 'request']
        );
    }

    /* ========================================================================
     * INTERNAL
     * ======================================================================== */

    /**
     * Resolve the integration credentials for a tenant.
     * Returns ['success' => true, 'api_key' => ..., 'webhook_secret' => ...]
     * or ['success' => false, 'message' => ...].
     */
    protected function resolveIntegration(Tenant $tenant): array
    {
        $integration = GrowthBoostWhatsappIntegration::where('tenant_id', $tenant->id)
            ->where('connection_status', 'active')
            ->first();

        if (! $integration) {
            Log::warning('WhatsJet integration not found or inactive', [
                'tenant_id' => $tenant->id,
            ]);

            return [
                'success' => false,
                'message' => 'WhatsApp integration not found or inactive',
                'data' => [],
            ];
        }

        $apiKey = $integration->provider_api_key;
        $webhookSecret = $integration->webhook_secret;

        if (blank($apiKey) || blank($webhookSecret)) {
            Log::error('WhatsJet integration missing credentials', [
                'tenant_id' => $tenant->id,
            ]);

            return [
                'success' => false,
                'message' => 'Integration credentials not configured',
                'data' => [],
            ];
        }

        return [
            'success' => true,
            'api_key' => $apiKey,
            'webhook_secret' => $webhook_secret,
        ];
    }

    /**
     * Make a signed HTTP request to WhatsJet.
     *
     * @param array<string, mixed> $options
     *   - api_key: required
     *   - webhook_secret: required
     *   - idempotency_key: optional (required for mutations)
     *   - timeout: 'request'|'provisioning'|int seconds
     */
    protected function signedRequest(string $method, string $path, array $payload = [], array $options = []): array
    {
        $apiKey = $options['api_key'] ?? '';
        $webhookSecret = $options['webhook_secret'] ?? '';
        $idempotencyKey = $options['idempotency_key'] ?? null;

        // Set the webhook secret on the instance for use by sign()
        $this->currentWebhookSecret = $webhookSecret;

        $isMutation = ! in_array(strtoupper($method), ['GET', 'HEAD'], true);

        if ($isMutation && blank($idempotencyKey)) {
            return [
                'success' => false,
                'message' => 'Mutating requests require an idempotency key',
                'data' => [],
            ];
        }

        $timeout = $this->resolveTimeout($options['timeout'] ?? 'request');
        $url = $this->baseUrl . $path;

        if (! empty($payload) && strtoupper($method) === 'GET') {
            $url .= (str_contains($path, '?') ? '&' : '?') . http_build_query($payload);
        }

        $body = $isMutation ? $this->encodeBody($payload) : '';
        $timestamp = (string) time();
        $nonce = (string) Str::uuid();

        $signature = $this->sign(
            strtoupper($method),
            parse_url($path, PHP_URL_PATH) . (parse_url($path, PHP_URL_QUERY) ? '?' . parse_url($path, PHP_URL_QUERY) : ''),
            $timestamp,
            $nonce,
            $body
        );

        $attempt = 0;
        $lastError = null;

        while ($attempt <= $this->maxRetries) {
            $attempt++;

            try {
                $pending = Http::withOptions([
                    'connect_timeout' => (int) config('whatjet.timeouts.connect', 5),
                    'timeout' => $timeout,
                ])->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'X-GB-API-Key' => $apiKey,
                    'X-GB-Timestamp' => $timestamp,
                    'X-GB-Nonce' => $nonce,
                    'X-GB-Signature-256' => $signature,
                ]);

                $response = strtoupper($method) === 'GET'
                    ? $pending->get($url)
                    : $pending->withBody($body, 'application/json')->send(strtoupper($method), $url);

                if ($response->successful()) {
                    $json = $response->json();
                    return [
                        'success' => true,
                        'message' => $json['message'] ?? 'OK',
                        'data' => is_array($json) && isset($json['data']) ? $json['data'] : (is_array($json) ? $json : []),
                    ];
                }

                $json = $response->json();
                $lastError = $json['message'] ?? 'HTTP ' . $response->status();

                // Non-retryable client errors
                if ($response->status() >= 400 && $response->status() < 500) {
                    return [
                        'success' => false,
                        'message' => $lastError,
                        'data' => [],
                    ];
                }

                usleep($this->backoffMs * 1000 * $attempt);
                continue;
            } catch (\Throwable $e) {
                $lastError = 'Network error: ' . $e->getMessage();

                if ($attempt > $this->maxRetries) {
                    break;
                }

                usleep($this->backoffMs * 1000 * $attempt);
            }
        }

        Log::error('WhatsJet API request failed', [
            'method' => $method,
            'path' => $path,
            'error' => $lastError,
            'attempts' => $attempt,
        ]);

        return [
            'success' => false,
            'message' => $lastError ?? 'Request failed',
            'data' => [],
        ];
    }

    protected function sign(string $method, string $pathWithQuery, string $timestamp, string $nonce, string $body): string
    {
        $payload = $method . "\n" . $pathWithQuery . "\n" . $timestamp . "\n" . $nonce . "\n" . hash('sha256', $body);

        return hash_hmac('sha256', $payload, $this->currentWebhookSecret);
    }

    protected function encodeBody(array $payload): string
    {
        return json_encode($payload, JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    protected function resolveTimeout($spec): int
    {
        if (is_int($spec)) {
            return $spec;
        }

        return (int) config('whatjet.timeouts.' . $spec, 30);
    }

    /**
     * The current webhook secret used for signing. Set before each request.
     */
    protected string $currentWebhookSecret = '';
}
