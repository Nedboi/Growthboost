<?php

namespace Tests\Unit;

use App\Models\BusinessProfile;
use App\Models\Tenant;
use App\Models\BusinessGoal;
use App\Models\BusinessLocation;
use App\Models\BusinessSocialAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessProfileModelTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
    }

    public function test_business_profile_can_be_created(): void
    {
        $profile = BusinessProfile::create([
            'tenant_id' => $this->tenant->id,
            'business_name' => 'Test Business',
            'business_type' => 'restaurant',
            'business_description' => 'A test business for testing',
        ]);

        $this->assertDatabaseHas('business_profiles', [
            'tenant_id' => $this->tenant->id,
            'business_name' => 'Test Business',
        ]);
    }

    public function test_business_profile_has_targets_audiences(): void
    {
        $profile = BusinessProfile::create([
            'tenant_id' => $this->tenant->id,
            'business_name' => 'Test Business',
            'business_type' => 'restaurant',
            'target_audiences' => ['professionals', 'parents'],
        ]);

        $this->assertEquals(['professionals', 'parents'], $profile->target_audiences);
    }

    public function test_business_profile_is_complete_when_profile_completed_at_is_set(): void
    {
        $profile = BusinessProfile::create([
            'tenant_id' => $this->tenant->id,
            'business_name' => 'Test Business',
            'business_type' => 'restaurant',
            'profile_completed_at' => now(),
        ]);

        $this->assertTrue($profile->isComplete());
    }

    public function test_business_profile_is_not_complete_without_completed_date(): void
    {
        $profile = BusinessProfile::create([
            'tenant_id' => $this->tenant->id,
            'business_name' => 'Test Business',
            'business_type' => 'restaurant',
        ]);

        $this->assertFalse($profile->isComplete());
    }

    public function test_business_profile_has_goals_relationship(): void
    {
        $profile = BusinessProfile::create([
            'tenant_id' => $this->tenant->id,
            'business_name' => 'Test Business',
            'business_type' => 'restaurant',
        ]);

        BusinessGoal::create([
            'tenant_id' => $this->tenant->id,
            'business_profile_id' => $profile->id,
            'title' => 'Increase Sales',
            'priority' => 1,
        ]);

        $this->assertEquals(1, $profile->goals()->count());
    }

    public function test_business_profile_has_locations_relationship(): void
    {
        $profile = BusinessProfile::create([
            'tenant_id' => $this->tenant->id,
            'business_name' => 'Test Business',
            'business_type' => 'restaurant',
        ]);

        BusinessLocation::create([
            'tenant_id' => $this->tenant->id,
            'business_profile_id' => $profile->id,
            'country' => 'United States',
            'city' => 'San Francisco',
        ]);

        $this->assertEquals(1, $profile->locations()->count());
    }

    public function test_business_profile_has_social_accounts_relationship(): void
    {
        $profile = BusinessProfile::create([
            'tenant_id' => $this->tenant->id,
            'business_name' => 'Test Business',
            'business_type' => 'restaurant',
        ]);

        BusinessSocialAccount::create([
            'tenant_id' => $this->tenant->id,
            'business_profile_id' => $profile->id,
            'platform' => 'instagram',
            'is_connected' => true,
        ]);

        $this->assertEquals(1, $profile->socialAccounts()->count());
        $this->assertTrue($profile->socialAccounts()->where('is_connected', true)->exists());
    }
}