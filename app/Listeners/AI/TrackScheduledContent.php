<?php

namespace App\Listeners\AI;

use App\Events\AI\ContentScheduled;
use App\Models\ScheduledContent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class TrackScheduledContent implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 2;
    public int $timeout = 30;

    public function handle(ContentScheduled $event): void
    {
        ScheduledContent::create([
            'tenant_id' => $event->tenant->id,
            'content_id' => $event->contentId,
            'platform' => $event->platform,
            'scheduled_at' => $event->scheduledAt,
            'status' => 'scheduled',
        ]);
    }
}