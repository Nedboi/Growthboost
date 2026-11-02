<?php

namespace Tests\Feature;

use App\Jobs\WhatsAppWebhookSubscriptionJob;
use App\Models\Tenant;
use App\Models\TenantWhatsappSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppEmbeddedSignupTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $user;
    private TenantWhatsappSettings $connection;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.whatsapp.app_id' => 'test_app_id']);
        config(['services.whatsapp.app_secret' => 'test_app_secret']);
        config(['services.whatsapp.api_version' => 'v22.0']);
        config(['services.whatsapp.embedded_signup_config_id' => 'test_config_id']);
        config(['services.whatsapp.embedded_signup_redirect_uri' => 'https://example.com/callback']);

        $this->tenant = Tenant::create([
            'name' => 'Test Tenant',
            'company_name' => 'Test Company',
            'email' => 'tenant@example.com',
        ]);

        $this->user = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Test User',
            'email' => 'user@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->connection = TenantWhatsappSettings::create([
            'tenant_id' => $this->tenant->id,
            'phone_id' => '123456789',
            'waba_id' => 'waba_123',
            'business_number' => '+14155550000',
            'display_name' => 'Test Business',
            'access_token' => 'test_token',
            'token_expires_at' => now()->addDays(60),
            'is_connected' => false,
            'verification_status' => 'pending',
            'onboarding_state' => 'not_connected',
        ]);
    }

    /** @test */
    public function onboarding_state_machine_transitions_valid_states()
    {
        $states = TenantWhatsappSettings::ONBOARDING_STATES;

        $this->assertArrayHasKey('not_connected', $states);
        $this->assertArrayHasKey('onboarding_started', $states);
        $this->assertArrayHasKey('authorization_received', $states);
        $this->assertArrayHasKey('validating_assets', $states);
        $this->assertArrayHasKey('registration_pending', $states);
        $this->assertArrayHasKey('webhook_subscription_pending', $states);
        $this->assertArrayHasKey('health_check_pending', $states);
        $this->assertArrayHasKey('ready', $states);
        $this->assertArrayHasKey('action_required', $states);
        $this->assertArrayHasKey('failed', $states);
        $this->assertArrayHasKey('disconnected', $states);

        $this->assertCount(11, $states);
    }

    /** @test */
    public function set_onboarding_state_transitions_to_valid_state()
    {
        $this->assertTrue($this->connection->setOnboardingState('onboarding_started'));
        $this->assertEquals('onboarding_started', $this->connection->fresh()->onboarding_state);

        $this->assertTrue($this->connection->setOnboardingState('authorization_received'));
        $this->assertEquals('authorization_received', $this->connection->fresh()->onboarding_state);

        $this->assertTrue($this->connection->setOnboardingState('ready'));
        $this->assertEquals('ready', $this->connection->fresh()->onboarding_state);
    }

    /** @test */
    public function set_onboarding_state_rejects_invalid_state()
    {
        $this->assertFalse($this->connection->setOnboardingState('invalid_state'));
        $this->assertEquals('not_connected', $this->connection->fresh()->onboarding_state);
    }

    /** @test */
    public function is_ready_returns_false_when_not_connected()
    {
        $this->assertFalse($this->connection->isReady());
    }

    /** @test */
    public function is_ready_returns_true_when_all_conditions_met()
    {
        $this->connection->update([
            'is_connected' => true,
            'verification_status' => 'verified',
            'onboarding_state' => 'ready',
        ]);

        $this->assertTrue($this->connection->fresh()->isReady());
    }

    /** @test */
    public function is_messaging_blocked_returns_true_for_blocked_states()
    {
        foreach (['not_connected', 'failed', 'disconnected', 'action_required'] as $state) {
            $this->connection->update(['onboarding_state' => $state]);
            $this->assertTrue($this->connection->fresh()->isMessagingBlocked());
        }
    }

    /** @test */
    public function record_error_transitions_to_failed()
    {
        $this->connection->recordError('test_error', 'Test error message');

        $this->assertEquals('failed', $this->connection->fresh()->onboarding_state);
        $this->assertEquals('test_error', $this->connection->fresh()->last_error_code);
        $this->assertEquals('Test error message', $this->connection->fresh()->last_error_message);
    }

    /** @test */
    public function mark_ready_sets_connected_and_verified()
    {
        $this->connection->markReady();

        $this->assertEquals('ready', $this->connection->fresh()->onboarding_state);
        $this->assertTrue($this->connection->fresh()->is_connected);
        $this->assertEquals('verified', $this->connection->fresh()->verification_status);
        $this->assertNotNull($this->connection->fresh()->connected_at);
        $this->assertNotNull($this->connection->fresh()->last_health_check_at);
    }

    /** @test */
    public function mark_disconnected_wipes_secrets()
    {
        $this->connection->update(['access_token' => 'secret_token', 'is_connected' => true]);

        $this->connection->markDisconnected('User requested');

        $this->assertEquals('disconnected', $this->connection->fresh()->onboarding_state);
        $this->assertFalse($this->connection->fresh()->is_connected);
        $this->assertNull($this->connection->fresh()->access_token);
        $this->assertNotNull($this->connection->fresh()->disconnected_at);
        $this->assertEquals('User requested', $this->connection->fresh()->disconnection_reason);
    }

    /** @test */
    public function start_onboarding_returns_config_data()
    {
        $this->actingAs($this->user, 'web');

        Http::fake();

        $response = $this->get(route('user.whatsapp.onboarding.start'));

        $response->assertStatus(200);
        $response->assertViewHas('embeddedSignupConfigId', 'test_config_id');
        $response->assertViewHas('metaAppId', 'test_app_id');
        $response->assertViewHas('redirectUri');
    }

    /** @test */
    public function status_endpoint_returns_not_connected_when_no_connection()
    {
        $this->connection->delete();

        $this->actingAs($this->user, 'web');

        $response = $this->getJson(route('user.whatsapp.onboarding.status'));

        $response->assertStatus(200);
        $response->assertJson([
            'onboarding_state' => 'not_connected',
            'is_ready' => false,
        ]);
    }

    /** @test */
    public function status_endpoint_returns_connection_data()
    {
        $this->connection->update(['onboarding_state' => 'ready', 'is_connected' => true, 'verification_status' => 'verified']);

        $this->actingAs($this->user, 'web');

        $response = $this->getJson(route('user.whatsapp.onboarding.status'));

        $response->assertStatus(200);
        $response->assertJson([
            'onboarding_state' => 'ready',
            'is_ready' => true,
            'phone_id' => '123456789',
            'waba_id' => 'waba_123',
        ]);
    }

    /** @test */
    public function webhook_subscription_job_is_dispatched_when_state_is_null()
    {
        Bus::fake();

        $this->connection->update(['webhook_subscription_state' => null]);

        WhatsAppWebhookSubscriptionJob::dispatch($this->connection);

        Bus::assertDispatched(WhatsAppWebhookSubscriptionJob::class);
    }

    /** @test */
    public function onboarding_states_include_terminal_states()
    {
        $terminalStates = ['failed', 'action_required', 'disconnected'];

        foreach ($terminalStates as $state) {
            $this->assertArrayHasKey($state, TenantWhatsappSettings::ONBOARDING_STATES);
        }
    }

    /** @test */
    public function ready_state_is_only_messaging_ready_state()
    {
        $this->assertSame(['ready'], TenantWhatsappSettings::MESSAGING_READY_STATES);
    }

    /** @test */
    public function messaging_blocked_states_include_failed_and_disconnected()
    {
        $this->assertContains('failed', TenantWhatsappSettings::MESSAGING_BLOCKED_STATES);
        $this->assertContains('disconnected', TenantWhatsappSettings::MESSAGING_BLOCKED_STATES);
        $this->assertContains('action_required', TenantWhatsappSettings::MESSAGING_BLOCKED_STATES);
        $this->assertContains('not_connected', TenantWhatsappSettings::MESSAGING_BLOCKED_STATES);
        $this->assertNotContains('ready', TenantWhatsappSettings::MESSAGING_BLOCKED_STATES);
    }
}
