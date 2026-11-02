<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductDraft;
use App\Models\SocialContent;
use App\Services\SocialImport\DuplicateDetectionService;
use App\Services\SocialImport\SocialImportService;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SocialProductDuplicateDetectionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private DuplicateDetectionService $detector;
    private SocialImportService $importService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'company_name' => 'Dup Test Co',
            'subdomain' => 'dup-test',
            'domain' => 'dup-test.example.com',
        ]);

        $this->detector = app(DuplicateDetectionService::class);
        $this->importService = app(SocialImportService::class);
    }

    private function makeContent(array $overrides = []): SocialContent
    {
        return SocialContent::create(array_merge([
            'tenant_id' => $this->tenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_' . uniqid(),
            'caption' => 'Nike Air Max 270 sneakers now available',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ], $overrides));
    }

    public function test_detects_existing_source_mapping_as_duplicate(): void
    {
        $product = Product::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Nike Air Max 270',
            'price' => 185,
            'status' => 'active',
        ]);

        $content = $this->makeContent();
        $content->update(['product_id' => $product->id, 'sync_status' => SocialContent::STATUS_CONVERTED]);

        $result = $this->detector->check($content);

        $this->assertTrue($result['has_duplicates']);
        $this->assertTrue($result['matches']->contains(fn ($m) => $m['type'] === 'source_mapping'));
    }

    public function test_detects_existing_draft_for_same_post(): void
    {
        $content = $this->makeContent();

        ProductDraft::create([
            'tenant_id' => $this->tenant->id,
            'social_content_id' => $content->id,
            'name' => 'Nike Air Max 270',
            'status' => ProductDraft::STATUS_DRAFT,
        ]);

        $result = $this->detector->check($content);

        $this->assertTrue($result['has_duplicates']);
        $this->assertTrue($result['matches']->contains(fn ($m) => $m['type'] === 'draft_exists'));
    }

    public function test_detects_similar_product_by_caption(): void
    {
        Product::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Nike Air Max 270 Sneakers',
            'price' => 185,
            'status' => 'active',
        ]);

        $content = $this->makeContent();

        $result = $this->detector->check($content);

        $this->assertTrue($result['has_duplicates']);
        $this->assertTrue($result['matches']->contains(fn ($m) => $m['type'] === 'similar_product'));
    }

    public function test_no_duplicates_for_unique_post(): void
    {
        Product::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Completely Different Widget XYZ',
            'price' => 10,
            'status' => 'active',
        ]);

        $content = $this->makeContent();

        $result = $this->detector->check($content);

        $this->assertFalse($result['has_duplicates']);
    }

    public function test_convert_to_draft_returns_duplicate_response_without_creating(): void
    {
        $content = $this->makeContent();

        ProductDraft::create([
            'tenant_id' => $this->tenant->id,
            'social_content_id' => $content->id,
            'name' => 'Existing Draft',
            'status' => ProductDraft::STATUS_DRAFT,
        ]);

        $outcome = $this->importService->convertToDraft($this->tenant, $content, force: false);

        $this->assertEquals('duplicate', $outcome['status']);
        $this->assertStringContainsString('Possible existing product found', $outcome['message']);
        // No new draft was created.
        $this->assertEquals(1, ProductDraft::where('social_content_id', $content->id)->count());
    }

    public function test_force_bypasses_duplicate_warning(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        $content = $this->makeContent();

        ProductDraft::create([
            'tenant_id' => $this->tenant->id,
            'social_content_id' => $content->id,
            'name' => 'Existing Draft',
            'status' => ProductDraft::STATUS_REJECTED, // rejected drafts don't block
        ]);

        $outcome = $this->importService->convertToDraft($this->tenant, $content, force: true);

        $this->assertEquals('success', $outcome['status']);
    }

    public function test_import_record_marked_duplicate_status(): void
    {
        \App\Models\SocialProductImport::create([
            'tenant_id' => $this->tenant->id,
            'status' => \App\Models\SocialProductImport::STATUS_DUPLICATE,
        ]);

        $stats = $this->importService->getStats($this->tenant->id);

        $this->assertGreaterThanOrEqual(1, $stats['duplicates']);
    }
}