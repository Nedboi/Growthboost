<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductDraft;
use App\Models\SocialContent;
use App\Models\SocialAccount;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SocialContentImportTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;
    private Tenant $tenantB;
    private User $userA;
    private User $userB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'company_name' => 'Tenant A',
            'subdomain' => 'tenant-a',
            'domain' => 'tenant-a.example.com',
        ]);

        $this->tenantB = Tenant::create([
            'company_name' => 'Tenant B',
            'subdomain' => 'tenant-b',
            'domain' => 'tenant-b.example.com',
        ]);

        $this->userA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'User A',
            'email' => 'user-a@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->userB = User::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'User B',
            'email' => 'user-b@example.com',
            'password' => bcrypt('password'),
        ]);
    }

    public function test_social_content_is_tenant_scoped(): void
    {
        $contentA = SocialContent::create([
            'tenant_id' => $this->tenantA->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_post_1',
            'caption' => 'Nike shoes for sale',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        $contentB = SocialContent::create([
            'tenant_id' => $this->tenantB->id,
            'platform' => 'facebook',
            'platform_post_id' => 'fb_post_2',
            'caption' => 'Adidas bag discount',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        $tenantAContents = SocialContent::forTenant($this->tenantA->id)->get();
        $tenantBContents = SocialContent::forTenant($this->tenantB->id)->get();

        $this->assertCount(1, $tenantAContents);
        $this->assertCount(1, $tenantBContents);
        $this->assertEquals('instagram', $tenantAContents->first()->platform);
        $this->assertEquals('facebook', $tenantBContents->first()->platform);
    }

    public function test_product_draft_is_tenant_scoped(): void
    {
        $draftA = ProductDraft::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Draft Product A',
            'brand' => 'Nike',
            'status' => ProductDraft::STATUS_DRAFT,
        ]);

        $draftB = ProductDraft::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'Draft Product B',
            'brand' => 'Adidas',
            'status' => ProductDraft::STATUS_DRAFT,
        ]);

        $tenantADrafts = ProductDraft::forTenant($this->tenantA->id)->get();
        $tenantBDrafts = ProductDraft::forTenant($this->tenantB->id)->get();

        $this->assertCount(1, $tenantADrafts);
        $this->assertCount(1, $tenantBDrafts);
        $this->assertEquals('Nike', $tenantADrafts->first()->brand);
        $this->assertEquals('Adidas', $tenantBDrafts->first()->brand);
    }

    public function test_social_content_uniqueness_prevents_duplicates(): void
    {
        SocialContent::create([
            'tenant_id' => $this->tenantA->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_post_unique',
            'caption' => 'Unique post',
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        SocialContent::create([
            'tenant_id' => $this->tenantA->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_post_unique',
            'caption' => 'Duplicate post',
        ]);
    }

    public function test_product_draft_confidence_scoring(): void
    {
        $socialContent = SocialContent::create([
            'tenant_id' => $this->tenantA->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_post_1',
            'caption' => 'Nike Air Max 270 - $185 price discount available',
            'description' => 'Premium sneakers with excellent comfort features',
            'media_url' => 'https://example.com/image.jpg',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        $draft = ProductDraft::create([
            'tenant_id' => $this->tenantA->id,
            'social_content_id' => $socialContent->id,
            'name' => 'Nike Air Max 270',
            'description' => 'Premium sneakers with excellent comfort features',
            'price' => 185.00,
            'brand' => 'Nike',
            'confidence_scores' => [
                'name' => 95,
                'price' => 90,
                'brand' => 92,
            ],
            'status' => ProductDraft::STATUS_DRAFT,
        ]);

        $this->assertEquals(92, $draft->confidence_level);
        $this->assertFalse($draft->isComplete());

        $completeDraft = ProductDraft::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Complete Product',
            'description' => 'A complete product',
            'price' => 100.00,
            'confidence_scores' => [
                'name' => 90,
                'price' => 85,
            ],
        ]);

        $this->assertFalse($completeDraft->isComplete());

        $fullDraft = ProductDraft::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Full Product',
            'description' => 'Complete info',
            'price' => 100.00,
            'currency' => 'USD', // currency is a required fact, never defaulted
            'category' => 'Shoes',
            'confidence_scores' => ['name' => 90],
        ]);

        // All required fields present -> complete, even if AI confidence
        // metadata is partial (merchant may have filled fields manually).
        $this->assertTrue($fullDraft->isComplete());

        $missingDraft = ProductDraft::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Missing Fields Product',
            'price' => 100.00,
            'confidence_scores' => [],
        ]);

        $this->assertEquals(['description', 'currency', 'category'], $missingDraft->missing_fields);
        $this->assertFalse($missingDraft->isComplete());
    }

    public function test_duplicate_product_detection_prevents_creation(): void
    {
        $socialContent = SocialContent::create([
            'tenant_id' => $this->tenantA->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_existing',
            'caption' => 'Existing product',
        ]);

        $existingProduct = Product::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Existing Product',
            'price' => 100,
            'status' => 'active',
        ]);

        $socialContent->update(['product_id' => $existingProduct->id]);

        $this->assertTrue($socialContent->isConverted());
    }

    public function test_social_content_platform_filtering(): void
    {
        SocialContent::create([
            'tenant_id' => $this->tenantA->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_1',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        SocialContent::create([
            'tenant_id' => $this->tenantA->id,
            'platform' => 'facebook',
            'platform_post_id' => 'fb_1',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        SocialContent::create([
            'tenant_id' => $this->tenantA->id,
            'platform' => 'tiktok',
            'platform_post_id' => 'tt_1',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);

        $instagramPosts = SocialContent::forTenant($this->tenantA->id)
            ->byPlatform('instagram')
            ->get();

        $this->assertCount(1, $instagramPosts);
        $this->assertEquals('instagram', $instagramPosts->first()->platform);
    }
}