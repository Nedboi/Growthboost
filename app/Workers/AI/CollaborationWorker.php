<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\Growth\JointCampaign;
use App\Models\Growth\MerchantMatch;
use App\Models\Growth\MerchantProfile;
use App\Models\Tenant;
use Illuminate\Support\Facades\Log;

class CollaborationWorker extends AiWorker
{
    protected string $name = 'Collaboration AI Worker';
    protected string $type = 'collaboration-worker';

    public function execute(AiEvent $event): mixed
    {
        $action = $event->payload['action'] ?? 'suggest';

        return match ($action) {
            'suggest' => $this->suggestCollaborations($event),
            'predict' => $this->predictSuccess($event),
            'optimize' => $this->optimizeCampaign($event),
            'generate' => $this->generateContent($event),
            default => $this->suggestCollaborations($event),
        };
    }

    protected function suggestCollaborations(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $limit = $event->payload['limit'] ?? 10;

        $profile = MerchantProfile::where('tenant_id', $tenant->id)->first();
        if (!$profile) {
            return ['status' => 'error', 'message' => 'Profile not found'];
        }

        $matches = MerchantMatch::where(function ($q) use ($tenant) {
            $q->where('tenant_one', $tenant->id)
                ->orWhere('tenant_two', $tenant->id);
        })
        ->where('status', 'pending')
        ->orderBy('match_score', 'desc')
        ->limit($limit)
        ->get();

        $collaborations = [];
        foreach ($matches as $match) {
            $otherTenantId = $match->tenant_one === $tenant->id ? $match->tenant_two : $match->tenant_one;
            $otherTenant = Tenant::find($otherTenantId);

            if ($otherTenant) {
                $collaborations[] = [
                    'match_id' => $match->id,
                    'tenant_id' => $otherTenantId,
                    'company_name' => $otherTenant->company_name,
                    'match_score' => $match->match_score,
                    'reason' => $match->reason,
                    'suggested_campaign' => $match->suggested_campaign ?? [],
                ];
            }
        }

        return [
            'status' => 'success',
            'collaborations' => $collaborations,
            'tenant_id' => $tenant->id,
        ];
    }

    protected function predictSuccess(AiEvent $event): array
    {
        $campaignId = $event->payload['campaign_id'] ?? null;
        $tenantId = $event->payload['tenant_id'] ?? null;

        if (!$campaignId && !$tenantId) {
            return ['status' => 'error', 'message' => 'Campaign ID or Tenant ID required'];
        }

        if ($campaignId) {
            $campaign = JointCampaign::find($campaignId);
            if (!$campaign) {
                return ['status' => 'error', 'message' => 'Campaign not found'];
            }

            $prediction = $this->predictCampaignSuccess($campaign);
        } else {
            $profile = MerchantProfile::where('tenant_id', $tenantId)->first();
            if (!$profile) {
                return ['status' => 'error', 'message' => 'Profile not found'];
            }

            $prediction = $this->predictCampaignSuccessFromProfile($profile);
        }

        return [
            'status' => 'success',
            'prediction' => $prediction,
        ];
    }

    protected function optimizeCampaign(AiEvent $event): array
    {
        $campaignId = $event->payload['campaign_id'] ?? null;
        if (!$campaignId) {
            return ['status' => 'error', 'message' => 'Campaign ID required'];
        }

        $campaign = JointCampaign::find($campaignId);
        if (!$campaign) {
            return ['status' => 'error', 'message' => 'Campaign not found'];
        }

        $optimizations = [
            'budget_recommendation' => $this->recommendBudget($campaign),
            'schedule_recommendation' => $this->recommendSchedule($campaign),
            'platform_recommendation' => $this->recommendPlatforms($campaign),
            'content_recommendation' => $this->recommendContent($campaign),
            'hashtag_recommendation' => $this->recommendHashtags($campaign),
        ];

        return [
            'status' => 'success',
            'campaign_id' => $campaignId,
            'optimizations' => $optimizations,
        ];
    }

    protected function generateContent(AiEvent $event): array
    {
        $campaignId = $event->payload['campaign_id'] ?? null;
        $tenantId = $event->payload['tenant_id'] ?? null;

        if (!$campaignId && !$tenantId) {
            return ['status' => 'error', 'message' => 'Campaign ID or Tenant ID required'];
        }

        $content = [];
        if ($campaignId) {
            $campaign = JointCampaign::find($campaignId);
            if ($campaign) {
                $content = $this->generateCampaignContent($campaign);
            }
        }

        return [
            'status' => 'success',
            'content' => $content,
        ];
    }

    protected function predictCampaignSuccess(JointCampaign $campaign): array
    {
        $totalMembers = $campaign->members()->count();
        $paidMembers = $campaign->members()->where('payment_status', 'paid')->count();
        $totalContribution = $campaign->getTotalContributions();

        $reach = 0;
        foreach ($campaign->members as $member) {
            $profile = MerchantProfile::where('tenant_id', $member->tenant_id)->first();
            if ($profile) {
                $reach += $profile->followers;
            }
        }

        $estimatedReach = $reach * 1.5;
        $estimatedClicks = $estimatedReach * 0.03;
        $estimatedConversions = $estimatedClicks * 0.02;
        $estimatedRevenue = $estimatedConversions * ($campaign->budget_per_business * 0.8);

        $successProbability = min(95, (
            ($paidMembers / max(1, $totalMembers)) * 30 +
            ($totalContribution > 0 ? 30 : 0) +
            ($reach > 10000 ? 20 : 10) +
            ($campaign->content_templates ? 15 : 5)
        ));

        return [
            'probability' => $successProbability,
            'estimated_reach' => $estimatedReach,
            'estimated_clicks' => $estimatedClicks,
            'estimated_conversions' => $estimatedConversions,
            'estimated_revenue' => $estimatedRevenue,
            'factors' => [
                'participation_rate' => $paidMembers / max(1, $totalMembers),
                'total_contribution' => $totalContribution,
                'member_count' => $totalMembers,
            ],
        ];
    }

    protected function predictCampaignSuccessFromProfile(MerchantProfile $profile): array
    {
        $score = $profile->ai_score;
        $trustScore = $profile->trust_score;
        $avgScore = ($score + $trustScore) / 2;

        $estimatedReach = $profile->followers * 2;
        $estimatedClicks = $estimatedReach * 0.03;
        $estimatedConversions = $estimatedClicks * 0.02;

        return [
            'probability' => min(95, $avgScore + 10),
            'estimated_reach' => $estimatedReach,
            'estimated_clicks' => $estimatedClicks,
            'estimated_conversions' => $estimatedConversions,
            'factors' => [
                'ai_score' => $score,
                'trust_score' => $trustScore,
                'followers' => $profile->followers,
            ],
        ];
    }

    protected function recommendBudget(JointCampaign $campaign): array
    {
        $minimumNeeded = $campaign->minimum_businesses * $campaign->budget_per_business;
        $optimalBasedOnReach = $campaign->members()->sum(function ($member) {
            $profile = MerchantProfile::where('tenant_id', $member->tenant_id)->first();
            return $profile ? $profile->followers * 0.10 : $campaign->budget_per_business;
        });

        return [
            'minimum_required' => $minimumNeeded,
            'recommended_total' => max($minimumNeeded, $optimalBasedOnReach),
            'per_business' => $campaign->budget_per_business,
            'suggested_increase' => $optimalBasedOnReach > $minimumNeeded,
        ];
    }

    protected function recommendSchedule(JointCampaign $campaign): array
    {
        return [
            'optimal_start_time' => '9:00 AM',
            'optimal_end_time' => '5:00 PM',
            'days_to_run' => 14,
            'posting_frequency' => 'daily',
            'peak_hours' => ['9:00 AM', '12:00 PM', '3:00 PM', '7:00 PM'],
        ];
    }

    protected function recommendPlatforms(JointCampaign $campaign): array
    {
        $platforms = ['instagram', 'facebook', 'tiktok', 'linkedin'];

        $categories = $campaign->content_templates ?? [];
        if (!empty($categories)) {
            return array_slice($platforms, 0, 3);
        }

        return $platforms;
    }

    protected function recommendContent(JointCampaign $campaign): array
    {
        $templates = [
            'introduction' => 'Campaign introduction post',
            'behind_the_scenes' => 'Behind the scenes content',
            'product_showcase' => 'Product showcase',
            'user_testimonial' => 'Customer testimonial',
            'call_to_action' => 'Call to action post',
            'summary' => 'Campaign summary',
        ];

        return $templates;
    }

    protected function recommendHashtags(JointCampaign $campaign): array
    {
        $industry = $campaign->industry;
        $baseHashtags = [
            '#GrowthBoost',
            '#BusinessCollaboration',
            '#' . str_replace(' ', '', $industry),
            '#' . str_replace(' ', '', strtolower($industry)) . 'Nation',
        ];

        $additionalHashtags = [
            '#SmallBusiness',
            '#EntrepreneurLife',
            '#Collab',
            '#TagAFriend',
        ];

        return array_merge($baseHashtags, $additionalHashtags);
    }

    protected function generateCampaignContent(JointCampaign $campaign): array
    {
        $content = [];
        $platforms = $campaign->platforms ?? ['instagram', 'facebook', 'tiktok'];

        foreach ($platforms as $platform) {
            $content[$platform] = $this->generatePlatformContent($campaign, $platform);
        }

        return $content;
    }

    protected function generatePlatformContent(JointCampaign $campaign, string $platform): array
    {
        return [
            'caption' => "Join us in our {$campaign->title} campaign! 🤝",
            'description' => $campaign->description ?? 'Exciting collaboration opportunity',
            'hashtags' => $this->recommendHashtags($campaign),
            'media_type' => 'image',
            'post_count' => 5,
        ];
    }
}