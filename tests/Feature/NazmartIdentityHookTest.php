<?php

namespace Tests\Feature;

use App\Jobs\Nazmart\ProvisionNazmartIdentityJob;
use App\Models\Nazmart\NazmartIdentityLink;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Nazmart\NazmartIntegrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Phase 2 hook coverage: registration/login must queue Nazmart identity
 * provisioning (never block the auth flow), no-op when disabled, and allow a
 * safe explicit retry.
 */
class NazmartIdentityHookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'nazmart.enabled' => true,
            'nazmart.base_url' => 'http://nazmart.test',
            'nazmart.client_id' => 'growthboost',
            'nazmart.signing_secret' => 'test-secret',
            'nazmart.retries.max' => 0,
        ]);
    }

    private function makeUser(): User
    {
        $tenant = Tenant::create(['company_name' => 'Hook Co', 'subdomain' => 'hook-co-' . uniqid()]);

        return User::create([
            'name' => 'Hook Merchant',
            'email' => 'hook-' . uniqid() . '@example.com',
            'password' => 'secret-password',
            'tenant_id' => $tenant->id,
        ]);
    }

    public function test_queue_identity_provisioning_dispatches_job_for_unlinked_user(): void
    {
        Queue::fake();
        $user = $this->makeUser();

        app(NazmartIntegrationService::class)->queueIdentityProvisioning($user);

        Queue::assertPushed(ProvisionNazmartIdentityJob::class);

        $link = NazmartIdentityLink::where('user_id', $user->id)->first();
        $this->assertNotNull($link);
        $this->assertSame(NazmartIdentityLink::STATUS_PROVISIONING, $link->status);
    }

    public function test_queue_identity_provisioning_is_noop_when_integration_disabled(): void
    {
        config(['nazmart.enabled' => false]);
        Queue::fake();
        $user = $this->makeUser();

        app(NazmartIntegrationService::class)->queueIdentityProvisioning($user);

        Queue::assertNothingPushed();
        $this->assertNull(NazmartIdentityLink::where('user_id', $user->id)->first());
    }

    public function test_queue_identity_provisioning_is_noop_for_linked_user(): void
    {
        Queue::fake();
        $user = $this->makeUser();

        NazmartIdentityLink::create([
            'user_id' => $user->id,
            'nazmart_user_id' => 500,
            'status' => NazmartIdentityLink::STATUS_LINKED,
        ]);

        app(NazmartIntegrationService::class)->queueIdentityProvisioning($user);

        Queue::assertNothingPushed();
    }

    public function test_failed_identity_is_requeued_on_next_login(): void
    {
        Queue::fake();
        $user = $this->makeUser();

        NazmartIdentityLink::create([
            'user_id' => $user->id,
            'status' => NazmartIdentityLink::STATUS_FAILED,
            'last_error' => 'network_error',
        ]);

        // Login hook path: failed links are re-queued automatically.
        app(NazmartIntegrationService::class)->queueIdentityProvisioning($user);

        Queue::assertPushed(ProvisionNazmartIdentityJob::class);
        $this->assertSame(
            NazmartIdentityLink::STATUS_PROVISIONING,
            NazmartIdentityLink::where('user_id', $user->id)->first()->status
        );
    }

    public function test_explicit_retry_redispatches_stuck_provisioning_row(): void
    {
        Queue::fake();
        $user = $this->makeUser();

        NazmartIdentityLink::create([
            'user_id' => $user->id,
            'status' => NazmartIdentityLink::STATUS_PROVISIONING,
        ]);

        // Without force, a stuck provisioning row is NOT re-dispatched.
        app(NazmartIntegrationService::class)->queueIdentityProvisioning($user);
        Queue::assertNothingPushed();

        // Explicit retry (dashboard button) re-dispatches.
        app(NazmartIntegrationService::class)->queueIdentityProvisioning($user, forceRetry: true);
        Queue::assertPushed(ProvisionNazmartIdentityJob::class);
    }

    public function test_identity_retry_endpoint_requires_auth_and_dispatches_job(): void
    {
        Queue::fake();

        $this->post('/user/stores/identity/retry')->assertRedirect();

        $user = $this->makeUser();

        $this->actingAs($user, 'web')
            ->post('/user/stores/identity/retry')
            ->assertRedirect();

        Queue::assertPushed(ProvisionNazmartIdentityJob::class);
    }

    public function test_stores_page_shows_identity_onboarding_state(): void
    {
        $user = $this->makeUser();

        NazmartIdentityLink::create([
            'user_id' => $user->id,
            'status' => NazmartIdentityLink::STATUS_FAILED,
        ]);

        $response = $this->actingAs($user, 'web')->get('/user/stores');

        // Page renders with the onboarding state (integration configured).
        // NB: translate() may return a previously stored casing of the string
        // from the translations table, so compare case-insensitively.
        $response->assertOk();
        $this->assertStringContainsString(
            'account connection failed',
            strtolower($response->content())
        );
    }
}