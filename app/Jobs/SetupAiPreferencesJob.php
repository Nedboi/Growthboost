<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Models\BusinessProfile;
use App\Models\BusinessAIPreference;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SetupAiPreferencesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected string $queue = 'ai-medium';
    protected int $timeout = 30;

    public function __construct(
        public readonly Tenant $tenant,
        public readonly BusinessProfile $profile
    ) {}

    public function handle(): void
    {
        $preferences = [
            'voice_tone' => $this->determineVoiceTone(),
            'creativity_level' => $this->determineCreativityLevel(),
            'formality_level' => $this->determineFormalityLevel(),
            'include_hashtags' => true,
            'include_emoji' => false,
            'optimize_for_engagement' => true,
            'content_language' => $this->profile->locale ?? 'en',
            'content_timezone' => $this->profile->timezone ?? 'UTC',
            'posting_frequency' => $this->determinePostingFrequency(),
        ];

        BusinessAIPreference::updateOrCreate(
            ['tenant_id' => $this->tenant->id],
            array_merge($preferences, [
                'business_profile_id' => $this->profile->id,
            ])
        );

        Log::channel('ai')->info('AI preferences configured', [
            'tenant_id' => $this->tenant->id,
        ]);
    }

    protected function determineVoiceTone(): string
    {
        $industry = $this->profile->industry ?? $this->profile->business_type ?? 'general';

        $tones = [
            'healthcare' => 'Professional, Trusted, Empathetic',
            'food_and_beverage' => 'Friendly, Warm, Appetizing',
            'retail' => 'Stylish, Competitive, Convenient',
            'electronics' => 'Technical, Modern, Helpful',
            'fashion' => 'Stylish, Trendy, Aspirational',
            'general' => 'Professional, Friendly, Approachable',
        ];

        return $tones[$industry] ?? $tones['general'];
    }

    protected function determineCreativityLevel(): int
    {
        $revenue = $this->profile->total_revenue ?? 0;

        return match (true) {
            $revenue > 5000 => 7,
            $revenue > 1000 => 5,
            default => 3,
        };
    }

    protected function determineFormalityLevel(): int
    {
        $industry = $this->profile->industry ?? $this->profile->business_type ?? 'general';

        return match ($industry) {
            'healthcare' => 8,
            'professional_services' => 7,
            'food_and_beverage' => 4,
            default => 5,
        };
    }

    protected function determinePostingFrequency(): int
    {
        $sales = $this->profile->total_revenue ?? 0;

        return match (true) {
            $sales > 10000 => 5,
            $sales > 5000 => 3,
            default => 2,
        };
    }
}