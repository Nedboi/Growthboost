<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Growth\MerchantMatch;
use App\Models\Growth\MerchantProfile;
use App\Services\Growth\AIMatchingService;
use Illuminate\Http\Request;

class MerchantDiscoveryController extends Controller
{
    protected AIMatchingService $matchingService;

    public function __construct(AIMatchingService $matchingService)
    {
        $this->matchingService = $matchingService;
    }

    public function index(Request $request)
    {
        $tenant = app('tenant');

        $query = MerchantProfile::query()->with('tenant');

        if ($request->filled('industry')) {
            $query->byIndustry($request->input('industry'));
        }

        if ($request->filled('location')) {
            $query->byLocation($request->input('location'));
        }

        if ($request->filled('category')) {
            $query->byCategory($request->input('category'));
        }

        if ($request->filled('min_growth_score')) {
            $query->where('ai_score', '>=', $request->input('min_growth_score'));
        }

        if ($request->filled('min_followers')) {
            $query->where('followers', '>=', $request->input('min_followers'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where('store_category', 'like', "%{$search}%")
                ->orWhereHas('tenant', fn ($q) => $q->where('company_name', 'like', "%{$search}%"));
        }

        if ($request->filled('sort')) {
            $sort = $request->input('sort');
            switch ($sort) {
                case 'followers':
                    $query->orderBy('followers', 'desc');
                    break;
                case 'trust_score':
                    $query->join('trust_scores', 'merchant_profiles.tenant_id', '=', 'trust_scores.tenant_id')
                        ->orderBy('trust_scores.overall_score', 'desc');
                    break;
                case 'growth_score':
                    $query->orderBy('ai_score', 'desc');
                    break;
                default:
                    $query->orderBy('ai_score', 'desc');
            }
        }

        $merchants = $query->paginate($request->input('per_page', 20));

        return response()->json($merchants);
    }

    public function show(MerchantProfile $profile)
    {
        $profile->load('tenant');

        return response()->json($profile);
    }

    public function matches(Request $request)
    {
        $tenant = app('tenant');
        $limit = $request->input('limit', 10);

        $matches = $this->matchingService->generateMatches($tenant, $limit);

        return response()->json([
            'matches' => $matches,
            'tenant_id' => $tenant->id,
        ]);
    }

    public function suggestions(Request $request)
    {
        $tenant = app('tenant');
        $limit = $request->input('limit', 10);

        $suggestions = $this->matchingService->getSuggestedCollaborations($tenant, $limit);

        $suggestions->load('tenantOne', 'tenantTwo');

        return response()->json([
            'suggestions' => $suggestions,
            'tenant_id' => $tenant->id,
        ]);
    }

    public function industrySearch(Request $request)
    {
        $tenant = app('tenant');
        $industry = $request->input('industry');

        $merchants = MerchantProfile::byIndustry($industry)
            ->where('tenant_id', '!=', $tenant->id)
            ->orderBy('ai_score', 'desc')
            ->limit(20)
            ->get()
            ->map(fn ($profile) => [
                'tenant' => $profile->tenant,
                'score' => $profile->ai_score,
                'trust' => $profile->trust_score,
                'followers' => $profile->followers,
            ]);

        return response()->json($merchants);
    }

    public function locationSearch(Request $request)
    {
        $tenant = app('tenant');
        $country = $request->input('country');
        $state = $request->input('state');
        $city = $request->input('city');

        $merchants = MerchantProfile::byLocation($country, $state)
            ->where(function ($q) use ($city) {
                if ($city) {
                    $q->where('target_location', 'like', "%{$city}%");
                }
            })
            ->where('tenant_id', '!=', $tenant->id)
            ->orderBy('ai_score', 'desc')
            ->limit(20)
            ->get()
            ->map(fn ($profile) => [
                'tenant' => $profile->tenant,
                'location' => $profile->getPrimaryLocation(),
                'score' => $profile->ai_score,
            ]);

        return response()->json($merchants);
    }

    public function trending()
    {
        $merchants = MerchantProfile::highGrowth()
            ->orderBy('ai_score', 'desc')
            ->limit(10)
            ->get()
            ->map(fn ($profile) => [
                'tenant' => $profile->tenant,
                'score' => $profile->ai_score,
                'trust' => $profile->trust_score,
            ]);

        return response()->json($merchants);
    }

    public function calculateMatchScore(int $tenantId)
    {
        $tenant = app('tenant');

        $score = $this->matchingService->calculateMatchScore($tenant, \App\Models\Tenant::find($tenantId));

        return response()->json($score);
    }

    public function audienceOverlap(int $tenantId)
    {
        $tenant = app('tenant');

        $overlap = $this->matchingService->getAudienceOverlap($tenant, \App\Models\Tenant::find($tenantId));

        return response()->json([
            'tenant_one' => $tenant->id,
            'tenant_two' => $tenantId,
            'overlap_percentage' => $overlap * 100,
        ]);
    }

    public function industryFit(int $tenantId)
    {
        $tenant = app('tenant');

        $fit = $this->matchingService->analyzeIndustryFit($tenant, \App\Models\Tenant::find($tenantId));

        return response()->json($fit);
    }

    public function campaignIdeas()
    {
        $tenant = app('tenant');

        $ideas = $this->matchingService->getSuggestedCampaignIdeas($tenant);

        return response()->json($ideas);
    }
}