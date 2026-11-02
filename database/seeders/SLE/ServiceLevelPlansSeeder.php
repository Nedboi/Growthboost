<?php

use App\Models\AI\ServiceLevelPlan;
use Illuminate\Database\Seeder;

class ServiceLevelPlansSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'description' => 'Basic AI marketing services',
                'marketing_campaigns' => 2,
                'seo_articles' => 1,
                'social_posts' => 8,
                'upsell_campaigns' => 2,
                'cross_sell_campaigns' => 1,
                'inventory_reviews' => 1,
                'supplier_reviews' => 0,
                'pricing_reviews' => 0,
                'business_reports' => 1,
                'strategy_reviews' => 0,
                'bi_reports' => 0,
                'dead_stock_reviews' => 0,
                'customer_retention_campaigns' => 1,
            ],
            [
                'name' => 'Professional',
                'slug' => 'professional',
                'description' => 'Enhanced AI marketing services',
                'marketing_campaigns' => 5,
                'seo_articles' => 5,
                'social_posts' => 20,
                'upsell_campaigns' => 5,
                'cross_sell_campaigns' => 5,
                'inventory_reviews' => 2,
                'supplier_reviews' => 1,
                'pricing_reviews' => 1,
                'business_reports' => 2,
                'strategy_reviews' => 1,
                'bi_reports' => 1,
                'dead_stock_reviews' => 1,
                'customer_retention_campaigns' => 2,
            ],
            [
                'name' => 'Enterprise',
                'slug' => 'enterprise',
                'description' => 'Full AI marketing operations',
                'marketing_campaigns' => 20,
                'seo_articles' => 15,
                'social_posts' => 50,
                'upsell_campaigns' => 10,
                'cross_sell_campaigns' => 10,
                'inventory_reviews' => 5,
                'supplier_reviews' => 3,
                'pricing_reviews' => 3,
                'business_reports' => 5,
                'strategy_reviews' => 3,
                'bi_reports' => 3,
                'dead_stock_reviews' => 3,
                'customer_retention_campaigns' => 5,
            ],
            [
                'name' => 'Unlimited',
                'slug' => 'unlimited',
                'description' => 'Unlimited AI marketing services',
                'marketing_campaigns' => 0,
                'seo_articles' => 0,
                'social_posts' => 0,
                'upsell_campaigns' => 0,
                'cross_sell_campaigns' => 0,
                'inventory_reviews' => 0,
                'supplier_reviews' => 0,
                'pricing_reviews' => 0,
                'business_reports' => 0,
                'strategy_reviews' => 0,
                'bi_reports' => 0,
                'dead_stock_reviews' => 0,
                'customer_retention_campaigns' => 0,
            ],
        ];

        foreach ($plans as $plan) {
            ServiceLevelPlan::updateOrCreate(
                ['slug' => $plan['slug']],
                $plan
            );
        }
    }
}