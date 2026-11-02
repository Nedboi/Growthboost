<?php

namespace App\Jobs;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateTargetAudienceProfileJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public function __construct(
        public readonly Tenant $tenant
    ) {}

    public function handle(): void
    {
        if (!$this->tenant->business_profiles()->exists()) {
            return;
        }

        $profile = $this->tenant->businessProfiles()->first();
        $audienceProfiles = $this->buildAudienceProfiles($profile);

        $profile->update([
            'content_strategy' => array_merge(
                $profile->content_strategy ?? [],
                ['audience_profiles' => $audienceProfiles]
            ),
        ]);
    }

    protected function buildAudienceProfiles($profile): array
    {
        $audiences = $profile->target_audiences ?? [];
        $profiles = [];

        foreach ($audiences as $audience) {
            $profiles[$audience] = $this->buildAudienceProfile($audience, $profile);
        }

        if (empty($profiles)) {
            $profiles = [
                'primary' => $this->buildDefaultAudienceProfile($profile),
            ];
        }

        return $profiles;
    }

    protected function buildAudienceProfile(string $audience, $profile): array
    {
        $demographics = $this->getDemographics($audience);
        $psychographics = $this->getPsychographics($audience);
        $behaviors = $this->getBehaviors($audience);

        return [
            'name' => ucfirst(str_replace('_', ' ', $audience)),
            'business_type' => $profile->business_type,
            'demographics' => $demographics,
            'psychographics' => $psychographics,
            'behaviors' => $behaviors,
            'communication_preferences' => $this->getCommunicationPreferences($audience),
            'content_preferences' => $this->getContentPreferences($audience),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    protected function getDemographics(string $audience): array
    {
        $demographics = [
            'age_range' => null,
            'gender' => null,
            'income_level' => null,
            'education' => null,
            'location' => 'Primary market',
        ];

        $audienceData = [
            'parents' => [
                'age_range' => '25-45',
                'gender' => 'Mixed',
                'income_level' => 'Middle to Upper',
            ],
            'students' => [
                'age_range' => '16-25',
                'gender' => 'Mixed',
                'income_level' => 'Lower to Middle',
            ],
            'professionals' => [
                'age_range' => '25-50',
                'gender' => 'Mixed',
                'income_level' => 'Middle to Upper',
            ],
            'businesses' => [
                'age_range' => 'Adults',
                'gender' => 'Mixed',
                'income_level' => 'Business Owners',
            ],
            'gamers' => [
                'age_range' => '15-35',
                'gender' => 'Mixed',
                'income_level' => 'Lower to Middle',
            ],
            'gym_learners' => [
                'age_range' => '18-45',
                'gender' => 'Mixed',
                'income_level' => 'Middle',
            ],
            'young_adults' => [
                'age_range' => '18-30',
                'gender' => 'Mixed',
                'income_level' => 'Lower to Middle',
            ],
            'families' => [
                'age_range' => '25-50',
                'gender' => 'Mixed',
                'income_level' => 'Middle',
            ],
            'corporate' => [
                'age_range' => '25-55',
                'gender' => 'Mixed',
                'income_level' => 'Upper',
            ],
        ];

        return array_merge($demographics, $audienceData[$audience] ?? []);
    }

    protected function getPsychographics(string $audience): array
    {
        $values = [
            'parents' => ['family', 'safety', 'quality', 'value'],
            'students' => ['education', 'trends', 'affordable', 'social'],
            'professionals' => ['efficiency', 'quality', 'trust', 'results'],
            'businesses' => ['growth', 'efficiency', 'results', 'innovation'],
            'gamers' => ['entertainment', 'competition', 'community', 'fun'],
            'gym_learners' => ['health', 'motivation', 'achievement', 'discipline'],
            'young_adults' => ['trend', 'authenticity', 'experience', 'value'],
            'families' => ['togetherness', 'safety', 'value', 'tradition'],
            'corporate' => ['efficiency', 'results', 'reliability', 'professionalism'],
        ];

        $lifestages = [
            'parents' => ['parenting', 'home management', 'family activities'],
            'students' => ['education', 'career planning', 'social life'],
            'professionals' => ['career growth', 'work-life balance', 'networking'],
            'businesses' => ['expansion', 'profitability', 'market share'],
            'gamers' => ['gaming', 'tech', 'entertainment'],
            'gym_learners' => ['fitness', 'nutrition', 'wellness'],
            'young_adults' => ['lifestyle', 'friendship', 'independence'],
            'families' => ['parenting', 'family time', 'home'],
            'corporate' => ['business growth', 'team management', 'strategy'],
        ];

        $interests = [
            'parents' => [' parenting tips', 'product reviews', 'family activities'],
            'students' => ['study tips', 'student discounts', 'campus life'],
            'professionals' => ['career advice', 'industry news', 'tools'],
            'businesses' => ['B2B solutions', 'industry trends', 'case studies'],
            'gamers' => ['game reviews', 'gaming news', 'streamers'],
            'gym_learners' => ['workout plans', 'nutrition', 'fitness tips'],
            'young_adults' => ['fashion', 'travel', 'lifestyle'],
            'families' => ['family activities', 'recipes', 'home tips'],
            'corporate' => ['business insights', 'leadership', 'innovation'],
        ];

        return [
            'values' => $values[$audience] ?? ['interest', 'quality', 'value'],
            'lifestages' => $lifestages[$audience] ?? ['engagement', 'growth', 'community'],
            'interests' => $interests[$audience] ?? ['products', 'services', 'offers'],
        ];
    }

    protected function getBehaviors(string $audience): array
    {
        $buying_habits = [
            'parents' => ['research-focused', 'value-driven', 'family-first'],
            'students' => ['price-sensitive', 'trend-following', 'peer-influenced'],
            'professionals' => ['quality-focused', 'time-sensitive', 'expert-opinion driven'],
            'businesses' => ['ROI-focused', 'comparison shopping', 'bulk purchasing'],
            'gamers' => ['early adopters', 'community-driven', 'deal-seekers'],
            'gym_learners' => ['health-focused', 'motivation-driven', 'community-oriented'],
            'young_adults' => ['impulse buyers', 'social media influenced', 'brand-aware'],
            'families' => ['planned purchases', 'value-focused', 'brand loyal'],
            'corporate' => ['bulk purchasing', 'long-term contracts', 'vendor evaluation'],
        ];

        $digital_behavior = [
            'social_media_usage' => 'Daily',
            'content_consumption' => 'Various platforms',
            'purchase_channels' => 'Online and offline',
            'review_checking' => 'Frequent',
        ];

        return [
            'buying_habits' => $buying_habits[$audience] ?? ['value-focused', 'quality-driven', 'research-based'],
            'digital_behavior' => $digital_behavior,
            'loyalty_traits' => ['Brand loyal', 'Referral source', 'Repeat customer'],
        ];
    }

    protected function getCommunicationPreferences(string $audience): array
    {
        $preferred_channels = [
            'parents' => ['Email', 'WhatsApp', 'SMS'],
            'students' => ['Instagram', 'TikTok', 'Snapchat'],
            'professionals' => ['LinkedIn', 'Email', 'Website'],
            'businesses' => ['Email', 'LinkedIn', 'Direct call'],
            'gamers' => ['Discord', 'YouTube', 'Twitch'],
            'gym_learners' => ['Instagram', 'WhatsApp', 'Email'],
            'young_adults' => ['Instagram', 'Snapchat', 'TikTok'],
            'families' => ['Email', 'Facebook', 'SMS'],
            'corporate' => ['Email', 'LinkedIn', 'Phone'],
        ];

        return [
            'preferred_channels' => $preferred_channels[$audience] ?? ['Email', 'Instagram', 'WhatsApp'],
            'frequency_preference' => 'Weekly or Less',
            'content_format' => 'Visual and Concise',
            'response_time_expected' => 'Within 24 hours',
        ];
    }

    protected function getContentPreferences(string $audience): array
    {
        $content_types = [
            'parents' => ['tips', 'product recommendations', 'family activities'],
            'students' => ['deals', 'reviews', 'trending'],
            'professionals' => ['guides', 'updates', 'case studies'],
            'businesses' => ['whitepapers', 'case studies', 'expert insights'],
            'gamers' => ['reviews', 'tutorials', 'news'],
            'gym_learners' => ['workout videos', 'nutrition tips', 'motivation'],
            'young_adults' => ['lifestyle', 'fashion', 'entertainment'],
            'families' => ['activities', 'recipes', 'family stories'],
            'corporate' => ['strategy', 'industry news', 'success stories'],
        ];

        return [
            'frequent_content_types' => $content_types[$audience] ?? ['updates', 'offers', 'tips'],
            'engagement_drivers' => ['Contests', 'User-generated content', 'Live sessions'],
            'avoid_content' => ['Too technical', 'Hard selling', 'Irrelevant'],
        ];
    }

    protected function buildDefaultAudienceProfile($profile): array
    {
        return [
            'name' => 'Primary Customers',
            'business_type' => $profile->business_type,
            'demographics' => [
                'age_range' => '18-45',
                'gender' => 'Mixed',
                'income_level' => 'Middle to Upper',
            ],
            'psychographics' => [
                'values' => ['quality', 'value', 'reliability'],
                'lifestages' => ['engagement', 'growth', 'community'],
                'interests' => ['products', 'services', 'offers'],
            ],
            'behaviors' => [
                'buying_habits' => ['research-based', 'value-focused'],
                'digital_behavior' => ['daily social use', 'online shopping', 'review checking'],
            ],
            'communication_preferences' => [
                'preferred_channels' => ['Email', 'Instagram', 'WhatsApp'],
                'frequency_preference' => 'Weekly',
            ],
            'generated_at' => now()->toIso8601String(),
        ];
    }
}