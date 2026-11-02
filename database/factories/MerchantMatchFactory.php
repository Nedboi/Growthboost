<?php

namespace Database\Factories;

use App\Models\Growth\MerchantMatch;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class MerchantMatchFactory extends Factory
{
    protected $model = MerchantMatch::class;

    public function definition(): array
    {
        $tenantOne = Tenant::inRandomOrder()->first();
        $tenantTwo = Tenant::where('id', '!=', $tenantOne->id)->inRandomOrder()->first();

        return [
            'uid' => Str::uuid(),
            'tenant_one' => $tenantOne->id,
            'tenant_two' => $tenantTwo->id,
            'match_score' => fake()->numberBetween(60, 99),
            'reason' => fake()->sentence(8),
            'generated_by_ai' => 'AI-MATCH-V1',
            'matching_factors' => [
                'industry' => fake()->randomElement(['Fashion', 'Technology', 'Food & Beverage', 'Health & Wellness']),
                'audience_overlap' => rand(30, 70),
                'geographic_proximity' => rand(50, 100),
            ],
            'suggested_campaign' => [],
            'status' => fake()->randomElement(['pending', 'pending', 'pending', 'accepted', 'declined']),
            'processed_at' => rand(0, 1) ? now() : null,
        ];
    }
}