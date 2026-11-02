<?php

namespace App\Listeners\AI;

use App\Events\AI\ContentGenerated;
use App\Jobs\AI\ScheduleContentJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class ScheduleContent implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 2;
    public int $timeout = 30;

    public function handle(ContentGenerated $event): void
    {
        $contentData = $event->content;

        if (!isset($contentData['auto_schedule']) || !$contentData['auto_schedule']) {
            return;
        }

        $scheduledAt = $contentData['scheduled_at'] ?? now()->addHour();

        dispatch(new ScheduleContentJob(
            tenant: $event->tenant,
            contentId: $contentData['content_id'],
            scheduledAt: is_string($scheduledAt) ? \DateTime::createFromFormat('Y-m-d H:i:s', $scheduledAt) : $scheduledAt
        ))->delay(now()->addSeconds(5));
    }
}