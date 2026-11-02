<?php

namespace Tests\Feature;

use App\Jobs\Nazmart\ProvisionNazmartStoreJob;
use App\Models\Nazmart\NazmartIdentityLink;
use App\Models\Nazmart\NazmartStoreLink;
use App\Models\Tenant;
use App\Models\User;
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
        ]);
    }

    private function makeUser(): User
    {
        $tenant = Tenant::create(['company_name' => 'Store Co', 'subdomain' => 'store-co-' . uniqid()]);

        return User::create([
            'name' => 'Store Merchant',
            'email' => 'store-' . uniqid() . '@example.com',
            'password' => 'secret-password',
            'tenant_id' => $tenant->id,
        ]);
    }

    public function test_store_creation_job_provisions_and_is_idempotent(): void
    {
        $user = $this->makeUser();

        NazmartIdentityLink::create([
            'user_id' => $user->id,
            'nazmart_user_id' => 42,
            'status' => NazmartIdentityLink::STATUS_LINKED,
        ]);

        $service = app(NazmartIntegrationService::class);

        // Fake must be up BEFORE requestStoreCreation(), because it dispatches
        // the provisioning job synchronously (SyncQueue under tests).
        Http::fake([
            'http://nazmart.test/api/integration/v1/stores' => Http::response([
                'success' => true,
                'data' => [
                    'tenant_id' => 'my-shop',
                    'storefront_url' => 'http://my-shop.localhost',
                    'status' => 'active',
                    'theme' => 'default',
                    'created' => true,
                ],
            ], 201),
        ]);

        $link = $service->requestStoreCreation($user, 'My Shop', 'my-shop-' . uniqid(), 'default');

        $this->assertSame(NazmartStoreLink::STATUS_PROVISIONING, $link->status);

        (new ProvisionNazmartStoreJob($link->id))->handle($service);

        $link->refresh();
        $this->assertSame(NazmartStoreLink::STATUS_ACTIVE, $link->status);
        $this->assertSame('my-shop', $link->nazmart_tenant_id);
        $this->assertSame('http://my-shop.localhost', $link->storefront_url);
        $this->assertNull($link->last_error);

        // Re-running the job must NOT call the API again (already active).
        Http::fake();
        (new ProvisionNazmartStoreJob($link->id))->handle($service);
        Http::assertNothingSent();
    }

    public function test_store_creation_conflict_marks_failed_with_error_code(): void
    {
        $user = $this->makeUser();

        NazmartIdentityLink::create([
            'user_id' => $user->id,
            'nazmart_user_id' => 43,
            'status' => NazmartIdentityLink::STATUS_LINKED,
        ]);

        $service = app(NazmartIntegrationService::class);

        // Fake must be up BEFORE requestStoreCreation() because it dispatches
        // the provisioning job synchronously under tests.
        Http::fake([
            'http://nazmart.test/api/integration/v1/stores' => Http::response([
                'success' => false,
                'error' => ['code' => 'subdomain_taken'],
            ], 409),
        ]);

        $link = null;
        try {
            $link = $service->requestStoreCreation($user, 'Taken Shop', 'taken-shop', null);
        } catch (NazmartClientException $e) {
            // Job marks link failed on conflict then re-throws; link already persisted.
            $link = NazmartStoreLink::where('idempotency_key', 'store:' . (int) $user->tenant_id . ':taken-shop')->first();
        }

        $job = new ProvisionNazmartStoreJob($link->id);
        $job->attempts = 3;
        try {
            $job->handle($service);
        } catch (NazmartClientException $e) {
            // Final attempt: job marks link failed and re-throws; we assert state below.
        }

        $link->refresh();
        $this->assertSame(NazmartStoreLink::STATUS_FAILED, $link->status);
        $this->assertSame('subdomain_taken', $link->last_error);
    }

    public function test_double_submission_creates_a_single_store_link(): void
    {
        $user = $this->makeUser();
        $service = app(NazmartIntegrationService::class);

        $first = $service->requestStoreCreation($user, 'Once Shop', 'once-shop', null);
        $second = $service->requestStoreCreation($user, 'Once Shop', 'once-shop', null);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, NazmartStoreLink::count());
    }

    public function test_store_status_endpoint_enforces_tenant_isolation(): void
    {
        $ownerTenant = Tenant::create(['company_name' => 'Owner Co', 'subdomain' => 'owner-' . uniqid()]);
        $owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-' . uniqid() . '@example.com',
            'password' => 'secret-password',
            'tenant_id' => $ownerTenant->id,
        ]);

        $store = NazmartStoreLink::create([
            'tenant_id' => $owner->tenant_id,
            'user_id' => $owner->id,
            'store_name' => 'Owner Store',
            'status' => NazmartStoreLink::STATUS_ACTIVE,
            'nazmart_tenant_id' => 'owner-store',
            'idempotency_key' => 'store:' . $owner->tenant_id . ':owner-store',
        ]);

        $intruderTenant = Tenant::create(['company_name' => 'Intruder Co', 'subdomain' => 'intruder-' . uniqid()]);
        $intruder = User::create([
            'name' => 'Intruder',
            'email' => 'intruder-' . uniqid() . '@example.com',
            'password' => 'secret-password',
            'tenant_id' => $intruderTenant->id,
        ]);

        $this->actingAs($intruder, 'web')
            ->getJson('/user/stores/status/' . $store->uid)
            ->assertNotFound();

        // The owner can read their own status. The status endpoint queues a
        // store sync (inline under the sync queue), so fake its endpoint.
        Http::fake([
            'http://nazmart.test/api/integration/v1/stores/owner-store*' => Http::response([
                'success' => true,
                'data' => ['tenant_id' => 'owner-store', 'status' => 'active', 'storefront_url' => 'http://owner-store.localhost'],
            ], 200),
        ]);

        $this->actingAs($owner, 'web')
            ->getJson('/user/stores/status/' . $store->uid)
            ->assertOk()
            ->assertJsonStructure(['status', 'storefront_url']);
    }
}

