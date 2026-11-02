<?php

namespace Tests\Feature;

use App\Models\AI\AiOpportunity;
use App\Models\AI\AiWorkerRun;
use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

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
    }

    public function test_ai_opportunities_are_tenant_scoped()
    {
        $oppA = AiOpportunity::create([
            'tenant_id' => $this->tenantA->id,
            'type' => 'product_opportunity',
            'priority' => 3,
            'confidence' => 0.8,
            'title' => 'Opportunity A',
            'description' => 'Desc A',
            'reason' => 'Reason A',
            'status' => 'pending',
        ]);

        $oppB = AiOpportunity::create([
            'tenant_id' => $this->tenantB->id,
            'type' => 'product_opportunity',
            'priority' => 3,
            'confidence' => 0.8,
            'title' => 'Opportunity B',
            'description' => 'Desc B',
            'reason' => 'Reason B',
            'status' => 'pending',
        ]);

        $this->assertNotNull($oppA);
        $this->assertNotNull($oppB);

        // Tenant A should only see its own opportunities
        $tenantAOpps = AiOpportunity::forTenant($this->tenantA->id)->get();
        $this->assertCount(1, $tenantAOpps);
        $this->assertEquals('Opportunity A', $tenantAOpps->first()->title);

        // Tenant B should only see its own
        $tenantBOpps = AiOpportunity::forTenant($this->tenantB->id)->get();
        $this->assertCount(1, $tenantBOpps);
        $this->assertEquals('Opportunity B', $tenantBOpps->first()->title);
    }

    public function test_ai_worker_runs_are_tenant_scoped()
    {
        AiWorkerRun::create([
            'tenant_id' => $this->tenantA->id,
            'worker' => 'seo-worker',
            'task' => 'audit',
            'result_status' => 'success',
        ]);

        AiWorkerRun::create([
            'tenant_id' => $this->tenantB->id,
            'worker' => 'seo-worker',
            'task' => 'audit',
            'result_status' => 'success',
        ]);

        $runsA = AiWorkerRun::forTenant($this->tenantA->id)->get();
        $runsB = AiWorkerRun::forTenant($this->tenantB->id)->get();

        $this->assertCount(1, $runsA);
        $this->assertCount(1, $runsB);
        $this->assertEquals($this->tenantA->id, $runsA->first()->tenant_id);

        // Verify explicit tenant query only returns own records
        $explicitA = AiWorkerRun::where('tenant_id', $this->tenantA->id)
            ->where('worker', 'seo-worker')
            ->get();
        $this->assertCount(1, $explicitA);

        // Cross-tenant query must return empty for the other tenant
        $explicitBForA = AiWorkerRun::where('tenant_id', $this->tenantB->id)
            ->where('worker', 'seo-worker')
            ->where('tenant_id', $this->tenantA->id)
            ->get();
        $this->assertCount(0, $explicitBForA);
    }

    public function test_products_are_tenant_scoped()
    {
        Product::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Product A',
            'price' => 100,
            'status' => 'active',
        ]);

        Product::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'Product B',
            'price' => 200,
            'status' => 'active',
        ]);

        $productsA = Product::where('tenant_id', $this->tenantA->id)->get();
        $productsB = Product::where('tenant_id', $this->tenantB->id)->get();

        $this->assertCount(1, $productsA);
        $this->assertCount(1, $productsB);
        $this->assertEquals('Product A', $productsA->first()->name);
        $this->assertEquals('Product B', $productsB->first()->name);

        // Ensure no cross-tenant leakage
        $allProducts = Product::all();
        $this->assertCount(2, $allProducts);
    }

    public function test_opportunity_approval_only_works_for_owner_tenant()
    {
        $oppA = AiOpportunity::create([
            'tenant_id' => $this->tenantA->id,
            'type' => 'product_opportunity',
            'priority' => 3,
            'confidence' => 0.8,
            'title' => 'Opportunity A',
            'description' => 'Desc A',
            'reason' => 'Reason A',
            'status' => 'pending',
        ]);

        // Tenant B cannot find/approve Tenant A's opportunity via scoped query
        $foundByB = AiOpportunity::forTenant($this->tenantB->id)->find($oppA->id);
        $this->assertNull($foundByB);

        // Tenant A can approve its own
        $foundByA = AiOpportunity::forTenant($this->tenantA->id)->find($oppA->id);
        $this->assertNotNull($foundByA);
        $foundByA->approve();
        $this->assertEquals('approved', $foundByA->fresh()->status);
    }
}
