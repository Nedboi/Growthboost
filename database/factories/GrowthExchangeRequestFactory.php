<?php

namespace Database\Factories;

use App\Models\Growth\GrowthExchangeRequest;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class GrowthExchangeRequestFactory extends Factory
{
    protected $model = GrowthExchangeRequest::class;

    public function definition(): array
    {
        $tenantOne = Tenant::inRandomOrder()->first();
        $tenantTwo = Tenant::where('id', '!=', $tenantOne->id)->inRandomOrder()->first();

        return [
            'uid' => Str::uuid(),
            'tenant_one' => $tenantOne->id,
            'tenant_two' => $tenantTwo->id,
            'status' => fake()->randomElement(['pending', 'pending', 'pending', 'accepted', 'declined', 'completed', 'cancelled']),
            'message' => fake()->sentence(12),
            'accepted_at' => rand(0, 1) ? now()->subDays(rand(1, 7)) : null,
            'completed_at' => rand(0, 1) ? now()->subDays(rand(1, 5)) : null,
            'requested_by' => User::factory(),
            'accepted_by' => rand(0, 1) ? User::factory() : null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'pending',
            'accepted_at' => null,
            'completed_at' => null,
        ]);
    }

    public function accepted(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'accepted',
            'accepted_at' => now()->subDays(rand(1, 7)),
        ]);
    }
}