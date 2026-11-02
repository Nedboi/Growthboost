<?php

namespace Tests\Unit\AI\Tools;

use App\Models\Tenant;
use App\Models\TenantBrandProfile;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Unit tests for the tenant brand voice tools (Phase 4).
 *
 * Verifies: tenant isolation, read/write of brand voice fields,
 * partial updates, and graceful handling of missing profiles.
 */
class BrandVoiceToolsTest extends TestCase
{
    private Tenant $tenantA;
    private Tenant $tenantB;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tenants', function ($table) {
            $table->id();
            $table->string('uid')->unique();
            $table->string('company_name');
            $table->string('subdomain')->unique();
            $table->string('domain')->unique();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('tenant_brand_profile', function ($table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->string('brand_name')->nullable();
            $table->string('target_audience')->nullable();
            $table->string('preferred_language')->nullable();
            $table->string('tone')->nullable();
            $table->string('vocabulary')->nullable();
            $table->json('avoid_words')->nullable();
            $table->json('preferred_ctas')->nullable();
            $table->json('approved_product_claims')->nullable();
            $table->json('preferred_content_formats')->nullable();
            $table->json('platform_formatting')->nullable();
            $table->timestamps();
        });

        $this->tenantA = Tenant::create([
            'company_name' => 'Store A',
            'subdomain' => 'store-a-' . uniqid(),
            'domain' => 'store-a-' . uniqid() . '.example.com',
        ]);

        $this->tenantB = Tenant::create([
            'company_name' => 'Store B',
            'subdomain' => 'store-b-' . uniqid(),
            'domain' => 'store-b-' . uniqid() . '.example.com',
        ]);
    }

    private function ctx(Tenant $tenant, string $worker = 'social-media-worker'): ToolContext
    {
        return new ToolContext($tenant, $worker, null, 'test-correlation');
    }

    public function test_get_brand_voice_returns_empty_when_no_profile(): void
    {
        $registry = app(ToolRegistry::class);

        $result = $registry->execute(
            $this->ctx($this->tenantA),
            'get_tenant_brand_voice',
            []
        );

        $this->assertTrue($result['success']);
        $this->assertFalse($result['data']['has_profile']);
        $this->assertNull($result['data']['profile']);
    }

    public function test_update_brand_voice_creates_profile_and_is_tenant_isolated(): void
    {
        $registry = app(ToolRegistry::class);

        $result = $registry->execute(
            $this->ctx($this->tenantA),
            'update_tenant_brand_voice',
            [
                'brand_name' => 'Growth Boost Store',
                'tone' => 'friendly',
                'target_audience' => 'small business owners',
                'preferred_language' => 'en',
                'avoid_words' => ['spam', 'scam'],
                'preferred_ctas' => ['Shop now', 'Learn more'],
                'approved_product_claims' => ['organic', 'locally made'],
                'preferred_content_formats' => ['reels', 'carousels'],
                'platform_formatting' => ['instagram' => ['max_hashtags' => 5]],
            ]
        );

        $this->assertTrue($result['success']);
        $this->assertEquals($this->tenantA->id, $result['data']['tenant_id']);
        $this->assertContains('brand_name', $result['data']['updated_fields']);

        // Verify the profile was persisted for tenant A only.
        $profile = TenantBrandProfile::where('tenant_id', $this->tenantA->id)->first();
        $this->assertNotNull($profile);
        $this->assertEquals('Growth Boost Store', $profile->brand_name);
        $this->assertEquals('friendly', $profile->tone);
        $this->assertEquals(['spam', 'scam'], $profile->avoid_words);

        // Tenant B must NOT see tenant A's profile.
        $resultB = $registry->execute(
            $this->ctx($this->tenantB),
            'get_tenant_brand_voice',
            []
        );
        $this->assertTrue($resultB['success']);
        $this->assertFalse($resultB['data']['has_profile']);
    }

    public function test_get_brand_voice_returns_tenant_profile(): void
    {
        TenantBrandProfile::create([
            'tenant_id' => $this->tenantA->id,
            'brand_name' => 'Store A Brand',
            'tone' => 'professional',
            'target_audience' => 'enterprise customers',
        ]);

        $registry = app(ToolRegistry::class);

        $result = $registry->execute(
            $this->ctx($this->tenantA),
            'get_tenant_brand_voice',
            []
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['has_profile']);
        $this->assertEquals('Store A Brand', $result['data']['profile']['brand_name']);
        $this->assertEquals('professional', $result['data']['profile']['tone']);
        $this->assertEquals('enterprise customers', $result['data']['profile']['target_audience']);
    }

    public function test_update_brand_voice_partial_update_only_changes_provided_fields(): void
    {
        TenantBrandProfile::create([
            'tenant_id' => $this->tenantA->id,
            'brand_name' => 'Original Name',
            'tone' => 'original tone',
        ]);

        $registry = app(ToolRegistry::class);

        $result = $registry->execute(
            $this->ctx($this->tenantA),
            'update_tenant_brand_voice',
            ['tone' => 'updated tone']
        );

        $this->assertTrue($result['success']);
        $this->assertContains('tone', $result['data']['updated_fields']);
        $this->assertNotContains('brand_name', $result['data']['updated_fields']);

        $profile = TenantBrandProfile::where('tenant_id', $this->tenantA->id)->first();
        $this->assertEquals('Original Name', $profile->brand_name); // unchanged
        $this->assertEquals('updated tone', $profile->tone); // changed
    }

    public function test_update_brand_voice_requires_at_least_one_field(): void
    {
        $registry = app(ToolRegistry::class);

        $result = $registry->execute(
            $this->ctx($this->tenantA),
            'update_tenant_brand_voice',
            []
        );

        $this->assertFalse($result['success']);
        $this->assertEquals('NO_FIELDS', $result['error_code']);
    }
}
