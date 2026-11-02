<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Tenant;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * AI TOOL REGISTRY tests (Phases 3, 10, 12, 15).
 *
 * Verifies: worker permission enforcement, tenant isolation through tools,
 * normalized result envelopes, schema validation and the execution log.
 */
class AiToolRegistryTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'company_name' => 'Store A',
            'subdomain' => 'store-a-'.uniqid(),
            'domain' => 'store-a-'.uniqid().'.example.com',
        ]);

        $this->tenantB = Tenant::create([
            'company_name' => 'Store B',
            'subdomain' => 'store-b-'.uniqid(),
            'domain' => 'store-b-'.uniqid().'.example.com',
        ]);
    }

    private function ctx(Tenant $tenant, string $worker = 'product-intelligence-worker'): ToolContext
    {
        return new ToolContext($tenant, $worker, null, 'test-correlation');
    }

    public function test_worker_cannot_call_tool_outside_its_permissions(): void
    {
        $registry = app(ToolRegistry::class);

        // whatsapp-worker has no READ_ANALYTICS -> sales analytics denied.
        $result = $registry->execute(
            $this->ctx($this->tenantA, 'whatsapp-worker'),
            'get_sales_analytics',
            []
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('PERMISSION_DENIED', $result['error_code']);
    }

    public function test_unknown_tool_returns_normalized_error(): void
    {
        $registry = app(ToolRegistry::class);

        $result = $registry->execute(
            $this->ctx($this->tenantA),
            'delete_all_products',
            []
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('UNKNOWN_TOOL', $result['error_code']);
    }

    public function test_schema_validation_rejects_missing_required_arguments(): void
    {
        $registry = app(ToolRegistry::class);

        $result = $registry->execute(
            $this->ctx($this->tenantA),
            'get_product',
            [] // product_id missing
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('INVALID_INPUT', $result['error_code']);
    }

    public function test_get_product_is_tenant_isolated(): void
    {
        $productA = Product::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Running Shoes A',
            'slug' => 'running-shoes-a',
            'price' => 12000,
            'stock' => 5,
            'in_stock' => true,
            'status' => 'active',
        ]);

        Product::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'Running Shoes B',
            'slug' => 'running-shoes-b',
            'price' => 15000,
            'stock' => 8,
            'in_stock' => true,
            'status' => 'active',
        ]);

        $registry = app(ToolRegistry::class);

        // Tenant A worker CAN fetch its own product.
        $own = $registry->execute($this->ctx($this->tenantA), 'get_product', [
            'product_id' => $productA->id,
        ]);

        $this->assertTrue($own['success']);
        $this->assertEquals('Running Shoes A', $own['data']['name']);

        // Tenant A worker CANNOT fetch Tenant B's product.
        $productB = Product::where('tenant_id', $this->tenantB->id)->first();

        $cross = $registry->execute($this->ctx($this->tenantA), 'get_product', [
            'product_id' => $productB->id,
        ]);

        $this->assertFalse($cross['success']);
        $this->assertEquals('PRODUCT_NOT_FOUND', $cross['error_code']);
    }

    public function test_product_url_is_scoped_to_tenant_domain(): void
    {
        $product = Product::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Yoga Mat',
            'slug' => 'yoga-mat',
            'price' => 5000,
            'stock' => 20,
            'in_stock' => true,
            'status' => 'active',
        ]);

        $registry = app(ToolRegistry::class);

        $result = $registry->execute($this->ctx($this->tenantA), 'get_product_url', [
            'product_id' => $product->id,
        ]);

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('/p/yoga-mat', $result['data']['product_url']);
    }

    public function test_search_products_only_returns_tenant_products(): void
    {
        Product::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Running Shorts',
            'slug' => 'running-shorts-a',
            'price' => 7000,
            'stock' => 30,
            'in_stock' => true,
            'status' => 'active',
        ]);

        Product::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'Running Vest',
            'slug' => 'running-vest-b',
            'price' => 9000,
            'stock' => 12,
            'in_stock' => true,
            'status' => 'active',
        ]);

        $registry = app(ToolRegistry::class);

        $result = $registry->execute($this->ctx($this->tenantA), 'search_products', [
            'query' => 'running',
        ]);

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $result['data']['count']);
        $this->assertEquals('Running Shorts', $result['data']['products'][0]['name']);
    }

    public function test_schemas_respect_worker_permissions(): void
    {
        $registry = app(ToolRegistry::class);

        $schemas = $registry->schemasForWorker('whatsapp-worker');
        $names = array_column($schemas, 'name');

        $this->assertContains('search_products', $names);
        $this->assertNotContains('get_sales_analytics', $names);
    }
}
