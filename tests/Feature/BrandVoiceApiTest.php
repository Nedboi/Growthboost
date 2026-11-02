<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\TenantBrandProfile;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Feature tests for the tenant brand voice API (Phase 4).
 *
 * Verifies: GET/PUT /api/brand/voice, tenant isolation,
 * validation, and partial updates.
 */
class BrandVoiceApiTest extends TestCase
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

        Schema::create('users', function ($table) {
            $table->id();
            $table->string('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->integer('created_by')->nullable();
            $table->integer('status')->default(1);
            $table->string('remember_token')->nullable();
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function ($table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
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

    public function test_get_brand_voice_returns_empty_when_no_profile(): void
    {
        $user = $this->createUserForTenant($this->tenantA);
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/brand/voice');

        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'success',
            'data' => [
                'tenant_id' => $this->tenantA->id,
                'has_profile' => false,
                'profile' => null,
            ],
        ]);
    }

    public function test_get_and_update_brand_voice_round_trip(): void
    {
        $user = $this->createUserForTenant($this->tenantA);
        Sanctum::actingAs($user);

        // Initially no profile.
        $this->getJson('/api/brand/voice')
            ->assertStatus(200)
            ->assertJson(['data' => ['has_profile' => false]]);

        // Update brand voice.
        $updateResponse = $this->putJson('/api/brand/voice', [
            'brand_name' => 'My Store',
            'tone' => 'friendly',
            'target_audience' => 'local shoppers',
            'preferred_language' => 'en',
            'avoid_words' => ['spam'],
            'preferred_ctas' => ['Buy now'],
            'approved_product_claims' => ['organic'],
            'preferred_content_formats' => ['reels'],
            'platform_formatting' => ['instagram' => ['max_hashtags' => 5]],
        ]);

        $updateResponse->assertStatus(200);
        $updateResponse->assertJson([
            'status' => 'success',
            'data' => [
                'tenant_id' => $this->tenantA->id,
            ],
        ]);

        // Verify GET returns the updated profile.
        $getResponse = $this->getJson('/api/brand/voice');
        $getResponse->assertStatus(200);
        $getResponse->assertJson([
            'data' => [
                'has_profile' => true,
                'profile' => [
                    'brand_name' => 'My Store',
                    'tone' => 'friendly',
                    'target_audience' => 'local shoppers',
                ],
            ],
        ]);
    }

    public function test_brand_voice_is_tenant_isolated(): void
    {
        // Tenant B creates a profile.
        $userB = $this->createUserForTenant($this->tenantB);
        Sanctum::actingAs($userB);

        $this->putJson('/api/brand/voice', [
            'brand_name' => 'Store B Brand',
            'tone' => 'bold',
        ])->assertStatus(200);

        // Tenant A must NOT see Tenant B's profile.
        $userA = $this->createUserForTenant($this->tenantA);
        Sanctum::actingAs($userA);

        $response = $this->getJson('/api/brand/voice');
        $response->assertStatus(200);
        $response->assertJson([
            'data' => [
                'tenant_id' => $this->tenantA->id,
                'has_profile' => false,
            ],
        ]);
    }

    public function test_partial_update_only_changes_provided_fields(): void
    {
        $user = $this->createUserForTenant($this->tenantA);
        Sanctum::actingAs($user);

        TenantBrandProfile::create([
            'tenant_id' => $this->tenantA->id,
            'brand_name' => 'Original',
            'tone' => 'original',
        ]);

        $this->putJson('/api/brand/voice', [
            'tone' => 'updated',
        ])->assertStatus(200);

        $profile = TenantBrandProfile::where('tenant_id', $this->tenantA->id)->first();
        $this->assertEquals('Original', $profile->brand_name);
        $this->assertEquals('updated', $profile->tone);
    }

    private function createUserForTenant(Tenant $tenant): User
    {
        return User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test User ' . $tenant->id,
            'email' => 'user' . $tenant->id . '@example.com',
            'password' => bcrypt('password'),
        ]);
    }
}
