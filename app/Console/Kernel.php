<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('seo:audit')->dailyAt('02:00');
        $schedule->command('content:calendar')->weeklyOn('monday', '03:00');
        $schedule->command('growth:report')->monthlyOn('1', '04:00');

        // Social → Product: refresh authorized posts for every connected
        // social account (official APIs only, queued per tenant/platform).
        $schedule->job(new \App\Jobs\SyncAllSocialContentJob())->hourly()->withoutOverlapping();

        // Phase 2: proactively refresh expiring OAuth tokens ahead of the
        // hourly content sync so syncs rarely hit an expired token.
        $schedule->command('social:refresh-tokens')->everyThirtyMinutes()->withoutOverlapping();

        $schedule->call(function () {
            \App\Services\AI\GrowthOpportunityEngine::class;
        })->name('growth-opportunity-engine')->dailyAt('03:00')->withoutOverlapping();

        $schedule->call(function () {
            \App\Services\AI\AIOrchestrationService::class;
        })->name('ai-daily')->dailyAt('03:30')->withoutOverlapping();

        $schedule->call(function () {
            \App\Services\AI\AIOrchestrationService::class;
        })->name('ai-weekly')->weeklyOn('sunday', '04:00')->withoutOverlapping();

        $schedule->call(function () {
            \App\Services\AI\AIOrchestrationService::class;
        })->name('ai-monthly')->monthlyOn('1', '05:00')->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
