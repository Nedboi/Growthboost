<?php

namespace App\Jobs;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateHashtagLibraryJob implements ShouldQueue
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
        $businessType = $profile->business_type ?? 'general';
        $targetAudiences = $profile->target_audiences ?? [];

        $hashtagLibrary = $this->generateHashtagLibrary($businessType, $targetAudiences);

        $profile->update([
            'hashtag_library' => $hashtagLibrary,
        ]);
    }

    protected function generateHashtagLibrary(string $businessType, array $audiences): array
    {
        $coreTags = ['#business', '#growth', '#success', '#opportunity', '#motivation'];

        $industryTags = [
            'supermarket' => ['#grocery', '#freshproduce', '#market', '#shopping', '#local'],
            'restaurant' => ['#foodie', '#food', '#dinner', '#lunch', '#restaurant'],
            'boutique' => ['#boutique', '#fashion', '#style', '#unique', '#shopping'],
            'pharmacy' => ['#pharmacy', '#health', '#wellness', '#medicines', '#care'],
            'electronics' => ['#tech', '#electronics', '#gadgets', '#innovation', '#review'],
            'fashion' => ['#fashion', '#style', '#outfit', '#trend', '#look'],
            'beauty' => ['#beauty', '#skincare', '#makeup', '#beautyhaul', '#glow'],
            'furniture' => ['#furniture', '#homedecor', '#interior', '#homedesign', '#style'],
            'services' => ['#services', '#consulting', '#professional', '#expert', '#solution'],
        ];

        $audienceTags = [
            'parents' => ['#parents', '#momlife', '#daddylife', '#family', '#parenting'],
            'students' => ['#student', '#study', '#campus', '#education', '#learning'],
            'professionals' => ['#professional', '#career', '#business', '#entrepreneur', '#success'],
            'businesses' => ['#business', '#entrepreneur', '#startup', '#commerce', '#b2b'],
            'gamers' => ['#gaming', '#gamer', '#playstation', '#xbox', '#pcgaming'],
            'gym_learners' => ['#fitness', '#gym', '#workout', '#healthylifestyle', '#wellness'],
            'young_adults' => ['#youngadult', '#youth', '#trend', '#lifestyle', '#vibes'],
            'families' => ['#family', '#familytime', '#togetherness', '#home', '#love'],
            'corporate' => ['#corporate', '#business', '#professional', '#office', '#teams'],
        ];

        $tags = $coreTags;

        if (isset($industryTags[$businessType])) {
            $tags = array_merge($tags, $industryTags[$businessType]);
        }

        foreach ($audiences as $audience) {
            if (isset($audienceTags[$audience])) {
                $tags = array_merge($tags, $audienceTags[$audience]);
            }
        }

        return [
            'generated_at' => now()->toIso8601String(),
            'business_type' => $businessType,
            'tags' => array_unique($tags),
            'count' => count(array_unique($tags)),
        ];
    }
}