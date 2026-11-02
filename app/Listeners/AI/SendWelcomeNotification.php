<?php

namespace App\Listeners\AI;

use App\Events\OnboardingCompleted;
use App\Jobs\NotificationWorker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendWelcomeNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 2;
    public int $timeout = 30;

    public function handle(OnboardingCompleted $event): void
    {
        $tenant = $event->tenant;

        NotificationWorker::dispatch($tenant, "Welcome! Your AI team is ready to help grow your business.");
    }
}