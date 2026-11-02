<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthPod;
use App\Models\Growth\GrowthPodMember;
use App\Models\Growth\JointCampaign;
use App\Models\Growth\GrowthExchangeRequest;
use App\Models\Growth\MerchantProfile;
use App\Models\Growth\TrustScore;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GrowthNetworkController extends Controller
{
    public function index(): View
    {
        $tenantId = auth_user('web')->tenant_id;

        $data['growthNetwork'] = [
            'suggestedPartners' => MerchantProfile::where('tenant_id', '!=', $tenantId)
                ->whereHas('tenant')
                ->with('tenant')
                ->orderByRaw('RAND()')
                ->limit(3)
                ->get(),
            'partnerPods' => GrowthPod::where('tenant_id', '!=', $tenantId)
                ->where('visibility', 'public')
                ->withCount('members')
                ->latest()
                ->limit(1)
                ->get(),
            'activeCampaigns' => JointCampaign::where('campaign_status', 'running')
                ->withCount('members')
                ->latest()
                ->limit(1)
                ->get(),
            'growthExchanges' => GrowthExchangeRequest::where('status', 'pending')
                ->where(function ($q) use ($tenantId) {
                    $q->where('tenant_one', $tenantId)
                        ->orWhere('tenant_two', $tenantId);
                })
                ->with(['tenantOne', 'tenantTwo'])
                ->latest()
                ->limit(1)
                ->get(),
            'trendingMerchants' => TrustScore::byScore(75)
                ->byRank(50)
                ->with('tenant')
                ->orderBy('overall_score', 'desc')
                ->limit(1)
                ->get(),
            'partnerPodCount' => $tenantId ? GrowthPod::whereHas('members', fn ($q) => $q->where('tenant_id', $tenantId))->count() : 0,
            'joinedCampaigns' => $tenantId ? \App\Models\Growth\JointCampaignMember::where('tenant_id', $tenantId)->count() : 0,
            'exchangeCount' => $tenantId ? GrowthExchangeRequest::where('tenant_one', $tenantId)->where('status', 'pending')->count() : 0,
        ];

        return view('user.growth-network.index', $data + [
            'meta_data' => ['title' => translate('Growth Network')],
        ]);
    }

    public function discovery(Request $request): View
    {
        $tenant = app('tenant');
        $query = MerchantProfile::query()->with('tenant')
            ->where('tenant_id', '!=', $tenant->id);

        if ($request->filled('industry')) {
            $query->byIndustry($request->input('industry'));
        }

        if ($request->filled('location')) {
            $query->byLocation($request->input('location'));
        }

        $merchants = $query->orderBy('ai_score', 'desc')->paginate(12);

        return view('user.growth-network.discovery.index', [
            'merchants' => $merchants,
            'meta_data' => ['title' => translate('Merchant Discovery')],
        ]);
    }

    public function showMerchant(MerchantProfile $profile): View
    {
        $profile->load('tenant');
        return view('user.growth-network.discovery.show', [
            'profile'   => $profile,
            'meta_data' => ['title' => translate('Merchant Profile')],
        ]);
    }

    public function pods(): View
    {
        $pods = GrowthPod::where('visibility', 'public')
            ->withCount('members')
            ->latest()
            ->paginate(12);

        return view('user.growth-network.pods.index', [
            'pods'      => $pods,
            'meta_data' => ['title' => translate('Growth Pods')],
        ]);
    }

    public function showPod(GrowthPod $pod): View
    {
        $pod->loadCount('members');
        $posts = $pod->posts()->with('tenant')->latest()->paginate(10);
        
        return view('user.growth-network.pods.show', [
            'pod'       => $pod,
            'posts'     => $posts,
            'meta_data' => ['title' => $pod->name],
        ]);
    }

    public function campaigns(): View
    {
        $campaigns = JointCampaign::withCount('members')
            ->latest()
            ->paginate(12);

        return view('user.growth-network.campaigns.index', [
            'campaigns' => $campaigns,
            'meta_data' => ['title' => translate('Joint Campaigns')],
        ]);
    }

    public function showCampaign(JointCampaign $campaign): View
    {
        $campaign->loadCount('members', 'payments');
        $members = $campaign->members()->with('tenant')->get();

        return view('user.growth-network.campaigns.show', [
            'campaign'  => $campaign,
            'members'   => $members,
            'meta_data' => ['title' => $campaign->title],
        ]);
    }

    public function exchange(): View
    {
        $tenantId = auth_user('web')->tenant_id;
        $requests = GrowthExchangeRequest::where(function ($q) use ($tenantId) {
            $q->where('tenant_one', $tenantId)
                ->orWhere('tenant_two', $tenantId);
        })
        ->with(['tenantOne', 'tenantTwo'])
        ->latest()
        ->paginate(12);

        $partners = MerchantProfile::where('tenant_id', '!=', $tenantId)
            ->whereHas('tenant')
            ->with('tenant')
            ->limit(20)
            ->get();

        return view('user.growth-network.exchange.index', [
            'requests'  => $requests,
            'partners'  => $partners,
            'meta_data' => ['title' => translate('Growth Exchange')],
        ]);
    }

    public function sendExchangeRequest(Request $request): View
    {
        return view('user.growth-network.exchange.create');
    }

    public function matches(): View
    {
        $tenant = app('tenant');
        $matches = MerchantProfile::where('tenant_id', '!=', $tenant->id)
            ->whereHas('tenant')
            ->orderBy('ai_score', 'desc')
            ->limit(20)
            ->get()
            ->map(function ($profile) {
                return [
                    'tenant' => $profile->tenant,
                    'score' => $profile->ai_score,
                    'trust' => $profile->trust_score,
                    'followers' => $profile->followers,
                    'category' => $profile->store_category,
                ];
            });

        return view('user.growth-network.discovery.matches', [
            'matches'   => $matches,
            'meta_data' => ['title' => translate('Merchant Matches')],
        ]);
    }
}