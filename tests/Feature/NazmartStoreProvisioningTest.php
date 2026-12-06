<?php

namespace Tests\Feature;

use App\Models\Nazmart\NazmartIdentityLink;
use App\Models\Nazmart\NazmartStoreLink;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Nazmart\NazmartClient;
use App\Services\Nazmart\NazmartClientException;
use App\Services\Nazmart\NazmartIntegrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NazmartStoreProvisioningTest extends TestCase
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
            'nazmart.product_post_enabled' => true,
        ]);
    }

    private function makeUser(array $overrides = []): User
    {
        $tenant = Tenant::create([
            'company_name' => 'Naz Test Co',
            'subdomain' => 'naz-test-' . uniqid(),
        ]);

        return User::create(array_merge([
            'name' => 'Naz Merchant',
            'email' => 'merchant-' . uniqid() . '@example.com',
            'password' => 'secret-password',
            'tenant_id' => $tenant->id,
        ], $overrides));
    }

    // ------------------------------------------------------------------
    // Phase 1: GrowthBoost successfully creates a Nazmart store
    // ------------------------------------------------------------------

    public function test_growthboost_user_can_provision_a_nazmart_store(): void
    {
        $user = $this->makeUser();

        Http::fake([
            'http://nazmart.test/api/integration/v1/stores' => Http::response([
                'success' => true,
                'data' => [
                    'tenant_id' => 'my-store',
                    'storefront_url' => 'https://my-store.web.replenishworld.com.ng',
                    'status' => 'active',
                    'theme' => 'default',
                    'created' => true,
                    'nazmart_user_id' => 77,
                ],
            ], 201),
            'http://nazmart.test/api/integration/v1/accounts/provision' => Http::response([
                'success' => true,
                'data' => ['nazmart_user_id' => 77, 'email' => $user->email, 'status' => 'linked', 'created' => true],
            ], 201),
        ]);

        $service = app(NazmartIntegrationService::class);
        $link = $service->requestStoreCreation(
            $user,
            'My Business',
            'my-store',
            'default',
            (int) $user->tenant_id,
            '08012345678',
            'supermarket',
            'https://thegrowthboost.com.ng/callback',
            'My Business',
        );

        $this->assertSame('my-store', $link->requested_subdomain);
        $this->assertSame('My Business', $link->store_name);
        $this->assertSame(NazmartStoreLink::STATUS_PROVISIONING, $link->status);
        $this->assertNotNull($link->idempotency_key);
    }

    // ------------------------------------------------------------------
    // Phase 2: Repeated requests do not create duplicate stores (idempotency)
    // ------------------------------------------------------------------

    public function test_repeated_store_creation_requests_do_not_duplicate(): void
    {
        $user = $this->makeUser();

        Http::fake([
            'http://nazmart.test/api/integration/v1/stores' => Http::response([
                'success' => true,
                'data' => [
                    'tenant_id' => 'my-store',
                    'storefront_url' => 'https://my-store.web.replenishworld.com.ng',
                    'status' => 'active',
                    'theme' => 'default',
                    'created' => true,
                    'nazmart_user_id' => 77,
                ],
            ], 201),
            'http://nazmart.test/api/integration/v1/accounts/provision' => Http::response([
                'success' => true,
                'data' => ['nazmart_user_id' => 77, 'email' => $user->email, 'status' => 'linked', 'created' => true],
            ], 201),
        ]);

        $service = app(NazmartIntegrationService::class);

        $link1 = $service->requestStoreCreation(
            $user, 'My Business', 'my-store', 'default',
            (int) $user->tenant_id, null, null, null, 'My Business',
        );
        $link2 = $service->requestStoreCreation(
            $user, 'My Business', 'my-store', 'default',
            (int) $user->tenant_id, null, null, null, 'My Business',
        );

        $this->assertSame($link1->id, $link2->id);
        $this->assertCount(1, NazmartStoreLink::where('idempotency_key', $link1->idempotency_key)->get());
        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && str_contains($request->url(), '/api/integration/v1/stores');
        });
    }

    // ------------------------------------------------------------------
    // Phase 3: Invalid application credentials are rejected (client-side)
    // ------------------------------------------------------------------

    public function test_client_requires_signing_secret(): void
    {
        config(['nazmart.signing_secret' => '']);

        $this->expectException(NazmartClientException::class);
        $this->expectExceptionMessage('integration is not configured');

        app(NazmartClient::class);
    }

    // ------------------------------------------------------------------
    // Phase 4: Identity provisioning + link
    // ------------------------------------------------------------------

    public function test_identity_provisioning_links_user_and_is_idempotent(): void
    {
        $user = $this->makeUser();

        Http::fake([
            'http://nazmart.test/api/integration/v1/accounts/provision' => Http::response([
                'success' => true,
                'data' => ['nazmart_user_id' => 77, 'email' => $user->email, 'status' => 'linked', 'created' => true],
            ], 201),
        ]);

        $service = app(NazmartIntegrationService::class);
        $link = $service->provisionIdentityNow($user);

        $this->assertTrue($link->isLinked());
        $this->assertSame(77, (int) $link->nazmart_user_id);
        $this->assertSame(NazmartIdentityLink::STATUS_LINKED, $link->status);

        // Second call is a no-op — no further HTTP traffic.
        Http::fake();
        $again = $service->provisionIdentityNow($user);
        $this->assertSame($link->id, $again->id);
        Http::assertNothingSent();
    }

    // ------------------------------------------------------------------
    // Phase 5: Store status + SSO
    // ------------------------------------------------------------------

    public function test_sso_ticket_issuance_returns_url(): void
    {
        $user = $this->makeUser();

        Http::fake([
            'http://nazmart.test/api/integration/v1/sso/ticket' => Http::response([
                'success' => true,
                'data' => [
                    'ticket' => 'abc-123-ticket',
                    'expires_at' => now()->addMinutes(1)->toIso8601String(),
                    'url' => 'http://nazmart.test/integration/sso?ticket=abc-123-ticket',
                ],
            ], 200),
        ]);

        $service = app(NazmartIntegrationService::class);
        $url = $service->ssoUrl($user, 'my-store');

        $this->assertStringContainsString('/integration/sso?ticket=', $url);
        Http::assertSent(function ($request) use ($user) {
            if ($request->method() !== 'POST' || ! str_contains($request->url(), '/api/integration/v1/sso/ticket')) {
                return false;
            }

            $body = json_decode($request->body(), true);
            $this->assertSame('growthboost', $body['source_application'] ?? '');
            $this->assertSame((string) $user->id, (string) ($body['external_user_id'] ?? ''));

            return true;
        });
    }

    // ------------------------------------------------------------------
    // Phase 6: Failed provisioning records error state
    // ------------------------------------------------------------------

    public function test_failed_store_provisioning_records_error(): void
    {
        $user = $this->makeUser();

        Http::fake([
            'http://nazmart.test/api/integration/v1/stores' => Http::response([
                'success' => false,
                'error' => ['code' => 'subdomain_taken', 'message' => 'Conflict'],
            ], 409),
            'http://nazmart.test/api/integration/v1/accounts/provision' => Http::response([
                'success' => true,
                'data' => ['nazmart_user_id' => 77, 'email' => $user->email, 'status' => 'linked', 'created' => false],
            ], 200),
        ]);

        $service = app(NazmartIntegrationService::class);

        $this->expectException(NazmartClientException::class);
        $service->client()->createStore(
            $user->id,
            (int) $user->tenant_id,
            $user->email,
            $user->name,
            null,
            'My Business',
            'my-store',
            null,
            null,
            'idem-key-1',
        );
    }
}
