<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OnboardingControllerTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    }

    private function apiHeaders(): array
    {
        return ['X-Tenant-ID' => $this->tenant->id];
    }

    private function actingAsUser(): static
    {
        Sanctum::actingAs($this->user);
        app()->instance('tenant', $this->tenant);

        return $this;
    }

    public function test_progress_endpoint_returns_onboarding_progress(): void
    {
        $response = $this->actingAsUser()
            ->getJson('/api/onboarding/progress', $this->apiHeaders());

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'progress' => [
                    'current_step',
                    'step_name',
                    'total_steps',
                    'percentage',
                    'completed_at',
                    'completed_steps',
                ],
            ]);
    }

    public function test_welcome_endpoint(): void
    {
        $response = $this->actingAsUser()
            ->postJson('/api/onboarding/welcome', ['accepted' => true], $this->apiHeaders());

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);
    }

    public function test_get_business_types(): void
    {
        $response = $this->actingAsUser()
            ->getJson('/api/onboarding/business-type', $this->apiHeaders());

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'business_types',
            ]);
    }

    public function test_get_target_audiences(): void
    {
        $response = $this->actingAsUser()
            ->getJson('/api/onboarding/target-audience', $this->apiHeaders());

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
            ]);
    }

    public function test_get_goals(): void
    {
        $response = $this->actingAsUser()
            ->getJson('/api/onboarding/goals', $this->apiHeaders());

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'goals',
            ]);
    }

    public function test_get_brand_personalities(): void
    {
        $response = $this->actingAsUser()
            ->getJson('/api/onboarding/brand-personality', $this->apiHeaders());

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'personalities',
            ]);
    }

    public function test_get_ai_team(): void
    {
        $response = $this->actingAsUser()
            ->getJson('/api/onboarding/ai-team', $this->apiHeaders());

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'ai_team',
            ]);
    }

    public function test_save_business_type(): void
    {
        $response = $this->actingAsUser()
            ->postJson('/api/onboarding/business-type', ['type' => 'restaurant'], $this->apiHeaders());

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);
    }

    public function test_save_business_info(): void
    {
        $response = $this->actingAsUser()
            ->postJson('/api/onboarding/business-info', [
                'name' => 'Test Business',
                'description' => 'A test business description',
            ], $this->apiHeaders());

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);
    }

    public function test_reset_onboarding(): void
    {
        $response = $this->actingAsUser()
            ->postJson('/api/onboarding/reset', [], $this->apiHeaders());

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);
    }
}
