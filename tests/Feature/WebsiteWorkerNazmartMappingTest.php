<?php

namespace Tests\Feature;

use App\Models\Nazmart\NazmartProductLink;
use App\Models\Nazmart\NazmartStoreLink;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AI\Workers\WebsiteWorker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class WebsiteWorkerNazmartMappingTest extends TestCase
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

    private function makeTenantAndStore(array $tenantOverrides = [], array $storeOverrides = []): array
    {
        $tenant = Tenant::create(array_merge([
            'company_name' => 'Audit Co '.uniqid(),
            'subdomain' => 'audit-'.uniqid(),
        ], $tenantOverrides));

        $user = User::create([
            'name' => 'Audit Merchant',
            'email' => 'audit-'.uniqid().'@example.com',
            'password' => 'secret-password',
            'tenant_id' => $tenant->id,
        ]);

        $storeLink = NazmartStoreLink::create(array_merge([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'store_name' => 'Audit Shop',
            'nazmart_tenant_id' => 'audit-shop-'.uniqid(),
            'nazmart_store_id' => 'store-'.uniqid(),
            'storefront_url' => 'https://audit-shop.web.replenishworld.com.ng',
            'status' => NazmartStoreLink::STATUS_ACTIVE,
            'idempotency_key' => 'store:'.$tenant->id.':audit-shop',
        ], $storeOverrides));

        return ['tenant' => $tenant, 'user' => $user, 'storeLink' => $storeLink];
    }

    private function fakeCreateProduct(string $storeId): void
    {
        Http::fake([
            'http://nazmart.test/api/integration/v1/stores/'.$storeId.'/products' => Http::response([
                'success' => true,
                'data' => [
                    'product' => [
                        'id' => 9001,
                        'slug' => 'test-product',
                        'product_url' => 'https://'.$storeId.'.web.replenishworld.com.ng/product/test-product',
                    ],
                ],
            ], 201),
        ]);
    }

    public function test_sync_is_rejected_when_no_active_nazmart_store_mapping_exists(): void
    {
        $tenant = Tenant::create([
            'company_name' => 'No Store Co',
            'subdomain' => 'no-store-'.uniqid(),
        ]);

        $result = (new WebsiteWorker)->handle($tenant, [
            'inventory' => [['external_id' => 'epos-1', 'name' => 'Widget', 'price' => 10]],
        ]);

        $this->assertSame('rejected', $result['status']);
        $this->assertSame('no_active_nazmart_store_mapping', $result['reason']);
        $this->assertSame($tenant->id, $result['tenant_id']);
        $this->assertNull($result['nazmart_store_id']);
        Http::assertNothingSent();
    }

    public function test_sync_is_rejected_when_store_is_not_active(): void
    {
        $data = $this->makeTenantAndStore([], ['status' => NazmartStoreLink::STATUS_PROVISIONING]);

        $result = (new WebsiteWorker)->handle($data['tenant'], [
            'inventory' => [['external_id' => 'epos-1', 'name' => 'Widget', 'price' => 10]],
        ]);

        $this->assertSame('rejected', $result['status']);
        $this->assertSame('no_active_nazmart_store_mapping', $result['reason']);
        Http::assertNothingSent();
    }

    public function test_inventory_is_published_only_to_the_tenant_own_mapped_store(): void
    {
        $owner = $this->makeTenantAndStore(['tenant' => ['company_name' => 'Owner Co']]);
        $other = $this->makeTenantAndStore(['tenant' => ['company_name' => 'Other Co']]);

        $expectedUrl = 'http://nazmart.test/api/integration/v1/stores/'
            .$owner['storeLink']->nazmart_tenant_id.'/products';

        Http::fake([
            $expectedUrl => Http::response([
                'success' => true,
                'data' => ['product' => [
                    'id' => 9002, 'slug' => 'p',
                    'product_url' => 'https://example.test/p',
                ]],
            ], 201),
        ]);

        $capturedUrl = null;
        $result = (new WebsiteWorker)->handle($owner['tenant'], [
            'inventory' => [['external_id' => 'epos-1', 'name' => 'Widget', 'price' => 10]],
        ]);

        Http::assertSent(function ($request) use (&$capturedUrl) {
            $capturedUrl = $request->url();

            return true;
        });

        $this->assertSame('completed', $result['status']);
        $this->assertSame($owner['tenant']->id, $result['tenant_id']);
        $this->assertSame($owner['storeLink']->effectiveStoreId(), $result['nazmart_store_id']);
        $this->assertSame($owner['storeLink']->nazmart_tenant_id, $result['nazmart_tenant_id']);
        $this->assertSame(1, $result['published']);
        $this->assertSame(0, $result['failed']);

        // Publish request targeted the owner's Nazmart store, not the other tenant's.
        $this->assertStringContainsString('/stores/'.$owner['storeLink']->nazmart_tenant_id.'/products', $capturedUrl);
        $this->assertStringNotContainsString('/stores/'.$other['storeLink']->nazmart_tenant_id.'/products', $capturedUrl);

        // No product link created for the other tenant.
        $this->assertCount(0, NazmartProductLink::where('tenant_id', $other['tenant']->id)->get());

        // The owner's product link records the Nazmart product and external EPOS id.
        $productLink = NazmartProductLink::where('tenant_id', $owner['tenant']->id)->first();
        $this->assertNotNull($productLink);
        $this->assertSame('9002', $productLink->nazmart_product_id);
        $this->assertSame('epos-1', $productLink->payload['external_product_id'] ?? null);
        $this->assertSame(NazmartProductLink::SYNC_SYNCED, $productLink->sync_status);
    }

    public function test_duplicate_products_are_not_republished(): void
    {
        $data = $this->makeTenantAndStore();

        $this->fakeCreateProduct($data['storeLink']->nazmart_tenant_id);

        $first = (new WebsiteWorker)->handle($data['tenant'], [
            'inventory' => [['external_id' => 'epos-dup', 'name' => 'Widget', 'price' => 10]],
        ]);
        $this->assertSame('synced', $first['results'][0]['status']);

        // Second sync of the same EPOS product must not hit Nazmart again.
        Http::fake();
        $second = (new WebsiteWorker)->handle($data['tenant'], [
            'inventory' => [['external_id' => 'epos-dup', 'name' => 'Widget', 'price' => 10]],
        ]);
        $this->assertSame('skipped', $second['results'][0]['status']);
        $this->assertSame('already_synced', $second['results'][0]['reason']);
        Http::assertNothingSent();

        $this->assertCount(1, NazmartProductLink::where('tenant_id', $data['tenant']->id)->get());
    }

    public function test_products_without_external_epos_identifier_are_rejected(): void
    {
        $data = $this->makeTenantAndStore();
        Http::fake();

        $result = (new WebsiteWorker)->handle($data['tenant'], [
            'inventory' => [['name' => 'No External Id', 'price' => 10]],
        ]);

        $this->assertSame('failed', $result['results'][0]['status']);
        $this->assertSame('missing_external_product_id', $result['results'][0]['reason']);
        Http::assertNothingSent();
    }

    public function test_sync_logs_tenant_id_store_id_and_result_for_every_operation(): void
    {
        $data = $this->makeTenantAndStore();
        $this->fakeCreateProduct($data['storeLink']->nazmart_tenant_id);

        Log::spy();
        $result = (new WebsiteWorker)->handle($data['tenant'], [
            'inventory' => [['external_id' => 'epos-log', 'name' => 'Widget', 'price' => 10]],
        ]);

        $this->assertSame('completed', $result['status']);
        $this->assertSame($data['tenant']->id, $result['tenant_id']);

        Log::assertLogged('info', function ($message, $context) use ($data) {
            return $message === '[website-worker] nazmart inventory sync'
                && $context['tenant_id'] === $data['tenant']->id
                && $context['nazmart_store_id'] === $data['storeLink']->effectiveStoreId()
                && $context['nazmart_tenant_id'] === $data['storeLink']->nazmart_tenant_id
                && $context['result'] === 'synced';
        });
    }

    public function test_sync_uses_multi_branch_latest_active_storefront(): void
    {
        $tenant = Tenant::create([
            'company_name' => 'Multi Branch Co',
            'subdomain' => 'multibranch-'.uniqid(),
        ]);
        $user = User::create([
            'name' => 'Multi Merchant',
            'email' => 'multi-'.uniqid().'@example.com',
            'password' => 'secret-password',
            'tenant_id' => $tenant->id,
        ]);

        $older = NazmartStoreLink::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'store_name' => 'Older Branch',
            'nazmart_tenant_id' => 'older-branch',
            'nazmart_store_id' => 'store-older',
            'storefront_url' => 'https://older.web.replenishworld.com.ng',
            'status' => NazmartStoreLink::STATUS_ACTIVE,
            'idempotency_key' => 'store:'.$tenant->id.':older-branch',
        ]);

        $newer = NazmartStoreLink::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'store_name' => 'Newer Branch',
            'nazmart_tenant_id' => 'newer-branch',
            'nazmart_store_id' => 'store-newer',
            'storefront_url' => 'https://newer.web.replenishworld.com.ng',
            'status' => NazmartStoreLink::STATUS_ACTIVE,
            'idempotency_key' => 'store:'.$tenant->id.':newer-branch',
        ]);

        $this->fakeCreateProduct('newer-branch');

        $result = (new WebsiteWorker)->handle($tenant, [
            'inventory' => [['external_id' => 'epos-mb', 'name' => 'Widget', 'price' => 10]],
        ]);

        $this->assertSame('completed', $result['status']);
        $this->assertSame('store-newer', $result['nazmart_store_id']);
        $this->assertSame('newer-branch', $result['nazmart_tenant_id']);
        $this->assertSame(1, $result['published']);
    }
}
