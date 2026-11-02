<?php

namespace Database\Seeders;

use App\Models\TenantPlan;
use Illuminate\Database\Seeder;

class TenantPlanSeeder extends Seeder
{
    /**
     * Seed the tenant subscription packages.
     */
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Free',
                'slug' => 'free',
                'description' => 'Perfect for getting started with GrowthBoost',
                'price' => 0,
                'currency' => 'NGN',
                'billing_cycle' => 'monthly',
                'ai_tokens_limit' => 1000,
                'posts_per_month_limit' => 10,
                'storage_limit_mb' => 50,
                'social_accounts_limit' => 2,
                'websites_limit' => 1,
                'features' => [
                    'basic_ai_content',
                    'basic_analytics',
                    'community_access',
                ],
                'is_active' => true,
                'is_default' => true,
            ],
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'description' => 'For growing businesses that need more power',
                'price' => 5000,
                'currency' => 'NGN',
                'billing_cycle' => 'monthly',
                'ai_tokens_limit' => 10000,
                'posts_per_month_limit' => 100,
                'storage_limit_mb' => 500,
                'social_accounts_limit' => 5,
                'websites_limit' => 3,
                'features' => [
                    'advanced_ai_content',
                    'advanced_analytics',
                    'community_access',
                    'scheduled_publishing',
                    'basic_automation',
                ],
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'name' => 'Professional',
                'slug' => 'professional',
                'description' => 'For established brands scaling their content',
                'price' => 15000,
                'currency' => 'NGN',
                'billing_cycle' => 'monthly',
                'ai_tokens_limit' => 50000,
                'posts_per_month_limit' => 500,
                'storage_limit_mb' => 2000,
                'social_accounts_limit' => 10,
                'websites_limit' => 10,
                'features' => [
                    'advanced_ai_content',
                    'advanced_analytics',
                    'community_access',
                    'scheduled_publishing',
                    'advanced_automation',
                    'ai_optimization',
                    'priority_support',
                ],
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'name' => 'Business',
                'slug' => 'business',
                'description' => 'For teams and agencies managing multiple clients',
                'price' => 35000,
                'currency' => 'NGN',
                'billing_cycle' => 'monthly',
                'ai_tokens_limit' => 200000,
                'posts_per_month_limit' => 2000,
                'storage_limit_mb' => 10000,
                'social_accounts_limit' => 25,
                'websites_limit' => 25,
                'features' => [
                    'advanced_ai_content',
                    'advanced_analytics',
                    'community_access',
                    'scheduled_publishing',
                    'advanced_automation',
                    'ai_optimization',
                    'priority_support',
                    'team_collaboration',
                    'white_label',
                ],
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'name' => 'Enterprise',
                'slug' => 'enterprise',
                'description' => 'Custom solutions for large organizations',
                'price' => 100000,
                'currency' => 'NGN',
                'billing_cycle' => 'monthly',
                'ai_tokens_limit' => 1000000,
                'posts_per_month_limit' => 10000,
                'storage_limit_mb' => 50000,
                'social_accounts_limit' => 100,
                'websites_limit' => 100,
                'features' => [
                    'advanced_ai_content',
                    'advanced_analytics',
                    'community_access',
                    'scheduled_publishing',
                    'advanced_automation',
                    'ai_optimization',
                    'priority_support',
                    'team_collaboration',
                    'white_label',
                    'dedicated_manager',
                    'custom_integrations',
                    'api_access',
                ],
                'is_active' => true,
                'is_default' => false,
            ],
        ];

        foreach ($plans as $plan) {
            TenantPlan::updateOrCreate(
                ['slug' => $plan['slug']],
                $plan
            );
        }
    }
}
