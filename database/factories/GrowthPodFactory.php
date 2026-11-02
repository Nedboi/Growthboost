<?php

namespace Database\Factories;

use App\Models\Growth\GrowthPod;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class GrowthPodFactory extends Factory
{
    protected $model = GrowthPod::class;

    public function definition(): array
    {
        return [
            'uid' => Str::uuid(),
            'tenant_id' => Tenant::factory(),
            'name' => fake()->company() . ' ' . fake()->word() . ' Network',
            'slug' => fake()->unique()->slug(),
            'description' => fake()->paragraph(),
            'industry' => fake()->randomElement(['Fashion', 'Technology', 'Food & Beverage', 'Health & Wellness', 'Entertainment', 'Education', 'Finance', 'Real Estate']),
            'banner' => null,
            'icon' => null,
            'country' => fake()->country(),
            'state' => fake()->state(),
            'city' => fake()->city(),
            'visibility' => fake()->randomElement(['public', 'public', 'public', 'private']),
            'member_count' => fake()->numberBetween(50, 5000),
        ];
    }

    public function public(): static
    {
        return $this->state(fn (array $attributes) => [
            'visibility' => 'public',
        ]);
    }
}