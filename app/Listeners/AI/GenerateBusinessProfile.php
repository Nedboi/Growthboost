<?php

namespace App\Listeners\AI;

use App\Events\BusinessProfileGenerated;
use App\Jobs\GenerateHealthScoreJob;
use App\Models\BusinessAIPreference;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class GenerateBusinessProfile implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 2;
    public int $timeout = 60;

    public function handle(BusinessProfileGenerated $event): void
    {
        $profile = $event->businessProfile;
        $tenant = $event->tenant;

        GenerateHealthScoreJob::dispatch($tenant);

        $this->createAiPreferences($tenant, $profile);
    }

    protected function createAiPreferences($tenant, $profile): void
    {
        $personalities = $profile->brand_personality ?? ['professional'];
        $tone = implode(', ', $personalities);

        BusinessAIPreference::updateOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'business_profile_id' => $profile->id,
                'voice_tone' => $tone,
                'creativity_level' => 5,
                'formality_level' => 5,
                'include_hashtags' => true,
                'include_emoji' => false,
                'optimize_for_engagement' => true,
                'content_language' => $profile->locale ?? 'en',
                'content_timezone' => $profile->timezone ?? 'UTC',
                'posting_frequency' => 3,
                'seo_optimized' => true,
                'social_sharing_enabled' => true,
            ]
        );
    }
}