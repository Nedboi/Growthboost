<?php

namespace Database\Factories;

use App\Models\Growth\MerchantProfile;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class MerchantProfileFactory extends Factory
{
    protected $model = MerchantProfile::class;

    public function definition(): array
    {
        return [
            'uid' => Str::uuid(),
            'tenant_id' => Tenant::factory(),
            'store_category' => fake()->randomElement(['Fashion', 'Technology', 'Food & Beverage', 'Health & Wellness', 'Entertainment', 'Education', 'Finance', 'Real Estate', 'Beauty', 'Sports']),
            'audience' => [
                fake()->word(),
                fake()->word(),
                fake()->word(),
            ],
            'target_location' => [
                'country' => fake()->country(),
                'state' => fake()->state(),
            ],
            'average_product_price' => fake()->randomFloat(2, 10, 500),
            'followers' => fake()->numberBetween(500, 10000),
            'industries' => [fake()->word(), fake()->word()],
            'business_goals' => [fake()->sentence()],
            'ai_score' => fake()->numberBetween(60, 100),
            'trust_score' => fake()->numberBetween(50, 100),
            'collaboration_history' => [],
            'campaign_experience' => [],
            'content_strategy' => [],
            'audience_overlap' => [],
            'competitor_analysis' => [],
        ];
    }
}