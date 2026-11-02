<?php

namespace Tests\Feature;

use App\Models\ConnectedWebsite;
use App\Models\MerchantPreferences;
use App\Models\Product;
use App\Models\ProductDraft;
use App\Models\ProductSocialSource;
use App\Models\SocialContent;
use App\Models\SocialProductImport;
use App\Models\Tenant;
use App\Workers\AI\SocialProductExtractionWorker;
use App\Workers\AI\SocialProductPublishWorker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use App\Jobs\SocialProductPublishJob;
use Tests\TestCase;

/**
 * SocialToProductConversionTest
 *
 * Covers the Social Media -> Product conversion contract:
 *  - AI extracts only what is present/reliably inferable (never invents
 *    price/stock/SKU/variant/brand/availability); unknowns stay null or are
 *    flagged "Needs confirmation" (missing_fields).
 *  - Merchant reviews the draft before publication unless their explicit
 *    automation settings permit auto-publication.
 *  - Publication goes through the existing Nazmart-first commerce path
 *    (no second product-creation system), optional 6amMart mirror.
 *  - product_social_sources records (product_id, social_media_item_id,
 *    tenant_id, platform, external_media_id) so GrowthBoost can answer
 *    "which social post created this product?" tenant-scoped.
 */
class SocialToProductConversionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'company_name' => 'Conversion Test Co',
            'subdomain' => 'conversion-test',
            'domain' => 'conversion-test.example.com',
        ]);
    }

    private function makeContent(array $overrides = []): SocialContent
    {
        return SocialContent::create(array_merge([
            'tenant_id' => $this->tenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_conv_' . uniqid(),
            'caption' => 'Nike Air Max 270 Sneakers — $185.00. Color: Black. Size 42',
            'description' => 'Premium running sneakers with excellent comfort.',
            'media_url' => 'https://example.com/shoe.jpg',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ], $overrides));
    }

    private function runExtraction(SocialContent $content): array
    {
        $worker = app(SocialProductExtractionWorker::class);

        $event = new \App\Events\AI\SocialProductExtractionRequested(
            $this->tenant,
            (string) $content->id,
            $content->platform,
            ['id' => $content->platform_post_id, 'caption' => $content->caption]
        );

        return $worker->handle($event);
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

    public function test_extraction_never_invents_facts(): void
    {
        $content = $this->makeContent([
            'caption' => 'Check out our beautiful new summer collection, handmade with love!',
            'description' => null,
            'media_url' => null,
        ]);

        $result = $this->runExtraction($content);

        $this->assertEquals('success', $result['status']);

        $draft = ProductDraft::where('social_content_id', $content->id)->first();
        $this->assertNotNull($draft);

        // Forbidden inventions stay null.
        $this->assertNull($draft->price);
        $this->assertNull($draft->currency);
        $this->assertNull($draft->brand);
        $this->assertNull($draft->sku);
        $this->assertNull($draft->stock);
        $this->assertNull($draft->video); // image post: no video to carry
        $this->assertEmpty($draft->variants);

        // ... and are flagged "Needs confirmation" via missing_fields.
        $this->assertContains('price', $draft->missing_fields);
        $this->assertContains('currency', $draft->missing_fields);
        $this->assertContains('category', $draft->missing_fields);

        // Field states: missing, not invented.
        $states = $draft->field_states;
        $this->assertEquals('missing', $states['price']['state']);
        $this->assertEquals('missing', $states['sku']['state']);
        $this->assertEquals('missing', $states['stock']['state']);
    }

    public function test_video_field_carried_only_for_video_posts(): void
    {
        $content = $this->makeContent([
            'post_type' => 'video',
            'caption' => 'Nike Air Max 270 — $185. Video tour inside.',
            'media_url' => 'https://example.com/clip.mp4',
        ]);

        $this->runExtraction($content);

        $draft = ProductDraft::where('social_content_id', $content->id)->first();
        $this->assertNotNull($draft);
        $this->assertEquals('https://example.com/clip.mp4', $draft->video);
    }

    public function test_variants_built_only_from_detected_facets(): void
    {
        $content = $this->makeContent([
            'caption' => 'Summer dress restocked! Sizes: S, M, L. $49.99',
        ]);

        $this->runExtraction($content);

        $draft = ProductDraft::where('social_content_id', $content->id)->first();
        $this->assertNotNull($draft);

        $this->assertEquals(['S', 'M', 'L'], array_values($draft->sizes ?? []));
        $this->assertNotEmpty($draft->variants);
        foreach ((array) $draft->variants as $variant) {
            $this->assertArrayHasKey('size', $variant);
            $this->assertTrue($variant['inferred']);
            $this->assertNull($variant['sku']);
            $this->assertNull($variant['stock']);
            $this->assertNull($variant['price']);
        }
    }

    public function test_bare_numbers_never_become_sizes(): void
    {
        $content = $this->makeContent([
            'caption' => 'Nike Air Max 270 Sneakers — $185.00, limited 2024 drop',
        ]);

        $this->runExtraction($content);

        $draft = ProductDraft::where('social_content_id', $content->id)->first();
        $this->assertNotNull($draft);
        // "270", "185", "2024" are model number / price / year — not sizes.
        $this->assertEmpty($draft->sizes ?? []);
        $this->assertEmpty($draft->variants ?? []);
    }

    public function test_publish_writes_provenance_row(): void
    {
        Http::fake([
            'store.example.com/api/v1/products' => Http::response([
                'data' => ['id' => 9001, 'url' => 'https://store.example.com/product/x'],
            ], 201),
        ]);

        $this->connectNazmart();

        $content = $this->makeContent(['platform_post_id' => 'ig_prov_' . uniqid()]);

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

        Event::fake([\App\Events\AI\ProductCreatedFromSocial::class]);

        $result = $this->runPublish($draft);
        $this->assertEquals('success', $result['status']);

        $product = \App\Models\Product::where('tenant_id', $this->tenant->id)->first();
        $this->assertNotNull($product);
        // Unknown availability stayed NULL on the product (never 0/false).
        $this->assertNull($product->stock);
        $this->assertNull($product->in_stock);

        // Spec-shaped provenance row.
        $source = ProductSocialSource::forTenant($this->tenant->id)
            ->forProduct($product->id)
            ->first();
        $this->assertNotNull($source);
        $this->assertEquals($content->id, (int) $source->social_media_item_id);
        $this->assertEquals('instagram', $source->platform);
        $this->assertEquals($content->platform_post_id, $source->external_media_id);

        // "Which post created this product?" — exact spec columns.
        $row = ProductSocialSource::sourcesForProduct($this->tenant->id, $product->id)->first();
        $this->assertNotNull($row);
        $this->assertEquals($product->id, (int) $row->product_id);
        $this->assertEquals($content->id, (int) $row->social_media_item_id);
        $this->assertEquals($this->tenant->id, (int) $row->tenant_id);
        $this->assertEquals('instagram', $row->platform);
        $this->assertEquals($content->platform_post_id, $row->external_media_id);
    }

    public function test_provenance_is_tenant_scoped(): void
    {
        Http::fake([
            'store.example.com/api/v1/products' => Http::response([
                'data' => ['id' => 9002, 'url' => 'https://store.example.com/product/y'],
            ], 201),
        ]);

        $this->connectNazmart();
        $content = $this->makeContent(['platform_post_id' => 'ig_tiso_' . uniqid()]);

        $draft = ProductDraft::create([
            'tenant_id' => $this->tenant->id,
            'social_content_id' => $content->id,
            'name' => 'Tenant Scoped Shoe',
            'description' => 'd',
            'category' => 'sneakers',
            'price' => 10,
            'currency' => 'USD',
            'status' => ProductDraft::STATUS_APPROVED,
        ]);

        Event::fake([\App\Events\AI\ProductCreatedFromSocial::class]);
        $result = $this->runPublish($draft);
        $this->assertEquals('success', $result['status']);

        $product = \App\Models\Product::where('tenant_id', $this->tenant->id)->first();

        // Another tenant sees nothing.
        $other = Tenant::create([
            'company_name' => 'Other Co',
            'subdomain' => 'other-conv',
            'domain' => 'other-conv.example.com',
        ]);
        $this->assertCount(0, ProductSocialSource::sourcesForProduct($other->id, $product->id));
        $this->assertCount(1, ProductSocialSource::sourcesForProduct($this->tenant->id, $product->id));
    }

    public function test_no_autopublish_by_default(): void
    {
        // Real flow: SocialImportService::queueExtraction creates a QUEUED
        // import row before the extraction worker runs.
        Queue::fake();
        $content = $this->makeContent();
        SocialProductImport::create([
            'tenant_id' => $this->tenant->id,
            'social_content_id' => $content->id,
            'status' => SocialProductImport::STATUS_QUEUED,
        ]);

        $result = $this->runExtraction($content);
        $this->assertEquals('success', $result['status']);

        $draft = ProductDraft::where('social_content_id', $content->id)->first();
        $this->assertNotNull($draft);
        $this->assertEquals(ProductDraft::STATUS_DRAFT, $draft->status);

        // No prefs -> the import row must NOT be promoted to processing,
        // and no publish job may be queued.
        $this->assertEquals(
            0,
            SocialProductImport::where('social_content_id', $content->id)
                ->where('status', SocialProductImport::STATUS_PROCESSING)
                ->count()
        );
        Queue::assertNotPushed(SocialProductPublishJob::class);
    }

    public function test_autopublish_only_with_explicit_opt_in_and_complete_draft(): void
    {
        // QUEUE_CONNECTION=sync in tests; fake the queue so the publish job
        // does not execute inline (and so we can assert the dispatch).
        Queue::fake();

        MerchantPreferences::create([
            'tenant_id' => $this->tenant->id,
            'branding_style' => 'modern',
            'tone_of_voice' => 'friendly',
            'preferred_platforms' => ['instagram'],
            'content_frequency' => ['daily'],
            'emoji_preference' => 'moderate',
            'hashtag_preference' => 'moderate',
            'cta_preference' => 'shop_now',
            'auto_publish_enabled' => true,
            'auto_publish_delay_hours' => 1,
        ]);

        // Complete + detected draft -> auto-publish queued.
        $content = $this->makeContent(['platform_post_id' => 'ig_auto_' . uniqid()]);
        $import = SocialProductImport::create([
            'tenant_id' => $this->tenant->id,
            'social_content_id' => $content->id,
            'status' => SocialProductImport::STATUS_QUEUED,
        ]);
        $this->runExtraction($content);

        $import->refresh();
        $this->assertEquals(SocialProductImport::STATUS_PROCESSING, $import->status);
        Queue::assertPushed(SocialProductPublishJob::class, 1);

        // Incomplete draft -> stays in review even with opt-in.
        $thin = $this->makeContent([
            'platform_post_id' => 'ig_thin_' . uniqid(),
            'caption' => 'Lovely handmade things, come take a look!',
            'description' => null,
        ]);
        $thinImport = SocialProductImport::create([
            'tenant_id' => $this->tenant->id,
            'social_content_id' => $thin->id,
            'status' => SocialProductImport::STATUS_QUEUED,
        ]);
        $this->runExtraction($thin);

        $thinImport->refresh();
        $this->assertEquals(SocialProductImport::STATUS_READY_FOR_REVIEW, $thinImport->status);
    }
}