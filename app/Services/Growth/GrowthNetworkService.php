<?php

namespace App\Services\Growth;

use App\Models\Growth\GrowthPod;
use App\Models\Growth\GrowthPodMember;
use App\Models\Growth\GrowthPost;
use App\Models\Growth\GrowthExchangeRequest;
use App\Models\Growth\JointCampaign;
use App\Models\Growth\JointCampaignMember;
use App\Models\Growth\MerchantMatch;
use App\Models\Growth\MerchantProfile;
use App\Models\Growth\TrustScore;
use App\Models\Tenant;
use App\Repositories\GrowthPodRepository;
use App\Repositories\GrowthPostRepository;
use App\Repositories\JointCampaignRepository;
use App\Repositories\MerchantMatchRepository;
use App\Repositories\MerchantProfileRepository;
use App\Repositories\TrustScoreRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GrowthNetworkService
{
    protected GrowthPodRepository $pods;
    protected GrowthPostRepository $posts;
    protected JointCampaignRepository $campaigns;
    protected MerchantMatchRepository $matches;
    protected MerchantProfileRepository $profiles;
    protected TrustScoreRepository $trustScores;

    public function __construct(
        GrowthPodRepository $pods,
        GrowthPostRepository $posts,
        JointCampaignRepository $campaigns,
        MerchantMatchRepository $matches,
        MerchantProfileRepository $profiles,
        TrustScoreRepository $trustScores
    ) {
        $this->pods = $pods;
        $this->posts = $posts;
        $this->campaigns = $campaigns;
        $this->matches = $matches;
        $this->profiles = $profiles;
        $this->trustScores = $trustScores;
    }

    public function createPod(array $data, Tenant $tenant): GrowthPod
    {
        $data['slug'] = $this->pods->generateSlug($data['name']);
        $data['tenant_id'] = $tenant->id;
        $data['created_by'] = $tenant->users()->first()?->id;
        $data['member_count'] = 1;

        DB::beginTransaction();
        try {
            $pod = $this->pods->create($data);

            GrowthPodMember::create([
                'pod_id' => $pod->id,
                'tenant_id' => $tenant->id,
                'user_id' => $tenant->users()->first()?->id,
                'role' => 'owner',
                'joined_at' => now(),
                'approved_at' => now(),
            ]);

            DB::commit();
            return $pod;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create growth pod', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    public function joinPod(int $podId, Tenant $tenant): GrowthPodMember
    {
        $pod = GrowthPod::find($podId);
        if (!$pod) {
            throw new \Exception('Pod not found');
        }

        if ($this->pods->isMember($podId, $tenant->id)) {
            throw new \Exception('Already a member');
        }

        DB::beginTransaction();
        try {
            $member = $this->pods->addMember($podId, $tenant->id, 'member');

            if ($pod->visibility === 'private') {
                $pod->increment('member_count');
            }

            DB::commit();
            return $member;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to join pod', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    public function createJointCampaign(array $data, Tenant $tenant): JointCampaign
    {
        $data['created_by'] = $tenant->users()->first()?->id;
        $campaign = $this->campaigns->create($data);

        $this->dispatchMatchEvent($campaign);

        return $campaign;
    }

    public function joinCampaign(int $campaignId, Tenant $tenant, float $contributionAmount = null): JointCampaignMember
    {
        $campaign = JointCampaign::find($campaignId);
        if (!$campaign) {
            throw new \Exception('Campaign not found');
        }

        if ($campaign->campaign_status !== 'pending' && $campaign->campaign_status !== 'funding') {
            throw new \Exception('Campaign is not accepting members');
        }

        if (JointCampaignMember::where('campaign_id', $campaignId)
            ->where('tenant_id', $tenant->id)
            ->exists()) {
            throw new \Exception('Already joined campaign');
        }

        $amount = $contributionAmount ?? $campaign->budget_per_business;

        return $this->campaigns->joinCampaign($campaignId, $tenant->id, $amount);
    }

    public function processPayment(int $campaignId, Tenant $tenant, string $paymentReference): bool
    {
        $member = JointCampaignMember::where('campaign_id', $campaignId)
            ->where('tenant_id', $tenant->id)
            ->first();

        if (!$member) {
            return false;
        }

        $member->markAsPaid($paymentReference, $campaign->budget_per_business);

        if ($campaign->isFunded()) {
            $campaign->update(['campaign_status' => 'running']);
            event(new \App\Events\Growth\CampaignStarted($campaign));
        } else {
            $campaign->update(['campaign_status' => 'funding']);
        }

        return true;
    }

    public function searchMerchants(array $criteria): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query = MerchantProfile::query()->with('tenant');

        if (!empty($criteria['keyword'])) {
            $query->where('store_category', 'like', "%{$criteria['keyword']}%")
                ->orWhereHas('tenant', fn ($q) => $q->where('company_name', 'like', "%{$criteria['keyword']}%"));
        }

        if (!empty($criteria['industry'])) {
            $query->where('industries', 'like', "%{$criteria['industry']}%");
        }

        if (!empty($criteria['location'])) {
            $query->where('target_location', 'like', "%{$criteria['location']}%");
        }

        if (!empty($criteria['category'])) {
            $query->where('store_category', $criteria['category']);
        }

        if (!empty($criteria['min_followers'])) {
            $query->where('followers', '>=', $criteria['min_followers']);
        }

        if (!empty($criteria['min_growth_score'])) {
            $query->where('ai_score', '>=', $criteria['min_growth_score']);
        }

        return $query->orderBy('ai_score', 'desc')
            ->paginate($criteria['per_page'] ?? 20);
    }

    public function getMatchesForTenant(Tenant $tenant, int $limit = 10): \Illuminate\Support\Collection
    {
        $profile = $this->profiles->findByTenant($tenant);
        if (!$profile) {
            return collect();
        }

        return $this->matches->getHighScoringMatches($tenant->id, 70, $limit);
    }

    public function generatePartnershipMatches(Tenant $tenant, int $limit = 20): \Illuminate\Support\Collection
    {
        $profile = $this->profiles->findByTenant($tenant);
        if (!$profile) {
            $profile = $this->profiles->createForTenant($tenant, []);
        }

        $matches = $this->matches->getSuggestedPartnersForTenant($tenant, $limit);

        foreach ($matches as $match) {
            MerchantMatch::create([
                'tenant_one' => $tenant->id,
                'tenant_two' => $match['tenant_id'],
                'match_score' => $match['match_score'],
                'reason' => $match['reason'],
                'generated_by_ai' => 'matching-worker',
                'status' => 'pending',
            ]);
        }

        return $matches;
    }

    public function getDashboardWidgets(Tenant $tenant): array
    {
        return [
            'growth_pods' => $this->getPodsWidget($tenant),
            'suggested_partners' => $this->getSuggestedPartnersWidget($tenant),
            'joint_campaigns' => $this->getCampaignsWidget($tenant),
            'trending_businesses' => $this->getTrendingBusinessesWidget(),
            'trending_products' => $this->getTrendingProductsWidget(),
            'community_feed' => $this->getCommunityFeedWidget($tenant),
            'nearby_businesses' => $this->getNearbyBusinessesWidget($tenant),
            'ai_recommendations' => $this->getAIRecommendationsWidget($tenant),
        ];
    }

    protected function getPodsWidget(Tenant $tenant): array
    {
        $publicPods = GrowthPod::public()
            ->where('tenant_id', '!=', $tenant->id)
            ->count();

        $userPods = GrowthPod::where('created_by', $tenant->users()->first()?->id)
            ->orWhereHas('members', fn ($q) => $q->where('tenant_id', $tenant->id))
            ->count();

        return [
            'available_pods' => $publicPods,
            'your_pods' => $userPods,
            'total_members' => GrowthPodMember::whereHas('pod.tenant', fn ($q) => $q->id !== $tenant->id)->count(),
        ];
    }

    protected function getSuggestedPartnersWidget(Tenant $tenant): array
    {
        $matches = $this->matches->getSuggestedPartnersForTenant($tenant, 5);

        return [
            'count' => $matches->count(),
            'partners' => $matches->take(5),
        ];
    }

    protected function getCampaignsWidget(Tenant $tenant): array
    {
        return [
            'active_campaigns' => JointCampaign::where('campaign_status', 'running')->count(),
            'your_campaigns' => JointCampaign::whereHas('members', fn ($q) => $q->where('tenant_id', $tenant->id))->count(),
            'funding_required' => JointCampaign::where('campaign_status', 'funding')->count(),
        ];
    }

    protected function getTrendingBusinessesWidget(): array
    {
        return TrustScore::byScore(75)
            ->orderBy('overall_score', 'desc')
            ->limit(10)
            ->get()
            ->map(fn ($score) => [
                'tenant_id' => $score->tenant_id,
                'tenant' => $score->tenant,
                'score' => $score->overall_score,
                'rank' => $score->total_rank,
            ])
            ->values()
            ->toArray();
    }

    protected function getTrendingProductsWidget(): array
    {
        $posts = GrowthPost::with('pod')
            ->published()
            ->orderBy('likes', 'desc')
            ->orderBy('shares', 'desc')
            ->limit(10)
            ->get();

        return $posts->map(fn ($post) => [
            'post_id' => $post->id,
            'title' => $post->title,
            'pod' => $post->pod,
            'likes' => $post->likes,
            'shares' => $post->shares,
        ])->values()->toArray();
    }

    protected function getCommunityFeedWidget(Tenant $tenant): array
    {
        $feedPosts = GrowthPost::where('pod_id', '!=', null)
            ->published()
            ->whereIn('pod_id', GrowthPod::public()->pluck('id'))
            ->latest()
            ->limit(10)
            ->get();

        return $feedPosts->map(fn ($post) => [
            'post_id' => $post->id,
            'title' => $post->title,
            'pod' => $post->pod,
            'tenant' => $tenant,
        ])->values()->toArray();
    }

    protected function getNearbyBusinessesWidget(Tenant $tenant): array
    {
        $profile = $this->profiles->findByTenant($tenant);
        $location = $profile->getPrimaryLocation();

        if (!$location) {
            return [];
        }

        return MerchantProfile::byLocation($location)
            ->where('tenant_id', '!=', $tenant->id)
            ->orderBy('ai_score', 'desc')
            ->limit(5)
            ->get()
            ->map(fn ($p) => [
                'tenant' => $p->tenant,
                'score' => $p->ai_score,
                'location' => $p->target_location,
            ])->values()->toArray();
    }

    protected function getAIRecommendationsWidget(Tenant $tenant): array
    {
        $matches = $this->getMatchesForTenant($tenant, 5);

        $recommendations = [];
        foreach ($matches as $match) {
            $recommendations[] = [
                'partner' => $match->tenantTwo ?? $match->tenantOne,
                'score' => $match->match_score,
                'reason' => $match->reason,
                'campaign_suggestion' => $match->suggested_campaign ?? [],
            ];
        }

        return $recommendations;
    }

    protected function dispatchMatchEvent(JointCampaign $campaign): void
    {
        event(new \App\Events\Growth\CampaignCreated($campaign));
    }
}