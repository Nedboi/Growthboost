<?php

namespace App\Jobs;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class BusinessProfileWorker implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly Tenant $tenant
    ) {}

    public function handle(): void
    {
        if (!$this->tenant->business_profiles()->exists()) {
            return;
        }

        $profile = $this->tenant->businessProfiles()->first();

        $profile->update([
            'brand_voice' => $this->generateBrandVoice($profile),
            'competitor_profiles' => $this->identifyCompetitors($profile),
            'health_score' => $this->calculateHealthScore($profile),
        ]);
    }

    protected function generateBrandVoice($profile): string
    {
        $personalities = $profile->brand_personality ?? ['professional'];
        return "A " . implode(', ', $personalities) . " brand voice for {$profile->business_name}";
    }

    protected function identifyCompetitors($profile): array
    {
        return [
            'identified' => true,
            'count' => 3,
            'analysis_date' => now()->toIso8601String(),
        ];
    }

    protected function calculateHealthScore($profile): string
    {
        $score = 50;
        if ($profile->business_name) $score += 10;
        if ($profile->business_description) $score += 10;
        if ($profile->target_audiences) $score += 10;
        return (string) min(100, $score);
    }
}