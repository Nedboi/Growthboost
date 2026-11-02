<?php

namespace App\Jobs;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class BusinessSuccessWorker implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public function __construct(
        public readonly Tenant $tenant
    ) {}

    public function handle(): void
    {
        if (!$this->tenant->business_profiles()->exists()) {
            return;
        }

        $profile = $this->tenant->businessProfiles()->first();

        $successMetrics = $this->calculateSuccessMetrics($profile);

        $profile->update([
            'health_score' => $successMetrics['overall_score'] ?? 50,
            'content_strategy' => array_merge(
                $profile->content_strategy ?? [],
                ['success_metrics' => $successMetrics, 'updated_at' => now()]
            ),
        ]);
    }

    protected function calculateSuccessMetrics($profile): array
    {
        return [
            'profile_completion' => $this->calculateProfileCompletion($profile),
            'ai_readiness' => $this->calculateAiReadiness($profile),
            'growth_potential' => $this->calculateGrowthPotential($profile),
            'overall_score' => $this->calculateOverallScore($profile),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    protected function calculateProfileCompletion($profile): int
    {
        $score = 0;
        $total = 10;

        if ($profile->business_name) $score++;
        if ($profile->business_description) $score++;
        if ($profile->business_type) $score++;
        if ($profile->target_audiences) $score++;
        if ($profile->brand_personality) $score++;
        if ($profile->goals()->exists()) $score++;
        if ($profile->locations()->exists()) $score++;
        if ($profile->socialAccounts()->where('is_connected', true)->exists()) $score++;
        if ($profile->aiPreferences) $score++;
        if ($profile->logo_path) $score++;

        return (int) ($score / $total * 100);
    }

    protected function calculateAiReadiness($profile): int
    {
        $score = 0;
        $total = 6;

        if ($profile->content_strategy) $score++;
        if ($profile->hashtag_library) $score++;
        if ($profile->competitor_profiles) $score++;
        if ($profile->goals()->exists()) $score++;
        if ($profile->target_audiences) $score++;
        if ($profile->brand_voice) $score++;

        return (int) ($score / $total * 100);
    }

    protected function calculateGrowthPotential($profile): int
    {
        $score = 0;
        $total = 5;

        if (count($profile->goals ?? [])) $score++;
        if (count($profile->target_audiences ?? [])) $score++;
        if ($profile->physical_store || $profile->delivery_available) $score++;
        if ($profile->socialAccounts()->where('is_connected', true)->count() >= 2) $score++;
        if ($profile->business_type) $score++;

        return (int) ($score / $total * 100);
    }

    protected function calculateOverallScore($profile): int
    {
        $completion = $this->calculateProfileCompletion($profile);
        $readiness = $this->calculateAiReadiness($profile);
        $potential = $this->calculateGrowthPotential($profile);

        return (int) (($completion * 0.3) + ($readiness * 0.4) + ($potential * 0.3));
    }
}