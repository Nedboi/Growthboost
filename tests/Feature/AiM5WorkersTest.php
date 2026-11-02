<?php

namespace Tests\Feature;

use App\Events\AI\GenericAiEvent;
use App\Models\MediaPlatform;
use App\Models\Product;
use App\Models\ProductDraft;
use App\Models\SocialAccount;
use App\Models\SocialContent;
use App\Models\SocialPost;
use App\Models\Tenant;
use App\Services\AI\AIOrchestrator;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use App\Workers\AI\ProductIntelligenceAiWorker;
use App\Workers\AI\SocialMediaWorker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Milestone 5 — Product Intelligence & Social Media workers driven through
 * the tool registry.
 *
 * Verifies: orchestrator routing for the new social-media-worker, tenant
 * isolation of every worker intent, permission scoping (workers can only
 * reach tools in their matrix), draft-only writes (never published), and
 * extraction candidacy flagging without side effects.
 */
class AiM5WorkersTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private MediaPlatform $platform;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'company_name' => 'M5 Store A',
            'subdomain' => 'm5-a-'.uniqid(),
            'domain' => 'm5-a-'.uniqid().'.example.com',
        ]);

        $this->tenantB = Tenant::create([
            'company_name' => 'M5 Store B',
            'subdomain' => 'm5-b-'.uniqid(),
            'domain' => 'm5-b-'.uniqid().'.example.com',
        ]);

        $this->platform = MediaPlatform::create([
            'name' => 'Instagram',
            'slug' => 'instagram',
            'status' => '1',
            'is_integrated' => '1',
        ]);
    }

    private function makeContent(Tenant $tenant, array $overrides = []): SocialContent
    {
        return SocialContent::create(array_merge([
            'tenant_id' => $tenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'm5_'.uniqid(),
            'caption' => 'A long enough caption for extraction candidacy checks.',
            'sync_status' => 'synced',
            'conversion_status' => 'none',
        ], $overrides));
    }

    private function makeAccount(Tenant $tenant): SocialAccount
    {
        return SocialAccount::create([
            'platform_id' => $this->platform->id,
            'tenant_id' => $tenant->id,
            'name' => 'm5-ig',
            'account_id' => 'm5'.uniqid(),
            'status' => '1',
            'is_connected' => '1',
            'is_official' => '1',
            'account_type' => '0',
            'platform' => 'instagram',
            'token' => 'm5-token-'.uniqid(),
        ]);
    }

    private function makeProduct(Tenant $tenant, array $overrides = []): Product
    {
        return Product::create(array_merge([
            'tenant_id' => $tenant->id,
            'name' => 'M5 Running Shoes',
            'slug' => 'm5-shoes-'.uniqid(),
            'price' => 12000,
            'stock' => 7,
            'in_stock' => true,
            'status' => 'active',
        ], $overrides));
    }

    public function test_orchestrator_routes_social_media_worker_event(): void
    {
        $this->makeContent($this->tenantA);

        $event = new GenericAiEvent($this->tenantA, 'social-media-worker', [
            'action' => 'review_content',
        ], 'm5-route');

        $result = app(AIOrchestrator::class)->route($event);

        $this->assertIsArray($result);
        $this->assertSame('success', $result['status']);
        $this->assertSame(1, $result['total_items']);
    }

    public function test_unknown_worker_type_is_rejected(): void
    {
        $event = new GenericAiEvent($this->tenantA, 'definitely-not-a-worker', []);

        $this->assertNull(app(AIOrchestrator::class)->route($event));
    }

    public function test_review_content_is_tenant_scoped(): void
    {
        $this->makeContent($this->tenantA, ['caption' => 'Tenant A post caption here.']);
        $this->makeContent($this->tenantB, ['caption' => 'Tenant B post caption here.']);

        $worker = app(SocialMediaWorker::class);

        $a = $worker->handle(new GenericAiEvent($this->tenantA, 'social-media-worker', [
            'action' => 'review_content',
        ]));
        $b = $worker->handle(new GenericAiEvent($this->tenantB, 'social-media-worker', [
            'action' => 'review_content',
        ]));

        $this->assertSame('success', $a['status']);
        $this->assertSame(1, $a['total_items']);
        $this->assertSame('Tenant A post caption here.', $a['items'][0]['caption']);

        $this->assertSame('success', $b['status']);
        $this->assertSame(1, $b['total_items']);
        $this->assertSame('Tenant B post caption here.', $b['items'][0]['caption']);
    }

    public function test_extraction_candidates_flags_eligibility_without_writing(): void
    {
        $eligible = $this->makeContent($this->tenantA, [
            'media_url' => 'https://cdn.example.com/pic.jpg',
            'caption' => 'Handmade leather boots on sale this weekend only.',
        ]);
        $noMedia = $this->makeContent($this->tenantA, [
            'caption' => 'Handmade leather boots on sale this weekend only.',
        ]);
        $shortCaption = $this->makeContent($this->tenantA, [
            'media_url' => 'https://cdn.example.com/pic2.jpg',
            'caption' => 'sale',
        ]);
        $converted = $this->makeContent($this->tenantA, [
            'media_url' => 'https://cdn.example.com/pic3.jpg',
            'caption' => 'Handmade leather boots on sale this weekend only.',
            'conversion_status' => 'converted',
        ]);

        $result = app(SocialMediaWorker::class)->handle(new GenericAiEvent(
            $this->tenantA,
            'social-media-worker',
            ['action' => 'extraction_candidates']
        ));

        $this->assertSame('success', $result['status']);
        $this->assertSame(4, $result['scanned']);
        $this->assertSame(1, $result['eligible_count']);

        $byId = collect($result['candidates'])->keyBy('social_content_id');

        $this->assertTrue($byId[$eligible->id]['eligible']);
        $this->assertContains('no_media', $byId[$noMedia->id]['blocked_by']);
        $this->assertContains('caption_too_short', $byId[$shortCaption->id]['blocked_by']);
        $this->assertContains('already_converted', $byId[$converted->id]['blocked_by']);

        // Flags only — no product draft was created as a side effect.
        $this->assertSame(0, ProductDraft::count());
    }

    public function test_prepare_draft_creates_scheduled_draft_and_never_publishes(): void
    {
        $this->makeAccount($this->tenantA);

        $result = app(SocialMediaWorker::class)->handle(new GenericAiEvent(
            $this->tenantA,
            'social-media-worker',
            [
                'action' => 'prepare_draft',
                'content' => 'New arrivals landing Friday! #new',
                'platform' => 'instagram',
            ]
        ));

        $this->assertSame('success', $result['status']);
        $this->assertNotNull($result['post_id']);

        $post = SocialPost::find($result['post_id']);
        $this->assertNotNull($post);
        $this->assertSame($this->tenantA->id, (int) $post->tenant_id);
        $this->assertSame('New arrivals landing Friday! #new', $post->content);
        $this->assertNotSame('published', (string) $post->status);
    }

    public function test_optimize_content_requires_social_content_id(): void
    {
        $result = app(SocialMediaWorker::class)->handle(new GenericAiEvent(
            $this->tenantA,
            'social-media-worker',
            ['action' => 'optimize_content']
        ));

        $this->assertSame('error', $result['status']);
        $this->assertSame('social_content_id required', $result['message']);
    }

    /*----------------------------------------------------------------------
     | ProductIntelligenceWorker — verify_inventory / prepare_draft
     ---------------------------------------------------------------------*/

    public function test_verify_inventory_returns_authoritative_stock_and_variants(): void
    {
        $product = $this->makeProduct($this->tenantA, ['stock' => 7]);

        $result = app(ProductIntelligenceAiWorker::class)->handle(new GenericAiEvent(
            $this->tenantA,
            'product-intelligence-worker',
            ['action' => 'verify_inventory', 'product_id' => $product->id]
        ));

        $this->assertSame('success', $result['status']);
        $this->assertSame($product->id, $result['product_id']);
        $this->assertSame(7, (int) $result['inventory']['quantity']);
        $this->assertArrayHasKey('in_stock', $result['inventory']);
        $this->assertArrayHasKey('variants', $result);
    }

    public function test_verify_inventory_cannot_reach_another_tenants_product(): void
    {
        $productB = $this->makeProduct($this->tenantB);

        $result = app(ProductIntelligenceAiWorker::class)->handle(new GenericAiEvent(
            $this->tenantA,
            'product-intelligence-worker',
            ['action' => 'verify_inventory', 'product_id' => $productB->id]
        ));

        $this->assertSame('error', $result['status']);
        $this->assertSame('Product not found in this store.', $result['message']);
    }

    public function test_prepare_draft_creates_reviewable_product_draft(): void
    {
        $result = app(ProductIntelligenceAiWorker::class)->handle(new GenericAiEvent(
            $this->tenantA,
            'product-intelligence-worker',
            [
                'action' => 'prepare_draft',
                'name' => 'Draft Trail Bike',
                'price' => 499.99,
                'category' => 'bikes',
                'source' => 'product-intelligence-worker',
            ]
        ));

        $this->assertSame('success', $result['status']);
        $this->assertNotNull($result['draft_id']);

        $draft = ProductDraft::find($result['draft_id']);
        $this->assertNotNull($draft);
        $this->assertSame($this->tenantA->id, (int) $draft->tenant_id);
        $this->assertSame('Draft Trail Bike', $draft->name);
        $this->assertSame(ProductDraft::STATUS_DRAFT, $draft->status);
    }

    /*----------------------------------------------------------------------
     | Permission scoping — the registry enforces each worker's matrix
     ---------------------------------------------------------------------*/

    public function test_social_media_worker_cannot_reach_external_or_product_write_tools(): void
    {
        $registry = app(ToolRegistry::class);
        $ctx = new ToolContext($this->tenantA, 'social-media-worker');

        $whatsapp = $registry->execute($ctx, 'send_whatsapp_message', [
            'phone' => '+10000000000',
            'message' => 'hi',
        ]);
        $this->assertFalse($whatsapp['success']);
        $this->assertSame('PERMISSION_DENIED', $whatsapp['error_code']);

        $publish = $registry->execute($ctx, 'publish_social_post', [
            'content' => 'x',
            'platform' => 'instagram',
        ]);
        $this->assertFalse($publish['success']);
        $this->assertSame('PERMISSION_DENIED', $publish['error_code']);

        // Its own read/draft tools ARE reachable.
        $read = $registry->execute($ctx, 'get_imported_social_content', []);
        $this->assertTrue($read['success']);

        // Schemas exposed to the worker never include out-of-matrix tools.
        $names = array_column($registry->schemasForWorker('social-media-worker'), 'name');
        $this->assertContains('get_imported_social_content', $names);
        $this->assertNotContains('send_whatsapp_message', $names);
        $this->assertNotContains('update_product', $names);
    }

    public function test_product_intelligence_worker_cannot_reach_social_publish_or_whatsapp_tools(): void
    {
        $registry = app(ToolRegistry::class);
        $ctx = new ToolContext($this->tenantA, 'product-intelligence-worker');

        $publish = $registry->execute($ctx, 'publish_social_post', [
            'content' => 'x',
            'platform' => 'instagram',
        ]);
        $this->assertFalse($publish['success']);
        $this->assertSame('PERMISSION_DENIED', $publish['error_code']);

        $whatsapp = $registry->execute($ctx, 'send_whatsapp_message', [
            'phone' => '+10000000000',
            'message' => 'hi',
        ]);
        $this->assertFalse($whatsapp['success']);
        $this->assertSame('PERMISSION_DENIED', $whatsapp['error_code']);

        $names = array_column($registry->schemasForWorker('product-intelligence-worker'), 'name');
        $this->assertContains('create_product_draft', $names);
        $this->assertContains('get_product_inventory', $names);
        $this->assertNotContains('publish_social_post', $names);
        $this->assertNotContains('send_whatsapp_message', $names);
    }
}