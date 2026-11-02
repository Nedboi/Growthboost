<?php

namespace App\Jobs;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateHealthScoreJob implements ShouldQueue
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
        $healthScore = $this->calculateHealthScore($profile);

        $profile->update([
            'health_score' => $healthScore['overall_score'],
            'content_strategy' => array_merge(
                $profile->content_strategy ?? [],
                ['health_score_details' => $healthScore]
            ),
        ]);
    }

    protected function calculateHealthScore($profile): array
    {
        $components = [
            'profile_completeness' => $this->calculateCompletenessScore($profile),
            'social_health' => $this->calculateSocialHealth($profile),
            'content_health' => $this->calculateContentHealth($profile),
            'ai_readiness' => $this->calculateAiReadiness($profile),
        ];

        $overall = array_sum($components) / count($components);

        return [
            'overall_score' => (int) $overall,
            'components' => $components,
            'generated_at' => now()->toIso8601String(),
            'grade' => $this->getGrade($overall),
        ];
    }

    protected function calculateCompletenessScore($profile): int
    {
        $score = 0;
        $max = 100;

        if ($profile->business_name) $score += 15;
        if ($profile->business_description) $score += 15;
        if ($profile->business_type) $score += 10;
        if ($profile->target_audiences && count($profile->target_audiences)) $score += 15;
        if ($profile->brand_personality && count($profile->brand_personality)) $score += 10;
        if ($profile->goals()->exists()) $score += 10;
        if ($profile->locations()->exists()) $score += 10;
        if ($profile->aiPreferences) $score += 5;
        if ($profile->logo_path) $score += 10;

        return (int) min(100, $score);
    }

    protected function calculateSocialHealth($profile): int
    {
        $accounts = $profile->socialAccounts;
        if ($accounts->isEmpty()) return 0;

        $connected = $accounts->where('is_connected', true)->count();
        $verified = $accounts->where('is_verified', true)->count();
        $total = $accounts->count();

        return (int) (($connected * 50 / $total) + ($verified * 50 / $total));
    }

    protected function calculateContentHealth($profile): int
    {
        $score = 50;

        if ($profile->content_strategy) $score += 25;
        if ($profile->hashtag_library) $score += 15;
        if ($profile->competitor_profiles) $score += 10;

        return (int) min(100, $score);
    }

    protected function calculateAiReadiness($profile): int
    {
        $score = 0;

        if ($profile->brand_voice) $score += 20;
        if ($profile->target_audiences) $score += 20;
        if ($profile->goals()->exists()) $score += 20;
        if ($profile->content_strategy) $score += 20;
        if ($profile->hashtag_library) $score += 10;
        if ($profile->competitor_profiles) $score += 10;

        return (int) min(100, $score);
    }

    protected function getGrade(float $score): string
    {
        return match (true) {
            $score >= 90 => 'A+',
            $score >= 80 => 'A',
            $score >= 70 => 'B',
            $score >= 60 => 'C',
            $score >= 50 => 'D',
            default => 'F',
        };
    }
}