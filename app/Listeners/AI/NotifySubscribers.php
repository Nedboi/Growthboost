<?php

namespace App\Listeners\AI;

use App\Events\AI\ContentPublished;
use App\Notifications\ContentPublishedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class NotifySubscribers implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 2;
    public int $timeout = 30;

    public function handle(ContentPublished $event): void
    {
        $tenant = $event->tenant;

        $subscribers = $tenant->subscribers()->where('active', true)->get();

        foreach ($subscribers as $subscriber) {
            $subscriber->notify(new ContentPublishedNotification(
                tenant: $tenant,
                contentId: $event->contentId,
                platform: $event->platform,
                postId: $event->postId
            ));
        }
    }
}