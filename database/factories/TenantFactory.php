<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class TenantFactory extends Factory
{
    protected $model = \App\Models\Tenant::class;

    public function definition(): array
    {
        return [
            'uid' => Str::uuid(),
            'company_name' => fake()->company(),
            'subdomain' => fake()->unique()->slug(),
            'domain' => fake()->url(),
            'logo_path' => null,
            'primary_color' => '#7f56d9',
            'secondary_color' => '#ffbf00',
            'timezone' => 'UTC',
            'locale' => 'en',
            'settings' => [],
            'trial_ends_at' => now()->addDays(14),
            'subscription_ends_at' => null,
        ];
    }
}