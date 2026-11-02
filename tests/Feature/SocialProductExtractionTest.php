<?php

namespace Tests\Feature;

use App\Events\AI\SocialProductExtractionRequested;
use App\Models\ProductDraft;
use App\Models\SocialContent;
use App\Models\Tenant;
use App\Workers\AI\SocialProductExtractionWorker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SocialProductExtractionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'company_name' => 'Extract Test Co',
            'subdomain' => 'extract-test',
            'domain' => 'extract-test.example.com',
        ]);
    }

    private function runExtraction(SocialContent $content): array
    {
        $worker = app(SocialProductExtractionWorker::class);

        $event = new SocialProductExtractionRequested(
            $this->tenant,
            (string) $content->id,
            $content->platform,
            ['id' => $content->platform_post_id, 'caption' => $content->caption]
        );

        return $worker->handle($event);
    }

    public function test_extracts_product_data_from_caption(): void
    {
        $content = SocialContent::create([
            'tenant_id' => $this->tenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_full_' . uniqid(),
            'caption' => 'Nike Air Max 270 Sneakers — $185.00. Built for comfort and everyday runs. Color: Black. Size 42',
            'description' => 'Premium running sneakers with excellent comfort.',
            'media_url' => 'https://example.com/shoe.jpg',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        $result = $this->runExtraction($content);

        $this->assertEquals('success', $result['status']);

        $draft = ProductDraft::where('social_content_id', $content->id)->first();
        $this->assertNotNull($draft);
        $this->assertNotNull($draft->name);
        $this->assertEquals(185.0, (float) $draft->price);
        $this->assertEquals('USD', $draft->currency);
        $this->assertEquals('Nike', $draft->brand);
        $this->assertNotEmpty($draft->description);
        $this->assertNotEmpty($draft->seo_title);
        $this->assertNotEmpty($draft->seo_description);
        $this->assertStringContainsString('Instagram', $draft->ai_explanation);
        $this->assertEquals(ProductDraft::STATUS_DRAFT, $draft->status);
    }

    public function test_missing_price_stays_null(): void
    {
        $content = SocialContent::create([
            'tenant_id' => $this->tenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_noprice_' . uniqid(),
            'caption' => 'Check out these amazing handmade leather bags from our new collection!',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        $this->runExtraction($content);

        $draft = ProductDraft::where('social_content_id', $content->id)->first();

        $this->assertNotNull($draft);
        // AI MUST NOT invent missing factual information.
        $this->assertNull($draft->price);
        $this->assertContains('price', $draft->missing_fields);
    }

    public function test_missing_sku_stays_null_and_sizes_empty(): void
    {
        $content = SocialContent::create([
            'tenant_id' => $this->tenant->id,
            'platform' => 'tiktok',
            'platform_post_id' => 'tt_nosku_' . uniqid(),
            'caption' => 'New arrivals in store today — come see our beautiful summer dresses!',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        $this->runExtraction($content);

        $draft = ProductDraft::where('social_content_id', $content->id)->first();

        $this->assertNotNull($draft);
        $this->assertNull($draft->sku);
        $this->assertEquals([], $draft->sizes ?? []);
    }

    public function test_confidence_scores_are_generated(): void
    {
        $content = SocialContent::create([
            'tenant_id' => $this->tenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_conf_' . uniqid(),
            'caption' => 'Nike Air Max 270 Sneakers — $185.00 available now',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        $this->runExtraction($content);

        $draft = ProductDraft::where('social_content_id', $content->id)->first();

        $this->assertNotNull($draft->confidence_scores);
        $this->assertArrayHasKey('name', $draft->confidence_scores);
        $this->assertGreaterThan(0, $draft->confidence_scores['name']);
        $this->assertGreaterThan(0, $draft->confidence_scores['price']);
        $this->assertGreaterThan(0, $draft->confidence_scores['brand']);
    }

    public function test_field_states_classify_detected_inferred_missing(): void
    {
        $content = SocialContent::create([
            'tenant_id' => $this->tenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_states_' . uniqid(),
            'caption' => 'Nike Air Max 270 Sneakers — $185.00',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        $this->runExtraction($content);

        $draft = ProductDraft::where('social_content_id', $content->id)->first();
        $states = $draft->field_states;

        $this->assertEquals('detected', $states['brand']['state']);   // 95
        $this->assertEquals('detected', $states['price']['state']);  // 85
        $this->assertEquals('missing', $states['sku']['state']);     // absent
    }

    public function test_extraction_sets_ready_for_review_status(): void
    {
        $content = SocialContent::create([
            'tenant_id' => $this->tenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_status_' . uniqid(),
            'caption' => 'Nike Air Max 270 — $185',
            'sync_status' => SocialContent::STATUS_SYNCED,
            'conversion_status' => SocialContent::CONVERSION_PROCESSING,
        ]);

        \App\Models\SocialProductImport::create([
            'tenant_id' => $this->tenant->id,
            'social_content_id' => $content->id,
            'status' => \App\Models\SocialProductImport::STATUS_PROCESSING,
        ]);

        $this->runExtraction($content);

        $content->refresh();

        $this->assertEquals(SocialContent::CONVERSION_READY_FOR_REVIEW, $content->conversion_status);

        $import = \App\Models\SocialProductImport::where('social_content_id', $content->id)->first();
        $this->assertEquals(\App\Models\SocialProductImport::STATUS_READY_FOR_REVIEW, $import->status);
    }

    public function test_extraction_is_tenant_scoped(): void
    {
        $otherTenant = Tenant::create([
            'company_name' => 'Other Co',
            'subdomain' => 'other-co',
            'domain' => 'other.example.com',
        ]);

        $content = SocialContent::create([
            'tenant_id' => $otherTenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_other_' . uniqid(),
            'caption' => 'Nike Air Max 270 — $185',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        $result = $this->runExtraction($content);

        // The worker must refuse content belonging to another tenant.
        $this->assertEquals('error', $result['status']);
        $this->assertEquals(0, ProductDraft::where('tenant_id', $this->tenant->id)->count());
    }

    public function test_refuses_already_converted_content(): void
    {
        $product = \App\Models\Product::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Existing Product',
            'price' => 100,
            'status' => 'active',
        ]);

        $content = SocialContent::create([
            'tenant_id' => $this->tenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_conv_' . uniqid(),
            'caption' => 'Nike Air Max 270 — $185',
            'sync_status' => SocialContent::STATUS_CONVERTED,
            'product_id' => $product->id,
        ]);

        $result = $this->runExtraction($content);

        $this->assertEquals('error', $result['status']);
    }
}