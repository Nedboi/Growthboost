<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\Growth\MerchantMatch;
use App\Models\Growth\MerchantProfile;
use App\Models\Tenant;
use Illuminate\Support\Facades\Log;

class MatchingWorker extends AiWorker
{
    protected string $name = 'Business Matching AI Worker';
    protected string $type = 'matching-worker';

    public function execute(AiEvent $event): mixed
    {
        $action = $event->payload['action'] ?? 'match';

        return match ($action) {
            'match' => $this->generateMatches($event),
            'calculate' => $this->calculateScores($event),
            'suggest' => $this->suggestPartners($event),
            'campaign' => $this->suggestCampaigns($event),
            default => $this->generateMatches($event),
        };
    }

    protected function generateMatches(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $limit = $event->payload['limit'] ?? 10;
        $minScore = $event->payload['min_score'] ?? 50;

        $profile = MerchantProfile::where('tenant_id', $tenant->id)->first();
        if (!$profile) {
            $profile = $this->createMerchantProfile($tenant);
        }

        $matches = $this->findMatchingMerchants($profile, $limit, $minScore);

        $createdMatches = [];
        foreach ($matches as $matchData) {
            if (!MerchantMatch::where('tenant_one', $tenant->id)
                ->where('tenant_two', $matchData['tenant_id'])
                ->exists()) {
                $match = MerchantMatch::create([
                    'tenant_one' => $tenant->id,
                    'tenant_two' => $matchData['tenant_id'],
                    'match_score' => $matchData['score'],
                    'reason' => $matchData['reason'],
                    'generated_by_ai' => 'matching-worker',
                    'status' => 'pending',
                    'processed_at' => now(),
                ]);
                $createdMatches[] = $match;
            }
        }

        return [
            'status' => 'success',
            'matches' => $createdMatches,
            'generated_for_tenant' => $tenant->id,
        ];
    }

    protected function calculateScores(AiEvent $event): array
    {
        $tenantId = $event->payload['tenant_id'] ?? null;
        if (!$tenantId) {
            return ['status' => 'error', 'message' => 'Tenant ID required'];
        }

        $profile = MerchantProfile::where('tenant_id', $tenantId)->first();
        if (!$profile) {
            $profile = $this->createMerchantProfile(Tenant::find($tenantId));
        }

        $score = $this->calculateCompatibilityScore($profile);

        return [
            'status' => 'success',
            'tenant_id' => $tenantId,
            'score' => $score,
            'profile' => $profile,
        ];
    }

    protected function suggestPartners(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $criteria = $event->payload['criteria'] ?? [];

        $potentialPartners = Tenant::whereHas('businessProfiles')
            ->where('id', '!=', $tenant->id)
            ->when($criteria['industry'] ?? null, fn ($q, $industry) => $q->whereHas('businessProfiles', fn ($q) => $q->where('industry', $industry)))
            ->when($criteria['location'] ?? null, fn ($q, $location) => $q->whereHas('businessProfiles', fn ($q) => $q->where('target_location', 'like', "%{$location}%")))
            ->limit($criteria['limit'] ?? 5)
            ->get();

        $partners = [];
        foreach ($potentialPartners as $potentialPartner) {
            $matchScore = $this->calculateMatchScore($tenant, $potentialPartner);
            $partners[] = [
                'tenant_id' => $potentialPartner->id,
                'company_name' => $potentialPartner->company_name,
                'match_score' => $matchScore['score'],
                'reason' => $matchScore['reason'],
            ];
        }

        usort($partners, fn ($a, $b) => $b['match_score'] <=> $a['match_score']);

        return [
            'status' => 'success',
            'partners' => array_slice($partners, 0, $criteria['limit'] ?? 5),
        ];
    }

    protected function suggestCampaigns(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $profile = MerchantProfile::where('tenant_id', $tenant->id)->first();

        if (!$profile) {
            $profile = $this->createMerchantProfile($tenant);
        }

        $industry = $profile->industries[0] ?? $profile->store_category;
        $suggestedCampaigns = $this->generateCampaignIdeas($industry, $profile);

        return [
            'status' => 'success',
            'campaigns' => $suggestedCampaigns,
        ];
    }

    protected function createMerchantProfile(Tenant $tenant): MerchantProfile
    {
        $profile = new MerchantProfile();
        $profile->tenant_id = $tenant->id;
        $profile->store_category = $tenant->businessProfiles()->first()?->business_type ?? 'services';
        $profile->audience = $tenant->businessProfiles()->first()?->target_audiences ?? [];
        $profile->target_location = $tenant->businessProfiles()->first()?->business_locations ?? [];
        $profile->followers = $tenant->businessProfiles()->first()?->followers ?? 0;
        $profile->industries = [$tenant->businessProfiles()->first()?->industry ?? 'general'];
        $profile->ai_score = 50;
        $profile->trust_score = 50;
        $profile->save();

        return $profile;
    }

    protected function findMatchingMerchants(MerchantProfile $profile, int $limit, float $minScore): array
    {
        $matches = [];
        $industries = $profile->industries ?? [$profile->store_category];

        $potentialMerchants = MerchantProfile::whereHas('tenant', fn ($q) => $q->where('id', '!=', $profile->tenant_id))
            ->where(function ($q) use ($industries) {
                $q->where(function ($subQ) use ($industries) {
                    foreach ($industries as $industry) {
                        $subQ->orWhere('industries', 'like', "%{$industry}%");
                    }
                });
            })
            ->limit($limit * 2)
            ->get();

        foreach ($potentialMerchants as $merchant) {
            $score = $this->calculateMatchScoreFromProfiles($profile, $merchant);
            if ($score['score'] >= $minScore) {
                $matches[] = [
                    'tenant_id' => $merchant->tenant_id,
                    'score' => $score['score'],
                    'reason' => $score['reason'],
                ];
            }
        }

        usort($matches, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($matches, 0, $limit);
    }

    protected function calculateCompatibilityScore(MerchantProfile $profile): float
    {
        $score = 50;

        if (!empty($profile->audiences)) {
            $score += 10;
        }
        if (!empty($profile->target_location)) {
            $score += 10;
        }
        if ($profile->followers > 100) {
            $score += 10;
        }
        if (!empty($profile->business_goals)) {
            $score += 10;
        }
        if (!empty($profile->content_strategy)) {
            $score += 10;
        }

        return min(100, $score);
    }

    protected function calculateMatchScore(Tenant $tenantOne, Tenant $tenantTwo): array
    {
        $profileOne = MerchantProfile::where('tenant_id', $tenantOne->id)->first();
        $profileTwo = MerchantProfile::where('tenant_id', $tenantTwo->id)->first();

        if (!$profileOne || !$profileTwo) {
            return ['score' => 0, 'reason' => 'Incomplete profiles'];
        }

        return $this->calculateMatchScoreFromProfiles($profileOne, $profileTwo);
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
            $score += 20;
            $reasons[] = 'Strong audience base';
        }

        $locationOne = $profileOne->getPrimaryLocation();
        $locationTwo = $profileTwo->getPrimaryLocation();
        if ($locationOne && $locationTwo && $locationOne === $locationTwo) {
            $score += 15;
            $reasons[] = 'Geographic proximity';
        }

        $audienceOverlap = $this->calculateAudienceOverlap($profileOne, $profileTwo);
        if ($audienceOverlap > 0.3) {
            $score += 20;
            $reasons[] = 'Audience overlap detected';
        } else if ($audienceOverlap > 0) {
            $score += 10;
            $reasons[] = 'Some audience overlap';
        }

        $score = min(100, $score);

        return [
            'score' => $score,
            'reason' => implode('; ', $reasons) ?: 'Potential for collaboration',
        ];
    }

    protected function calculateAudienceOverlap(MerchantProfile $profileOne, MerchantProfile $profileTwo): float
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

    protected function generateCampaignIdeas(string $industry, MerchantProfile $profile): array
    {
        $campaignTypes = ['joint_marketing', 'cross_promotion', 'bundle', 'affiliate'];
        $ideas = [];

        foreach ($campaignTypes as $type) {
            $ideas[] = [
                'type' => $type,
                'title' => ucfirst(str_replace('_', ' ', $type)) . " Campaign",
                'description' => "Collaboration campaign in the {$industry} industry",
                'recommended_businesses' => 3,
                'estimated_reach' => $profile->followers * 1.5,
                'estimated_conversions' => $profile->followers * 0.02,
            ];
        }

        return $ideas;
    }
}