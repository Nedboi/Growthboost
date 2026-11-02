<?php

namespace App\Services\Growth;

use App\Models\Growth\MerchantMatch;
use App\Models\Growth\MerchantProfile;
use App\Models\Tenant;
use Illuminate\Support\Collection;

class AIMatchingService
{
    protected int $minMatchScore = 50;
    protected int $defaultLimit = 10;

    public function calculateMatchScore(Tenant $tenantOne, Tenant $tenantTwo): array
    {
        $profileOne = $this->getOrCreateProfile($tenantOne);
        $profileTwo = $this->getOrCreateProfile($tenantTwo);

        return $this->calculateMatchScoreFromProfiles($profileOne, $profileTwo);
    }

    public function generateMatches(Tenant $tenant, int $limit = 10, float $minScore = 50): Collection
    {
        $this->minMatchScore = (int)($minScore * 100);
        $this->defaultLimit = $limit;

        $partners = $this->findMatchingPartners($tenant, $limit);

        $matches = collect();
        foreach ($partners as $partner) {
            $existingMatch = MerchantMatch::where('tenant_one', $tenant->id)
                ->where('tenant_two', $partner->id)
                ->orWhere('tenant_one', $partner->id)
                ->where('tenant_two', $tenant->id)
                ->first();

            if (!$existingMatch) {
                $matchData = $this->calculateMatchScore($tenant, $partner);

                if ($matchData['score'] >= $minScore) {
                    $match = MerchantMatch::create([
                        'tenant_one' => $tenant->id,
                        'tenant_two' => $partner->id,
                        'match_score' => $matchData['score'],
                        'reason' => $matchData['reason'],
                        'generated_by_ai' => 'matching-worker',
                        'suggested_campaign' => $matchData['suggested_campaign'] ?? [],
                        'status' => 'pending',
                    ]);
                    $matches->push($match);
                }
            }
        }

        return $matches;
    }

    public function getSuggestedCollaborations(Tenant $tenant, int $limit = 10): Collection
    {
        return MerchantMatch::where(function ($q) use ($tenant) {
            $q->where('tenant_one', $tenant->id)
                ->orWhere('tenant_two', $tenant->id);
        })
        ->where('status', 'pending')
        ->orderBy('match_score', 'desc')
        ->limit($limit)
        ->get();
    }

    public function predictSuccess(MerchantProfile $profile): array
    {
        $score = $profile->ai_score;
        $trustScore = $profile->trust_score;
        $avgScore = ($score + $trustScore) / 2;

        $estimatedReach = $profile->followers * 2;
        $estimatedClicks = $estimatedReach * 0.03;
        $estimatedConversions = $estimatedClicks * 0.02;
        $estimatedRevenue = $estimatedConversions * 500;

        $factors = [];

        if ($profile->content_strategy) {
            $factors[] = 'Has content strategy';
            $avgScore += 5;
        }
        if ($profile->business_goals) {
            $factors[] = 'Has defined business goals';
            $avgScore += 5;
        }
        if ($profile->followers > 1000) {
            $factors[] = 'Strong audience base';
            $avgScore += 10;
        }

        $probability = min(95, $avgScore + 10);

        return [
            'probability' => $probability,
            'estimated_reach' => $estimatedReach,
            'estimated_clicks' => $estimatedClicks,
            'estimated_conversions' => $estimatedConversions,
            'estimated_revenue' => $estimatedRevenue,
            'factors' => $factors,
        ];
    }

    public function getAudienceOverlap(Tenant $tenantOne, Tenant $tenantTwo): float
    {
        $profileOne = $this->getOrCreateProfile($tenantOne);
        $profileTwo = $this->getOrCreateProfile($tenantTwo);

        $audienceOne = $profileOne->audience ?? [];
        $audienceTwo = $profileTwo->audience ?? [];

        if (empty($audienceOne) || empty($audienceTwo)) {
            return 0;
        }

        $intersection = count(array_intersect($audienceOne, $audienceTwo));
        $union = count(array_unique(array_merge($audienceOne, $audienceTwo)));

        return $union > 0 ? $intersection / $union : 0;
    }

    public function analyzeIndustryFit(Tenant $tenantOne, Tenant $tenantTwo): array
    {
        $profileOne = $this->getOrCreateProfile($tenantOne);
        $profileTwo = $this->getOrCreateProfile($tenantTwo);

        $industriesOne = $profileOne->industries ?? [$profileOne->store_category];
        $industriesTwo = $profileTwo->industries ?? [$profileTwo->store_category];

        $commonIndustries = array_intersect($industriesOne, $industriesTwo);
        $complementaryIndustries = array_diff($industriesTwo, $industriesOne);

        return [
            'common_industries' => $commonIndustries,
            'complementary_industries' => $complementaryIndustries,
            'industry_synergy_score' => count($commonIndustries) * 20 + count($complementaryIndustries) * 10,
        ];
    }

    public function getSuggestedCampaignIdeas(Tenant $tenant): Collection
    {
        $profile = $this->getOrCreateProfile($tenant);
        $industry = $profile->store_category;

        $ideas = Collection::make([
            [
                'type' => 'cross_promotion',
                'title' => 'Cross-Promotion with Similar Businesses',
                'description' => "Partner with businesses in {$industry} for mutual promotion",
                'expected_reach' => $profile->followers * 1.5,
                'recommended_businesses' => 3,
            ],
            [
                'type' => 'joint_marketing',
                'title' => 'Joint Marketing Campaign',
                'description' => "Collaborate on a joint marketing campaign targeting shared audiences",
                'expected_reach' => $profile->followers * 2,
                'recommended_businesses' => 5,
            ],
            [
                'type' => 'affiliate',
                'title' => 'Affiliate Partnership Program',
                'description' => 'Set up an affiliate program with complementary businesses',
                'expected_reach' => $profile->followers * 3,
                'recommended_businesses' => 2,
            ],
            [
                'type' => 'bundle',
                'title' => 'Product Bundle Offer',
                'description' => 'Create bundled offers with complementary product sellers',
                'expected_reach' => $profile->followers * 1.2,
                'recommended_businesses' => 4,
            ],
        ]);

        return $ideas;
    }

    protected function getOrCreateProfile(Tenant $tenant): MerchantProfile
    {
        return MerchantProfile::firstOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'store_category' => $tenant->businessProfiles()->first()?->business_type ?? 'services',
                'followers' => 0,
                'ai_score' => 50,
                'trust_score' => 50,
            ]
        );
    }

    protected function calculateMatchScoreFromProfiles(MerchantProfile $profileOne, MerchantProfile $profileTwo): array
    {
        $score = 0;
        $reasons = [];

        $industriesOne = $profileOne->industries ?? [$profileOne->store_category];
        $industriesTwo = $profileTwo->industries ?? [$profileTwo->store_category];

        $commonIndustries = array_intersect($industriesOne, $industriesTwo);
        if (!empty($commonIndustries)) {
            $industryScore = count($commonIndustries) * 15;
            $score += min(40, $industryScore);
            $reasons[] = 'Shared industries: ' . implode(', ', $commonIndustries);
        }

        $followingOne = $profileOne->followers ?? 0;
        $followingTwo = $profileTwo->followers ?? 0;
        $avgFollowers = ($followingOne + $followingTwo) / 2;
        if ($avgFollowers > 500) {
            $score += 15;
            $reasons[] = 'Strong audience base';
        } elseif ($avgFollowers > 100) {
            $score += 10;
            $reasons[] = 'Good audience size';
        }

        $locationOne = $profileOne->getPrimaryLocation();
        $locationTwo = $profileTwo->getPrimaryLocation();
        if ($locationOne && $locationTwo && $locationOne === $locationTwo) {
            $score += 15;
            $reasons[] = 'Geographic proximity';
        }

        $audienceOverlap = $this->calculateAudienceOverlapByProfiles($profileOne, $profileTwo);
        if ($audienceOverlap > 0.3) {
            $score += 20;
            $reasons[] = 'Audience overlap detected';
        } elseif ($audienceOverlap > 0) {
            $score += 10;
            $reasons[] = 'Some audience overlap';
        }

        $trustOne = $profileOne->trust_score ?? 0;
        $trustTwo = $profileTwo->trust_score ?? 0;
        $avgTrust = ($trustOne + $trustTwo) / 2;
        if ($avgTrust > 70) {
            $score += 10;
            $reasons[] = 'High trust scores';
        }

        $score = min(100, $score);

        return [
            'score' => $score,
            'reason' => implode('; ', $reasons) ?: 'Potential for collaboration',
            'suggested_campaign' => $this->generateCampaignSuggestion($profileOne, $profileTwo),
        ];
    }

    protected function calculateAudienceOverlapByProfiles(MerchantProfile $profileOne, MerchantProfile $profileTwo): float
    {
        $audienceOne = $profileOne->audience ?? [];
        $audienceTwo = $profileTwo->audience ?? [];

        if (empty($audienceOne) || empty($audienceTwo)) {
            return 0;
        }

        $intersection = count(array_intersect($audienceOne, $audienceTwo));
        $union = count(array_unique(array_merge($audienceOne, $audienceTwo)));

        return $union > 0 ? $intersection / $union : 0;
    }

    protected function findMatchingPartners(Tenant $tenant, int $limit): Collection
    {
        $profile = $this->getOrCreateProfile($tenant);
        $industries = $profile->industries ?? [$profile->store_category];

        $query = MerchantProfile::whereHas('tenant', fn ($q) => $q->where('id', '!=', $tenant->id));

        foreach ($industries as $industry) {
            $query->orWhere('industries', 'like', "%{$industry}%");
        }

        return $query->limit($limit * 3)
            ->get();
    }

    protected function generateCampaignSuggestion(MerchantProfile $profileOne, MerchantProfile $profileTwo): array
    {
        $industry = $profileOne->store_category;

        return [
            'type' => 'joint_marketing',
            'title' => "{$industry} Collaboration Campaign",
            'description' => "A joint campaign for {$industry} businesses",
            'estimated_reach' => ($profileOne->followers + $profileTwo->followers) * 1.5,
            'estimated_conversions' => ($profileOne->followers + $profileTwo->followers) * 0.02,
            'recommended_budget' => min($profileOne->followers, $profileTwo->followers) * 0.10,
        ];
    }
}