<?php

namespace Tests\Feature;

use App\Events\AI\ProductCreatedFromSocial;
use App\Models\ConnectedWebsite;
use App\Models\Product;
use App\Models\ProductDraft;
use App\Models\SocialContent;
use App\Models\SocialProductImport;
use App\Models\Tenant;
use App\Workers\AI\SocialProductPublishWorker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SocialProductPublishingTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'company_name' => 'Publish Test Co',
            'subdomain' => 'publish-test',
            'domain' => 'publish-test.example.com',
        ]);
    }

    private function makeCompleteDraft(): array
    {
        $content = SocialContent::create([
            'tenant_id' => $this->tenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_pub_' . uniqid(),
            'caption' => 'Nike Air Max 270 — $185',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        $draft = ProductDraft::create([
            'tenant_id' => $this->tenant->id,
            'social_content_id' => $content->id,
            'name' => 'Nike Air Max 270',
            'description' => 'Premium running sneakers built for comfort.',
            'category' => 'sneakers',
            'brand' => 'Nike',
            'price' => 185.00,
            'regular_price' => 185.00,
            'currency' => 'USD',
            'images' => ['https://example.com/shoe.jpg'],
            'status' => ProductDraft::STATUS_APPROVED,
        ]);

        return [$content, $draft];
    }

    private function connectNazmart(): ConnectedWebsite
    {
        return ConnectedWebsite::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Test Nazmart Store',
            'website_url' => 'https://store.example.com',
            'connector_type' => 'nazmart',
            'api_credentials' => ['api_key' => 'test-key', 'merchant_id' => 'm-1'],
            'status' => 'connected',
        ]);
    }

    private function runPublish(ProductDraft $draft): array
    {
        $worker = app(SocialProductPublishWorker::class);

        $event = new \App\Events\AI\WorkerEvent($this->tenant, 'social-publish-worker', [
            'product_draft_id' => (string) $draft->id,
            'social_content_id' => (string) $draft->social_content_id,
        ]);

        return $worker->handle($event);
    }

    public function test_publishes_product_through_nazmart_and_stores_url(): void
    {
        Http::fake([
            'store.example.com/api/v1/products' => Http::response([
                'data' => ['id' => 4242, 'url' => 'https://store.example.com/product/nike-air-max-270'],
            ], 201),
        ]);

        $this->connectNazmart();
        [$content, $draft] = $this->makeCompleteDraft();

        Event::fake([ProductCreatedFromSocial::class]);

        $result = $this->runPublish($draft);

        $this->assertEquals('success', $result['status']);
        $this->assertEquals('https://store.example.com/product/nike-air-max-270', $result['product_url']);

        // Local product record created.
        $product = Product::where('tenant_id', $this->tenant->id)->first();
        $this->assertNotNull($product);
        $this->assertEquals('4242', (string) $product->external_id);
        $this->assertEquals('nazmart', $product->external_source);

        // Canonical mapping with product URL.
        $import = SocialProductImport::where('social_content_id', $content->id)->first();
        $this->assertNotNull($import);
        $this->assertEquals(SocialProductImport::STATUS_PUBLISHED, $import->status);
        $this->assertEquals('https://store.example.com/product/nike-air-max-270', $import->product_url);
        $this->assertEquals('nazmart', $import->commerce_platform);
        $this->assertEquals('4242', (string) $import->commerce_product_id);

        // Social content marked converted/published.
        $content->refresh();
        $this->assertTrue($content->isConverted());
        $this->assertEquals(SocialContent::CONVERSION_PUBLISHED, $content->conversion_status);

        // SLE event fired.
        Event::assertDispatched(ProductCreatedFromSocial::class);

        // Draft approved.
        $this->assertEquals(ProductDraft::STATUS_APPROVED, $draft->fresh()->status);
    }

    public function test_blocks_publishing_when_required_fields_missing(): void
    {
        $this->connectNazmart();

        $content = SocialContent::create([
            'tenant_id' => $this->tenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_block_' . uniqid(),
            'caption' => 'Nice shoes',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        $draft = ProductDraft::create([
            'tenant_id' => $this->tenant->id,
            'social_content_id' => $content->id,
            'name' => 'Shoes Without Price',
            'description' => 'desc',
            'category' => 'shoes',
            'price' => null,
            'status' => ProductDraft::STATUS_APPROVED,
        ]);

        $result = $this->runPublish($draft);

        $this->assertEquals('blocked', $result['status']);
        $this->assertContains('price', $result['missing_fields']);
        $this->assertEquals(0, Product::count());
        $this->assertEquals(0, SocialProductImport::where('status', SocialProductImport::STATUS_PUBLISHED)->count());
    }

    public function test_fails_gracefully_without_commerce_provider(): void
    {
        [, $draft] = $this->makeCompleteDraft();

        $result = $this->runPublish($draft);

        $this->assertEquals('error', $result['status']);
        $this->assertStringContainsString('No commerce provider', $result['message']);

        $import = SocialProductImport::where('product_draft_id', $draft->id)->first();
        $this->assertNotNull($import);
        $this->assertEquals(SocialProductImport::STATUS_FAILED, $import->status);
    }

    public function test_records_failure_when_commerce_api_errors(): void
    {
        Http::fake([
            'store.example.com/api/v1/products' => Http::response(['message' => 'Server error'], 500),
        ]);

        $this->connectNazmart();
        [, $draft] = $this->makeCompleteDraft();

        $result = $this->runPublish($draft);

        $this->assertEquals('error', $result['status']);
        $this->assertEquals(0, Product::count());

        $import = SocialProductImport::where('product_draft_id', $draft->id)->first();
        $this->assertEquals(SocialProductImport::STATUS_FAILED, $import->status);
    }

    public function test_tenant_isolation_on_draft_lookup(): void
    {
        $otherTenant = Tenant::create([
            'company_name' => 'Other Publish Co',
            'subdomain' => 'other-publish',
            'domain' => 'other-publish.example.com',
        ]);

        $content = SocialContent::create([
            'tenant_id' => $otherTenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_iso_' . uniqid(),
            'caption' => 'x',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        $draft = ProductDraft::create([
            'tenant_id' => $otherTenant->id,
            'social_content_id' => $content->id,
            'name' => 'Foreign Draft',
            'description' => 'd',
            'category' => 'c',
            'price' => 10,
            'status' => ProductDraft::STATUS_APPROVED,
        ]);

        $worker = app(SocialProductPublishWorker::class);
        $event = new \App\Events\AI\WorkerEvent($this->tenant, 'social-publish-worker', [
            'product_draft_id' => (string) $draft->id,
        ]);

        $result = $worker->handle($event);

        // Draft belongs to another tenant — must not be found or published.
        $this->assertEquals('error', $result['status']);
        $this->assertEquals(0, Product::where('tenant_id', $this->tenant->id)->count());
    }
}