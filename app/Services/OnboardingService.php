<?php

namespace App\Services;

use App\Events\BusinessProfileGenerated;
use App\Events\OnboardingCompleted;
use App\Models\BusinessProfile;
use App\Models\Tenant;
use App\Repositories\BusinessProfileRepository;
use Illuminate\Support\Facades\DB;

class OnboardingService
{
    public function __construct(
        protected BusinessProfileRepository $profileRepository,
        protected OnboardingStateMachine $stateMachine
    ) {}

    public function createOrUpdateState(Tenant $tenant): OnboardingStateMachine
    {
        return new OnboardingStateMachine($tenant);
    }

    public function getOnboardingProgress(Tenant $tenant): OnboardingStateMachine
    {
        $stateMachine = new OnboardingStateMachine($tenant);

        return $stateMachine;
    }

    public function saveWelcomeData(Tenant $tenant, array $data): void
    {
        $this->stateMachine->saveScreenData('welcome', $data);
    }

    public function saveBusinessType(Tenant $tenant, string $type): void
    {
        $this->stateMachine->saveScreenData('business_type', ['type' => $type]);
    }

    public function saveBusinessInfo(Tenant $tenant, array $data): void
    {
        $this->stateMachine->saveScreenData('business_info', $data);
    }

    public function saveTargetAudience(Tenant $tenant, array $audiences): void
    {
        $this->stateMachine->saveScreenData('target_audience', ['audiences' => $audiences]);
    }

    public function saveLocationData(Tenant $tenant, array $data): void
    {
        $this->stateMachine->saveScreenData('location', $data);
    }

    public function saveGoalsData(Tenant $tenant, array $goals): void
    {
        $this->stateMachine->saveScreenData('goals', ['goals' => $goals]);
    }

    public function saveBrandPersonality(Tenant $tenant, array $personalities): void
    {
        $this->stateMachine->saveScreenData('brand_personality', ['personalities' => $personalities]);
    }

    public function saveConnectedAccounts(Tenant $tenant, array $accounts): void
    {
        $this->stateMachine->saveScreenData('connected_accounts', ['accounts' => $accounts]);
    }

    public function saveWhatsAppData(Tenant $tenant, array $data): void
    {
        $this->stateMachine->saveScreenData('whatsapp', $data);
    }

    public function generateBusinessProfile(Tenant $tenant): BusinessProfile
    {
        $screenData = $this->stateMachine->getScreenData();
        $progress = $this->stateMachine->getProgress();

        return DB::transaction(function () use ($tenant, $screenData, $progress) {
            $profile = $this->profileRepository->createForTenant($tenant, [
                'business_name' => $screenData['business_info']['name'] ?? null,
                'business_description' => $screenData['business_info']['description'] ?? null,
                'business_type' => $screenData['business_type']['type'] ?? null,
                'target_audiences' => $screenData['target_audience']['audiences'] ?? null,
                'brand_personality' => $screenData['brand_personality']['personalities'] ?? null,
                'profile_completed_at' => now(),
            ]);

            $completedSteps = $progress->completed_steps ?? [];
            $completedSteps[5] = [
                'completed_at' => now()->toIso8601String(),
                'data' => ['profile_id' => $profile->id],
            ];

            $progress->update([
                'completed_steps' => $completedSteps,
                'current_step' => 12,
                'completed_at' => now(),
            ]);

            event(new BusinessProfileGenerated($profile));

            return $profile;
        });
    }

    public function finalizeOnboarding(Tenant $tenant): void
    {
        event(new OnboardingCompleted($tenant));
    }

    public function resetOnboarding(Tenant $tenant): void
    {
        $stateMachine = new OnboardingStateMachine($tenant);
        $stateMachine->reset();
    }

    public function getBusinessTypeOptions(): array
    {
        return [
            ['value' => 'supermarket', 'label' => 'Supermarket'],
            ['value' => 'restaurant', 'label' => 'Restaurant'],
            ['value' => 'boutique', 'label' => 'Boutique'],
            ['value' => 'pharmacy', 'label' => 'Pharmacy'],
            ['value' => 'electronics', 'label' => 'Electronics'],
            ['value' => 'fashion', 'label' => 'Fashion'],
            ['value' => 'beauty', 'label' => 'Beauty'],
            ['value' => 'furniture', 'label' => 'Furniture'],
            ['value' => 'services', 'label' => 'Services'],
            ['value' => 'other', 'label' => 'Other'],
        ];
    }

    public function getTargetAudienceOptions(): array
    {
        return [
            ['value' => 'parents', 'label' => 'Parents'],
            ['value' => 'students', 'label' => 'Students'],
            ['value' => 'professionals', 'label' => 'Professionals'],
            ['value' => 'businesses', 'label' => 'Businesses'],
            ['value' => 'gamers', 'label' => 'Gamers'],
            ['value' => 'gym_learners', 'label' => 'Gym Lovers'],
            ['value' => 'young_adults', 'label' => 'Young Adults'],
            ['value' => 'families', 'label' => 'Families'],
            ['value' => 'corporate', 'label' => 'Corporate'],
            ['value' => 'custom', 'label' => 'Custom'],
        ];
    }

    public function getGoalOptions(): array
    {
        return [
            ['value' => 'increase_sales', 'label' => 'Increase Sales', 'icon' => 'sales'],
            ['value' => 'get_more_customers', 'label' => 'Get More Customers', 'icon' => 'customers'],
            ['value' => 'grow_instagram', 'label' => 'Grow Instagram', 'icon' => 'instagram'],
            ['value' => 'improve_google_ranking', 'label' => 'Improve Google Ranking', 'icon' => 'seo'],
            ['value' => 'increase_repeat_customers', 'label' => 'Increase Repeat Customers', 'icon' => 'repeat'],
            ['value' => 'reduce_dead_stock', 'label' => 'Reduce Dead Stock', 'icon' => 'stock'],
            ['value' => 'sell_faster', 'label' => 'Sell Faster', 'icon' => 'speed'],
            ['value' => 'expand_locations', 'label' => 'Expand Locations', 'icon' => 'location'],
            ['value' => 'increase_website_traffic', 'label' => 'Increase Website Traffic', 'icon' => 'traffic'],
            ['value' => 'custom', 'label' => 'Custom Goal', 'icon' => 'custom'],
        ];
    }

    public function getBrandPersonalityOptions(): array
    {
        return [
            ['value' => 'friendly', 'label' => 'Friendly', 'description' => 'Warm and approachable'],
            ['value' => 'luxury', 'label' => 'Luxury', 'description' => 'Premium and exclusive'],
            ['value' => 'professional', 'label' => 'Professional', 'description' => 'Authoritative and trustworthy'],
            ['value' => 'youthful', 'label' => 'Youthful', 'description' => 'Energetic and vibrant'],
            ['value' => 'funny', 'label' => 'Funny', 'description' => 'Humorous and entertaining'],
            ['value' => 'minimal', 'label' => 'Minimal', 'description' => 'Clean and simple'],
            ['value' => 'premium', 'label' => 'Premium', 'description' => 'High-quality and sophisticated'],
            ['value' => 'modern', 'label' => 'Modern', 'description' => 'Contemporary and innovative'],
            ['value' => 'bold', 'label' => 'Bold', 'description' => 'Confident and assertive'],
        ];
    }

    public function getSocialAccountOptions(): array
    {
        return [
            ['platform' => 'whatsapp', 'label' => 'WhatsApp Business', 'icon' => 'whatsapp'],
            ['platform' => 'instagram', 'label' => 'Instagram', 'icon' => 'instagram'],
            ['platform' => 'facebook', 'label' => 'Facebook', 'icon' => 'facebook'],
            ['platform' => 'tiktok', 'label' => 'TikTok', 'icon' => 'tiktok'],
            ['platform' => 'google', 'label' => 'Google Business Profile', 'icon' => 'google'],
            ['platform' => 'website', 'label' => 'Website', 'icon' => 'website'],
        ];
    }

    public function getAITeamMembers(): array
    {
        return [
            [
                'id' => 'business_advisor',
                'name' => 'Business Advisor',
                'role' => 'Strategic Planning',
                'description' => 'Provides business insights and strategic recommendations based on your industry and goals.',
                'icon' => 'briefcase',
            ],
            [
                'id' => 'marketing_manager',
                'name' => 'Marketing Manager',
                'role' => 'Campaign Strategy',
                'description' => 'Creates marketing campaigns tailored to your target audience and business objectives.',
                'icon' => 'megaphone',
            ],
            [
                'id' => 'seo_specialist',
                'name' => 'SEO Specialist',
                'role' => 'Search Optimization',
                'description' => 'Optimizes your online presence for Google and improves your search rankings.',
                'icon' => 'search',
            ],
            [
                'id' => 'social_media_manager',
                'name' => 'Social Media Manager',
                'role' => 'Content Strategy',
                'description' => 'Manages your social media accounts and creates engaging content for each platform.',
                'icon' => 'camera',
            ],
            [
                'id' => 'sales_assistant',
                'name' => 'Sales Assistant',
                'role' => 'Lead Generation',
                'description' => 'Helps identify potential customers and creates sales funnel strategies.',
                'icon' => 'trend-up',
            ],
            [
                'id' => 'customer_support',
                'name' => 'Customer Support AI',
                'role' => 'Customer Service',
                'description' => 'Answers customer questions and provides support through automated responses.',
                'icon' => 'chat',
            ],
            [
                'id' => 'inventory_manager',
                'name' => 'Inventory Manager',
                'role' => 'Stock Optimization',
                'description' => 'Monitors inventory levels and recommends restocking strategies.',
                'icon' => 'box',
            ],
            [
                'id' => 'trend_analyst',
                'name' => 'Trend Analyst',
                'role' => 'Market Intelligence',
                'description' => 'Analyzes market trends and competitor performance to identify opportunities.',
                'icon' => 'chart',
            ],
            [
                'id' => 'recommendation_ai',
                'name' => 'Recommendation AI',
                'role' => 'Product Suggestions',
                'description' => 'Recommends products and services to customers based on their preferences.',
                'icon' => 'star',
            ],
            [
                'id' => 'campaign_planner',
                'name' => 'Campaign Planner',
                'role' => 'Automation Planning',
                'description' => 'Designs and schedules automated marketing campaigns across all platforms.',
                'icon' => 'calendar',
            ],
        ];
    }
}
