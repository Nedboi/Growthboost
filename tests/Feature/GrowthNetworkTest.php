<?php

namespace Tests\Feature\GrowthNetwork;

use App\Models\Growth\GrowthPod;
use App\Models\Growth\GrowthPost;
use App\Models\Growth\JointCampaign;
use App\Models\Growth\JointCampaignMember;
use App\Models\Growth\MerchantProfile;
use App\Models\Growth\TrustScore;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GrowthNetworkTest extends TestCase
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

    private function authenticatedRequest(): static
    {
        $token = $this->user->createToken('test-token')->plainTextToken;

        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ] + $this->apiHeaders());
    }

    private function actingAsUser(): static
    {
        Sanctum::actingAs($this->user);
        app()->instance('tenant', $this->tenant);

        return $this;
    }

    public function test_user_can_create_growth_pod(): void
    {
        $response = $this->authenticatedRequest()
            ->postJson('/api/growth-network/pods', [
                'name' => 'Fitness Enthusiasts',
                'description' => 'A community for fitness lovers',
                'industry' => 'health-wellness',
                'country' => 'Nigeria',
                'visibility' => 'public',
            ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'id', 'name', 'slug', 'description', 'industry', 'country', 'visibility',
            ]);
    }

    public function test_user_can_join_growth_pod(): void
    {
        $pod = GrowthPod::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Tech Entrepreneurs',
            'slug' => 'tech-entrepreneurs-123',
            'industry' => 'technology',
            'country' => 'Nigeria',
            'visibility' => 'public',
            'created_by' => $this->user->id,
            'member_count' => 1,
        ]);

        $response = $this->authenticatedRequest()
            ->postJson('/api/growth-network/pods/'.$pod->id.'/join', []);

        $response->assertStatus(201);
    }

    public function test_user_can_create_post_in_pod(): void
    {
        $pod = GrowthPod::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Food Lovers',
            'slug' => 'food-lovers-456',
            'industry' => 'food',
            'country' => 'Nigeria',
            'visibility' => 'public',
            'created_by' => $this->user->id,
        ]);

        $pod->members()->create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'role' => 'owner',
            'joined_at' => now(),
        ]);

        $response = $this->actingAsUser()
            ->postJson('/api/growth-network/posts', [
                'pod_id' => $pod->id,
                'title' => 'New Recipe Share',
                'caption' => 'Check out this delicious recipe!',
                'hashtags' => ['#cooking', '#recipe'],
            ], $this->apiHeaders());

        $response->assertStatus(201)
            ->assertJsonStructure(['id', 'title', 'pod_id', 'tenant_id']);
    }

    public function test_user_can_create_joint_campaign(): void
    {
        $response = $this->actingAsUser()
            ->postJson('/api/growth-network/campaigns', [
                'title' => 'Lagos Fitness Week',
                'description' => 'Join us for a fitness week event',
                'campaign_type' => 'joint_marketing',
                'industry' => 'health-wellness',
                'budget_per_business' => 20000,
                'minimum_businesses' => 5,
                'maximum_businesses' => 10,
                'currency' => 'NGN',
            ], $this->apiHeaders());

        $response->assertStatus(201)
            ->assertJsonStructure([
                'id', 'title', 'campaign_type', 'industry',
                'budget_per_business', 'campaign_status',
            ]);

        $this->assertEquals('pending', JointCampaign::first()->campaign_status);
    }

    public function test_user_can_join_campaign(): void
    {
        $campaign = JointCampaign::create([
            'title' => 'Collab Campaign',
            'industry' => 'technology',
            'campaign_type' => 'joint_marketing',
            'budget_per_business' => 5000,
            'minimum_businesses' => 3,
            'maximum_businesses' => 10,
            'created_by' => $this->user->id,
        ]);

        $response = $this->actingAsUser()
            ->postJson('/api/growth-network/campaigns/'.$campaign->id.'/join', [
                'contribution_amount' => 5000,
            ], $this->apiHeaders());

        $response->assertStatus(201);

        $this->assertDatabaseHas('joint_campaign_members', [
            'campaign_id' => $campaign->id,
            'tenant_id' => $this->tenant->id,
        ]);
    }

    public function test_merchant_profile_is_created_for_tenant(): void
    {
        MerchantProfile::create([
            'tenant_id' => $this->tenant->id,
            'store_category' => 'electronics',
            'followers' => 500,
            'ai_score' => 75,
            'trust_score' => 80,
        ]);

        $this->assertDatabaseHas('merchant_profiles', [
            'tenant_id' => $this->tenant->id,
            'store_category' => 'electronics',
        ]);
    }

    public function test_trust_score_calculation(): void
    {
        $trustScore = TrustScore::create([
            'tenant_id' => $this->tenant->id,
            'response_rate_score' => 85,
            'payment_history_score' => 90,
            'collaboration_score' => 70,
            'content_quality_score' => 80,
        ]);

        $trustScore->calculateScore();

        $this->assertEquals(81.25, $trustScore->overall_score);
    }

    public function test_user_can_search_merchants(): void
    {
        $merchantTenant = Tenant::factory()->create();

        MerchantProfile::create([
            'tenant_id' => $merchantTenant->id,
            'store_category' => 'fashion',
            'followers' => 1000,
            'ai_score' => 85,
            'trust_score' => 90,
        ]);

        $response = $this->actingAsUser()
            ->getJson('/api/growth-network/discovery?industry=fashion&min_followers=500', $this->apiHeaders());

        $response->assertStatus(200)
            ->assertJsonStructure(['data']);
    }

    public function test_user_can_create_exchange_request(): void
    {
        $otherTenant = Tenant::factory()->create();

        $response = $this->actingAsUser()
            ->postJson('/api/growth-network/exchange/requests', [
                'tenant_one' => $this->tenant->id,
                'tenant_two' => $otherTenant->id,
                'message' => 'Let\'s collaborate!',
            ], $this->apiHeaders());

        $response->assertStatus(201);

        $this->assertDatabaseHas('growth_exchange_requests', [
            'tenant_one' => $this->tenant->id,
            'tenant_two' => $otherTenant->id,
            'status' => 'pending',
        ]);
    }

    public function test_pod_member_role_functionality(): void
    {
        $pod = GrowthPod::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Membership Pod',
            'slug' => 'membership-pod-'.uniqid(),
            'industry' => 'technology',
            'country' => 'Nigeria',
            'visibility' => 'public',
            'created_by' => $this->user->id,
        ]);

        $member = \App\Models\Growth\GrowthPodMember::create([
            'pod_id' => $pod->id,
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'role' => 'admin',
            'joined_at' => now(),
        ]);

        $this->assertTrue($member->isAdmin());
        $this->assertTrue($member->canModerate());
    }

    public function test_campaign_funding_progress(): void
    {
        $campaign = JointCampaign::create([
            'title' => 'Fashion Collab',
            'industry' => 'fashion',
            'campaign_type' => 'joint_marketing',
            'budget_per_business' => 10000,
            'minimum_businesses' => 3,
            'maximum_businesses' => 10,
            'currency' => 'USD',
            'created_by' => $this->user->id,
        ]);

        JointCampaignMember::create([
            'campaign_id' => $campaign->id,
            'tenant_id' => $this->tenant->id,
            'payment_status' => 'paid',
            'contribution_amount' => 10000,
        ]);

        $secondTenant = Tenant::factory()->create();

        JointCampaignMember::create([
            'campaign_id' => $campaign->id,
            'tenant_id' => $secondTenant->id,
            'payment_status' => 'paid',
            'contribution_amount' => 10000,
        ]);

        $progress = $campaign->getFundingProgress();
        $this->assertGreaterThan(0, $progress);
    }

    public function test_post_like_toggle(): void
    {
        $pod = GrowthPod::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Test Pod',
            'slug' => 'test-pod',
            'industry' => 'technology',
            'country' => 'Nigeria',
            'visibility' => 'public',
            'created_by' => $this->user->id,
        ]);

        $post = GrowthPost::create([
            'tenant_id' => $this->tenant->id,
            'pod_id' => $pod->id,
            'title' => 'Test Post',
            'status' => 'published',
            'likes' => 0,
        ]);

        $result = $post->toggleLike($this->user->id);
        $this->assertTrue($result);
        $this->assertEquals(1, $post->fresh()->likes);

        $result = $post->toggleLike($this->user->id);
        $this->assertFalse($result);
        $this->assertEquals(0, $post->fresh()->likes);
    }
}