<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Models\BusinessProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateContentStrategyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected string $queue = 'ai-medium';
    protected int $timeout = 60;

    public function __construct(
        public readonly Tenant $tenant,
        public readonly BusinessProfile $profile
    ) {}

    public function handle(): void
    {
        $strategy = [
            'frequency' => $this->determinePostingFrequency(),
            'best_times' => $this->analyzeBestTimes(),
            'content_types' => $this->identifyContentTypes(),
            'hashtags' => $this->generateHashtagLibrary(),
            'platform_strategy' => $this->buildPlatformStrategy(),
        ];

        $this->profile->update([
            'content_strategy' => $strategy,
            'posting_frequency' => $strategy['frequency'],
        ]);

        Log::channel('ai')->info('Content strategy generated', [
            'tenant_id' => $this->tenant->id,
        ]);
    }

    protected function determinePostingFrequency(): int
    {
        $sales = $this->profile->total_revenue ?? 0;

        return match (true) {
            $sales > 10000 => 5,
            $sales > 1000 => 3,
            default => 2,
        };
    }

    protected function analyzeBestTimes(): array
    {
        return ['9:00 AM', '1:00 PM', '6:00 PM'];
    }

    protected function identifyContentTypes(): array
    {
        return ['product_spotlight', 'customer_testimonial', 'behind_the_scenes'];
    }

    protected function generateHashtagLibrary(): array
    {
        return ['#business', '#growth', '#success', '#innovation'];
    }

    protected function buildPlatformStrategy(): array
    {
        $platforms = ['instagram', 'facebook', 'website'];

        return array_map(fn ($p) => [
            'posts_per_week' => 3,
            'engagement_approach' => 'community',
        ], array_flip($platforms));
    }
}