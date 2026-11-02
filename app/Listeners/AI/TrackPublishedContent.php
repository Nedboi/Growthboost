<?php

namespace App\Listeners\AI;

use App\Events\AI\ContentPublished;
use App\Models\Content;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class TrackPublishedContent implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 2;
    public int $timeout = 30;

    public function handle(ContentPublished $event): void
    {
        $content = Content::find($event->contentId);
        
        if ($content) {
            $content->update([
                'status' => 'published',
                'published_at' => now(),
            ]);
        }
    }
}