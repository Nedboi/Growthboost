<?php

namespace App\Listeners\AI;

use App\Events\OnboardingCompleted;
use App\Jobs\BusinessSuccessWorker;
use App\Jobs\CampaignWorker;
use App\Jobs\ContentCalendarWorker;
use App\Jobs\RecommendationWorker;
use App\Jobs\SeoWorker;
use App\Jobs\TrendWorker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class DispatchOnboardingWorkers implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 2;

    public int $timeout = 30;

    public function handle(OnboardingCompleted $event): void
    {
        $tenant = $event->tenant;

        TrendWorker::dispatch($tenant);
        SeoWorker::dispatch($tenant);
        CampaignWorker::dispatch($tenant);
        ContentCalendarWorker::dispatch($tenant);
        RecommendationWorker::dispatch($tenant);
        BusinessSuccessWorker::dispatch($tenant);
    }
}
