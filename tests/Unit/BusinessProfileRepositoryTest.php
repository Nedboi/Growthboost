<?php

namespace Tests\Unit;

use App\Models\Tenant;
use App\Models\BusinessProfile;
use App\Repositories\BusinessProfileRepository;
use App\Services\BusinessProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessProfileRepositoryTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessProfileRepository $repository;
    protected Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new BusinessProfileRepository();
        $this->tenant = Tenant::factory()->create();
    }

    public function test_create_for_tenant(): void
    {
        $profile = $this->repository->createForTenant($this->tenant, [
            'business_name' => 'Test Business',
            'business_type' => 'restaurant',
        ]);

        $this->assertInstanceOf(BusinessProfile::class, $profile);
        $this->assertEquals('Test Business', $profile->business_name);
        $this->assertEquals($this->tenant->id, $profile->tenant_id);
    }

    public function test_find_by_tenant(): void
    {
        $profile = $this->repository->createForTenant($this->tenant, [
            'business_name' => 'Test Business',
            'business_type' => 'restaurant',
        ]);

        $found = $this->repository->findByTenant($this->tenant);

        $this->assertNotNull($found);
        $this->assertEquals($profile->id, $found->id);
    }

    public function test_update_profile(): void
    {
        $profile = $this->repository->createForTenant($this->tenant, [
            'business_name' => 'Test Business',
            'business_type' => 'restaurant',
        ]);

        $result = $this->repository->update($profile, ['business_name' => 'Updated Business']);

        $this->assertTrue($result);
        $this->assertEquals('Updated Business', $profile->fresh()->business_name);
    }

    public function test_calculate_health_score(): void
    {
        $profile = $this->repository->createForTenant($this->tenant, [
            'business_name' => 'Test Business',
            'business_description' => 'A test business',
            'business_type' => 'restaurant',
            'target_audiences' => ['professionals', 'parents'],
            'brand_personality' => ['professional', 'friendly'],
        ]);

        $score = $this->repository->calculateHealthScore($profile);

        $this->assertIsString($score);
        $this->assertGreaterThan(0, (int) $score);
    }
}