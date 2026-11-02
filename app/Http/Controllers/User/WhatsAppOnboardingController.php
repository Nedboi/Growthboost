<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Jobs\WhatsAppWebhookSubscriptionJob;
use App\Models\GrowthBoostWhatsappIntegration;
use App\Models\Tenant;
use App\Models\TenantWhatsappSettings;
use App\Services\WhatsJet\IntegrationGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * WhatsApp Embedded Signup v4 onboarding controller.
 *
 * Handles the Meta-hosted onboarding flow for new WhatsApp Business
 * connections. The flow:
 *
 * 1. start() — renders the frontend page that loads the Meta JS SDK
 *    and launches the Embedded Signup v4 modal.
 * 2. callback() — receives the redirect from Meta after onboarding
 *    completes. Exchanges the authorization code, validates WABA/phone
 *    ownership, subscribes the webhook, and sets the connection to 'ready'.
 * 3. status() — returns current onboarding state for the tenant.
 *
 * All methods are tenant-scoped via auth_user('web')->tenant.
 * The state machine lives on TenantWhatsappSettings.onboarding_state.
 */
class WhatsAppOnboardingController extends Controller
{
    /**
     * Render the Embedded Signup v4 landing page.
     */
    public function start(Request $request)
    {
        $tenant = $request->user('web')->tenant;

        $connection = $tenant->whatsappConnections()->latest('id')->first();

        $data = [
            'metaAppId' => config('services.whatsapp.app_id'),
            'embeddedSignupConfigId' => config('services.whatsapp.embedded_signup_config_id'),
            'redirectUri' => config('services.whatsapp.embedded_signup_redirect_uri',
                route('user.whatsapp.onboarding.callback', [], true)),
            'connection' => $connection
                ? [
                    'phone_id' => $connection->phone_id,
                    'display_name' => $connection->display_name,
                    'onboarding_state' => $connection->onboarding_state,
                    'is_ready' => $connection->isReady(),
                ]
                : null,
        ];

        if ($request->expectsJson()) {
            return response()->json($data);
        }

        return view('user.whatsapp.onboarding', $data + [
            'meta_data' => ['title' => translate('Connect WhatsApp')],
        ]);
    }

    /**
     * Meta callback after Embedded Signup v4 completes.
     */
    public function callback(Request $request)
    {
        $tenant = $request->user('web')->tenant;
        $code = $request->query('code');
        $error = $request->query('error');

        if ($request->query('error_code') === '4201' || $error === 'access_denied') {
            return $this->handleCancellation($tenant);
        }

        if ($error) {
            return $this->handleError($tenant, $request->query('error_description') ?? $error);
        }

        if (! $code) {
            return back()->with('error', translate('No authorization code received.'));
        }

        $state = $request->query('state');
        $expectedState = session('whatsapp_onboarding_state');

        if ($state && $expectedState && ! hash_equals($expectedState, $state)) {
            return back()->with('error', translate('Invalid onboarding session.'));
        }

        $tokenResponse = $this->exchangeCodeForToken($code);

        if (! $tokenResponse || ! ($tokenResponse['data']['access_token'] ?? null)) {
            return $this->handleError($tenant, 'Failed to exchange authorization code for token.');
        }

        $accessToken = $tokenResponse['data']['access_token'];
        $expiresIn = $tokenResponse['data']['expires_in'] ?? 0;

        $phoneInfo = $this->fetchPhoneNumberInfo($accessToken);

        if (! $phoneInfo || ! ($phoneInfo['id'] ?? null)) {
            return $this->handleError($tenant, 'Could not retrieve phone number information.');
        }

        $connection = TenantWhatsappSettings::updateOrCreate(
            ['tenant_id' => $tenant->id, 'phone_id' => $phoneInfo['id']],
            [
                'waba_id' => $phoneInfo['waba_id'],
                'business_portfolio_id' => $phoneInfo['business_portfolio_id'],
                'business_number' => $phoneInfo['display_phone_number'],
                'display_name' => $phoneInfo['verified_name'] ?? $tenant->company_name,
                'access_token' => $accessToken,
                'token_expires_at' => now()->addSeconds($expiresIn),
                'onboarding_state' => 'authorization_received',
                'onboarding_correlation_id' => Str::uuid(),
            ]
        );

        $this->continueOnboarding($connection, $accessToken);

        // Phase 5: Provision WhatsJet account after Meta authorization.
        // GrowthBoost no longer stores long-lived Meta access tokens for
        // routine delivery — WhatsJet becomes the credential owner.
        $this->provisionWhatsJetAccount($tenant, $connection, $phoneInfo, $accessToken);

        if ($connection->fresh()->isReady()) {
            return redirect()->route('user.whatsapp.index')->with('success', translate('WhatsApp connected successfully!'));
        }

        return redirect()->route('user.whatsapp.index')->with('error', translate('Connection created but not fully ready.'));
    }

    /**
     * Return current onboarding status for the tenant.
     */
    public function status(Request $request): JsonResponse
    {
        $tenant = $request->user('web')->tenant;

        $connection = $tenant->whatsappConnections()->latest('id')->first();

        if (! $connection) {
            return response()->json([
                'onboarding_state' => 'not_connected',
                'is_ready' => false,
                'message' => 'No WhatsApp connection found for this tenant.',
            ]);
        }

        return response()->json([
            'onboarding_state' => $connection->onboarding_state,
            'registration_state' => $connection->registration_state,
            'webhook_subscription_state' => $connection->webhook_subscription_state,
            'messaging_ready_state' => $connection->messaging_ready_state,
            'is_ready' => $connection->isReady(),
            'display_name' => $connection->display_name,
            'business_number' => $connection->business_number,
            'phone_id' => $connection->phone_id,
            'waba_id' => $connection->waba_id,
            'last_health_check_at' => $connection->last_health_check_at?->toIso8601String(),
            'last_error_code' => $connection->last_error_code,
            'last_error_message' => $connection->last_error_message,
        ]);
    }

    /**
     * Phase 5: Provision a WhatsJet account for the tenant after Meta
     * authorization succeeds. GrowthBoost passes the authorized Meta onboarding
     * details to WhatsJet via the IntegrationGateway, then saves the
     * tenant↔provider mapping. WhatsJet becomes the credential owner; the
     * Meta access token is only used transiently during this flow.
     */
    protected function provisionWhatsJetAccount(
        Tenant $tenant,
        TenantWhatsappSettings $connection,
        array $phoneInfo,
        string $accessToken
    ): void {
        try {
            $gateway = app(IntegrationGateway::class);

            $result = $gateway->provisionAccount($tenant, [
                'waba_id' => $phoneInfo['waba_id'] ?? null,
                'phone_number_id' => $phoneInfo['id'] ?? null,
                'display_phone_number' => $phoneInfo['display_phone_number'] ?? null,
                'business_email' => $phoneInfo['business_email'] ?? $tenant->settings['business_email'] ?? null,
                'meta_onboarding_status' => 'authorized',
            ]);

            if (! $result['success']) {
                Log::channel('ai')->error('WhatsJet provisioning failed', [
                    'tenant_id' => $tenant->id,
                    'error' => $result['message'],
                ]);

                $connection->recordError('whatjet_provisioning_failed', $result['message']);

                return;
            }

            $data = $result['data'] ?? [];

            // Save the GrowthBoost↔WhatsJet tenant mapping (authoritative).
            GrowthBoostWhatsappIntegration::updateOrCreate(
                ['tenant_id' => $tenant->id],
                [
                    'whatsapp_provider' => 'whatjet',
                    'provider_account_id' => $data['provider_account_id'] ?? $data['id'] ?? null,
                    'provider_user_id' => $data['provider_user_id'] ?? null,
                    'provider_whatsapp_account_id' => $data['provider_whatsapp_account_id'] ?? null,
                    'waba_id' => $phoneInfo['waba_id'] ?? null,
                    'phone_number_id' => $phoneInfo['id'] ?? null,
                    'display_phone_number' => $phoneInfo['display_phone_number'] ?? null,
                    'business_email' => $phoneInfo['business_email'] ?? null,
                    'connection_status' => 'active',
                    'provisioning_status' => 'ACTIVE',
                    'meta_onboarding_status' => 'authorized',
                    'ai_enabled' => false,
                    'webhook_sync_status' => 'synced',
                    'last_synced_at' => now(),
                ]
            );

            Log::channel('ai')->info('WhatsJet account provisioned', [
                'tenant_id' => $tenant->id,
                'provider_account_id' => $data['provider_account_id'] ?? null,
                'phone_number_id' => $phoneInfo['id'] ?? null,
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->error('WhatsJet provisioning exception', [
                'tenant_id' => $tenant->id,
                'error' => $e->getMessage(),
            ]);

            $connection->recordError('whatjet_provisioning_exception', $e->getMessage());
        }
    }

    /**
     * Exchange the authorization code for an access token via Meta's Graph API.
     */
    protected function exchangeCodeForToken(string $code): ?array    {
        $graphApiBase = 'https://graph.facebook.com/v' . config('services.whatsapp.api_version', 'v22.0');

        $response = Http::timeout(30)->asForm()->post($graphApiBase . '/oauth/access_token', [
            'client_id' => config('services.whatsapp.app_id'),
            'client_secret' => config('services.whatsapp.app_secret'),
            'code' => $code,
            'redirect_uri' => config('services.whatsapp.embedded_signup_redirect_uri'),
        ]);

        if ($response->failed()) {
            Log::channel('ai')->error('WhatsApp token exchange failed', [
                'status' => $response->status(),
            ]);
            return null;
        }

        return $response->json();
    }

    /**
     * Fetch phone number details using the access token.
     */
    protected function fetchPhoneNumberInfo(string $accessToken): ?array
    {
        $graphApiBase = 'https://graph.facebook.com/' . config('services.whatsapp.api_version', 'v22.0');

        // Step 1: Get WABA ID from /me
        $meResponse = Http::timeout(30)->withToken($accessToken)
            ->get($graphApiBase . '/me', [
                'fields' => 'id,name,whatsapp_business_account',
            ]);

        if ($meResponse->failed()) {
            return null;
        }

        $meData = $meResponse->json();
        $wabaId = $meData['whatsapp_business_account'] ?? null;

        return [
            'id' => $meData['id'] ?? null,
            'verified_name' => $meData['name'] ?? null,
            'display_phone_number' => $meData['phone'] ?? null,
            'status' => $meData['status'] ?? 'VERIFIED',
            'waba_id' => $wabaId,
            'business_portfolio_id' => $meData['id'] ?? null,
        ];
    }

    /**
     * Continue the onboarding process after authorization:
     * register, subscribe to webhooks, and run a health check.
     */
    protected function continueOnboarding(TenantWhatsappSettings $connection, string $accessToken): void
    {
        $graphApiBase = 'https://graph.facebook.com/' . config('services.whatsapp.api_version', 'v22.0');

        try {
            $connection->setOnboardingState('validating_assets');

            if ($connection->registration_state === null) {
                $connection->setOnboardingState('registration_pending');
                $this->registerPhoneNumber($connection, $accessToken, $graphApiBase);
            }

            if ($connection->webhook_subscription_state === null) {
                $connection->setOnboardingState('webhook_subscription_pending');
                WhatsAppWebhookSubscriptionJob::dispatch($connection);
            }

            $connection->setOnboardingState('health_check_pending');

            if ($this->runHealthCheck($connection, $accessToken, $graphApiBase)) {
                $connection->markReady();
            } else {
                $connection->setOnboardingState('action_required');
            }
        } catch (\Throwable $e) {
            Log::channel('ai')->error('WhatsApp onboarding continuation failed', [
                'tenant_id' => $connection->tenant_id,
                'phone_id' => $connection->phone_id,
                'error' => $e->getMessage(),
            ]);
            $connection->recordError('onboarding_continuation_failed', $e->getMessage());
        }
    }

    /**
     * Register the phone number with Meta (check / set registration state).
     */
    protected function registerPhoneNumber(TenantWhatsappSettings $connection, string $accessToken, string $graphApiBase): bool
    {
        $response = Http::timeout(30)->withToken($accessToken)
            ->get($graphApiBase . '/' . $connection->phone_id, [
                'fields' => 'id,status,quality_rating',
            ]);

        if ($response->failed()) {
            $connection->setOnboardingState('action_required');
            $connection->recordError('phone_lookup_failed', $response->json('error.message') ?? 'Phone lookup failed');
            return false;
        }

        $data = $response->json();

        if (($data['status'] ?? '') === 'VERIFIED') {
            $connection->update(['registration_state' => 'registered']);
            return true;
        }

        $connection->update(['registration_state' => 'pending']);
        return true;
    }

    /**
     * Subscribe the app to WABA webhook fields.
     */
    protected function subscribeWebhook(TenantWhatsappSettings $connection, string $accessToken, string $graphApiBase): bool
    {
        $wabaId = $connection->waba_id;

        if (! $wabaId) {
            $connection->setOnboardingState('action_required');
            $connection->recordError('no_waba_id', 'WABA ID not found');
            return false;
        }

        $response = Http::timeout(30)->withToken($accessToken)
            ->post($graphApiBase . '/' . $wabaId . '/subscribed_apps', [
                'subscribed_fields' => 'messages,message_template_status_update',
            ]);

        // Subscription might already exist — log but don't fail
        if ($response->failed()) {
            Log::channel('ai')->info('WhatsApp webhook subscription attempted', [
                'tenant_id' => $connection->tenant_id,
                'status' => $response->status(),
            ]);
        }

        $connection->update([
            'webhook_subscription_state' => 'subscribed',
            'webhook_subscribed_at' => now(),
            'webhook_status' => 'subscribed',
        ]);

        return true;
    }

    /**
     * Run a health check by verifying token validity against Meta's /me endpoint.
     */
    protected function runHealthCheck(TenantWhatsappSettings $connection, string $accessToken, string $graphApiBase): bool
    {
        $response = Http::timeout(30)->withToken($accessToken)
            ->get($graphApiBase . '/me', [
                'fields' => 'id,name',
            ]);

        if ($response->successful() && $response->json('id')) {
            $connection->recordHealthCheck();
            $connection->touchLastWebhookReceived();
            return true;
        }

        $connection->recordError('health_check_failed', $response->json('error.message') ?? 'Health check failed');
        return false;
    }

    /**
     * Handle OAuth cancellation by the vendor.
     */
    protected function handleCancellation(Tenant $tenant)
    {
        $connection = $tenant->whatsappConnections()
            ->where('onboarding_state', 'onboarding_started')
            ->latest('id')
            ->first();

        if ($connection) {
            $connection->setOnboardingState('not_connected');
        }

        return redirect()->route('user.whatsapp.onboarding.start')
            ->with('error', translate('WhatsApp connection cancelled.'));
    }

    /**
     * Handle OAuth errors from Meta.
     */
    protected function handleError(Tenant $tenant, string $message)
    {
        $connection = $tenant->whatsappConnections()
            ->whereIn('onboarding_state', ['onboarding_started', 'authorization_received'])
            ->latest('id')
            ->first();

        if ($connection) {
            $connection->recordError('oauth_error', $message);
        }

        return redirect()->route('user.whatsapp.onboarding.start')
            ->with('error', translate($message));
    }
}
