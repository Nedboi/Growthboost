<?php

namespace Tests\Feature;

use App\Jobs\Nazmart\PublishNazmartProductJob;
use App\Models\Nazmart\NazmartProductLink;
use App\Models\Nazmart\NazmartStoreLink;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NazmartProductPostTest extends TestCase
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

    private function makeActiveStoreLink(): NazmartStoreLink
    {
        $tenant = Tenant::create(['company_name' => 'Post Co', 'subdomain' => 'post-co-' . uniqid()]);
        $user = User::create([
            'name' => 'Post Merchant',
            'email' => 'post-' . uniqid() . '@example.com',
            'password' => 'secret-password',
            'tenant_id' => $tenant->id,
        ]);

        return NazmartStoreLink::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'store_name' => 'Post Shop',
            'nazmart_tenant_id' => 'post-shop',
            'status' => NazmartStoreLink::STATUS_ACTIVE,
            'idempotency_key' => 'store:' . $tenant->id . ':post-shop',
        ]);
    }

    public function test_product_post_creates_nazmart_product_and_records_canonical_url(): void
    {
        $storeLink = $this->makeActiveStoreLink();

        $productLink = NazmartProductLink::create([
            'tenant_id' => $storeLink->tenant_id,
            'nazmart_store_link_id' => $storeLink->id,
            'payload' => ['name' => 'Blue Shirt', 'price' => 25.5],
            'sync_status' => NazmartProductLink::SYNC_PENDING,
        ]);

        Http::fake([
            'http://nazmart.test/api/integration/v1/stores/post-shop/products' => Http::response([
                'success' => true,
                'data' => [
                    'product' => [
                        'id' => 91,
                        'name' => 'Blue Shirt',
                        'slug' => 'blue-shirt',
                        'price' => 25.5,
                        'status' => 'published',
                        'product_url' => 'http://post-shop.localhost/product/blue-shirt',
                    ],
                ],
            ], 201),
        ]);

        (new PublishNazmartProductJob($productLink->id))->handle(app(\App\Services\Nazmart\NazmartIntegrationService::class));

        $productLink->refresh();
        $this->assertSame(NazmartProductLink::SYNC_SYNCED, $productLink->sync_status);
        $this->assertSame('91', $productLink->nazmart_product_id);
        $this->assertSame('http://post-shop.localhost/product/blue-shirt', $productLink->product_url);
        $this->assertNotNull($productLink->last_synced_at);
    }

    public function test_product_retry_does_not_duplicate_the_nazmart_product(): void
    {
        $storeLink = $this->makeActiveStoreLink();

        $productLink = NazmartProductLink::create([
            'tenant_id' => $storeLink->tenant_id,
            'nazmart_store_link_id' => $storeLink->id,
            'nazmart_product_id' => '91',
            'payload' => ['name' => 'Blue Shirt', 'price' => 25.5],
            'sync_status' => NazmartProductLink::SYNC_SYNCED,
        ]);

        Http::fake();
        (new PublishNazmartProductJob($productLink->id))->handle(app(\App\Services\Nazmart\NazmartIntegrationService::class));

        Http::assertNothingSent();
    }

    public function test_product_creation_requires_mandatory_fields(): void
    {
        $storeLink = $this->makeActiveStoreLink();

        $productLink = NazmartProductLink::create([
            'tenant_id' => $storeLink->tenant_id,
            'nazmart_store_link_id' => $storeLink->id,
            'payload' => ['name' => '', 'price' => null],
            'sync_status' => NazmartProductLink::SYNC_PENDING,
        ]);

        Http::fake();
        (new PublishNazmartProductJob($productLink->id))->handle(app(\App\Services\Nazmart\NazmartIntegrationService::class));

        Http::assertNothingSent();

        $productLink->refresh();
        $this->assertSame(NazmartProductLink::SYNC_FAILED, $productLink->sync_status);
        $this->assertSame('missing_required_fields', $productLink->last_error);
    }

    public function test_product_creation_blocked_without_active_store(): void
    {
        $storeLink = $this->makeActiveStoreLink();
        $storeLink->update(['status' => NazmartStoreLink::STATUS_PROVISIONING]);

        $productLink = NazmartProductLink::create([
            'tenant_id' => $storeLink->tenant_id,
            'nazmart_store_link_id' => $storeLink->id,
            'payload' => ['name' => 'Blue Shirt', 'price' => 25.5],
            'sync_status' => NazmartProductLink::SYNC_PENDING,
        ]);

        Http::fake();
        (new PublishNazmartProductJob($productLink->id))->handle(app(\App\Services\Nazmart\NazmartIntegrationService::class));

        Http::assertNothingSent();

        $productLink->refresh();
        $this->assertSame(NazmartProductLink::SYNC_FAILED, $productLink->sync_status);
        $this->assertSame('store_not_active', $productLink->last_error);
    }

    public function test_product_creation_sends_post_image_url_when_present(): void
    {
        $storeLink = $this->makeActiveStoreLink();

        $productLink = NazmartProductLink::create([
            'tenant_id' => $storeLink->tenant_id,
            'nazmart_store_link_id' => $storeLink->id,
            'payload' => [
                'name' => 'Blue Shirt',
                'price' => 25.5,
                'image_url' => 'http://cdn.example.com/posts/blue-shirt.jpg',
            ],
            'sync_status' => NazmartProductLink::SYNC_PENDING,
        ]);

        $capturedBody = null;
        Http::fake(function ($request) use (&$capturedBody) {
            $capturedBody = json_decode($request->body(), true);

            return Http::response([
                'success' => true,
                'data' => ['product' => ['id' => 95, 'slug' => 'blue-shirt', 'product_url' => 'http://post-shop.localhost/product/blue-shirt']],
            ], 201);
        });

        (new PublishNazmartProductJob($productLink->id))->handle(app(\App\Services\Nazmart\NazmartIntegrationService::class));

        $this->assertNotNull($capturedBody);
        $this->assertSame('http://cdn.example.com/posts/blue-shirt.jpg', $capturedBody['image_url'] ?? null);
    }

    public function test_channel_statuses_record_per_channel_results_and_merge(): void
    {
        $storeLink = $this->makeActiveStoreLink();

        $productLink = NazmartProductLink::create([
            'tenant_id' => $storeLink->tenant_id,
            'nazmart_store_link_id' => $storeLink->id,
            'payload' => ['name' => 'Blue Shirt', 'price' => 25.5, 'social_post_ids' => [11, 12]],
            'social_post_id' => 11,
            'sync_status' => NazmartProductLink::SYNC_SYNCED,
            'nazmart_product_id' => '91',
        ]);

        $productLink->recordChannelStatus('instagram:4', 'published', null, 'https://ig/p/1');
        $productLink->recordChannelStatus('facebook:7', 'failed');

        $productLink->refresh();
        $statuses = $productLink->channel_statuses;

        $this->assertSame('published', $statuses['instagram:4']['status']);
        $this->assertSame('https://ig/p/1', $statuses['instagram:4']['url']);
        $this->assertSame('failed', $statuses['facebook:7']['status']);
        $this->assertArrayNotHasKey('url', $statuses['facebook:7']);

        // Re-recording the same channel overwrites (idempotent merge).
        $productLink->recordChannelStatus('facebook:7', 'published', null, 'https://fb/p/2');
        $productLink->refresh();
        $this->assertSame('published', $productLink->channel_statuses['facebook:7']['status']);

        // All associated post ids (first + multi-channel set) are resolved.
        $this->assertSame([11, 12], $productLink->associatedPostIds());
    }
}
