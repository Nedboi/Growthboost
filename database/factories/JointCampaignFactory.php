<?php

namespace Database\Factories;

use App\Models\Growth\JointCampaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class JointCampaignFactory extends Factory
{
    protected $model = JointCampaign::class;

    public function definition(): array
    {
        return [
            'uid' => Str::uuid(),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'campaign_type' => fake()->randomElement(['audience_exchange', 'cross_promotion', 'bundle', 'affiliate', 'joint_marketing', 'co_branded']),
            'industry' => fake()->randomElement(['Fashion', 'Technology', 'Food & Beverage', 'Health & Wellness', 'Entertainment']),
            'budget_per_business' => fake()->randomFloat(2, 5000, 50000),
            'minimum_businesses' => 3,
            'maximum_businesses' => 10,
            'campaign_status' => fake()->randomElement(['pending', 'funding', 'running', 'completed', 'cancelled']),
            'platforms' => [fake()->randomElement(['instagram', 'tiktok', 'facebook', 'twitter', 'linkedin'])],
            'content_templates' => [],
            'schedule' => [],
            'success_criteria' => fake()->sentence(),
            'currency' => fake()->randomElement(['USD', 'NGN', 'EUR', 'GBP']),
            'created_by' => User::factory(),
        ];
    }

    public function running(): static
    {
        return $this->state(fn (array $attributes) => [
            'campaign_status' => 'running',
        ]);
    }
}