<?php

namespace Database\Factories;

use App\Models\Growth\TrustScore;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class TrustScoreFactory extends Factory
{
    protected $model = TrustScore::class;

    public function definition(): array
    {
        $scores = [
            'response_rate_score' => rand(60, 100),
            'payment_history_score' => rand(60, 100),
            'collaboration_score' => rand(50, 100),
            'content_quality_score' => rand(60, 100),
        ];

        return [
            'uid' => Str::uuid(),
            'tenant_id' => Tenant::factory(),
            'total_rank' => rand(1, 50),
            'response_rate_score' => $scores['response_rate_score'],
            'payment_history_score' => $scores['payment_history_score'],
            'collaboration_score' => $scores['collaboration_score'],
            'content_quality_score' => $scores['content_quality_score'],
            'overall_score' => array_sum($scores) / count($scores),
            'details' => json_encode($scores),
            'calculated_at' => now(),
        ];
    }

    public function highScore(): static
    {
        return $this->state(fn (array $attributes) => [
            'overall_score' => rand(85, 100),
            'total_rank' => rand(1, 10),
        ]);
    }

    public function lowScore(): static
    {
        return $this->state(fn (array $attributes) => [
            'overall_score' => rand(40, 65),
            'total_rank' => rand(30, 100),
        ]);
    }
}