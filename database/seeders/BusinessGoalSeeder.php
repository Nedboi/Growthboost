<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class BusinessGoalSeeder extends Seeder
{
    public function run(): void
    {
        $goals = [
            [
                'value' => 'increase_sales',
                'title' => 'Increase Sales',
                'description' => 'Boost your revenue and sales conversions',
                'icon' => 'currency-dollar',
                'is_active' => true,
            ],
            [
                'value' => 'get_more_customers',
                'title' => 'Get More Customers',
                'description' => 'Attract new customers to your business',
                'icon' => 'people',
                'is_active' => true,
            ],
            [
                'value' => 'grow_instagram',
                'title' => 'Grow Instagram',
                'description' => 'Grow your Instagram following and engagement',
                'icon' => 'instagram',
                'is_active' => true,
            ],
            [
                'value' => 'improve_google_ranking',
                'title' => 'Improve Google Ranking',
                'description' => 'Improve your position in Google search results',
                'icon' => 'search',
                'is_active' => true,
            ],
            [
                'value' => 'increase_repeat_customers',
                'title' => 'Increase Repeat Customers',
                'description' => 'Build customer loyalty and retention',
                'icon' => 'arrow-clockwise',
                'is_active' => true,
            ],
            [
                'value' => 'reduce_dead_stock',
                'title' => 'Reduce Dead Stock',
                'description' => 'Move slow-selling inventory',
                'icon' => 'box',
                'is_active' => true,
            ],
            [
                'value' => 'sell_faster',
                'title' => 'Sell Faster',
                'description' => 'Accelerate your product turnover',
                'icon' => 'speedometer',
                'is_active' => true,
            ],
            [
                'value' => 'expand_locations',
                'title' => 'Expand Locations',
                'description' => 'Grow to new markets and locations',
                'icon' => 'geo-alt',
                'is_active' => true,
            ],
            [
                'value' => 'increase_website_traffic',
                'title' => 'Increase Website Traffic',
                'description' => 'Drive more visitors to your website',
                'icon' => 'bar-chart-line',
                'is_active' => true,
            ],
            [
                'value' => 'custom',
                'title' => 'Custom Goal',
                'description' => 'Set your own custom goals',
                'icon' => 'puzzle-piece',
                'is_active' => true,
            ],
        ];

        foreach ($goals as $goal) {
            \DB::table('business_goals')->updateOrInsert(
                ['value' => $goal['value']],
                $goal
            );
        }
    }
}