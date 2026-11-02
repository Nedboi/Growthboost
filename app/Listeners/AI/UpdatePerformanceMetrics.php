<?php

namespace App\Listeners\AI;

use App\Events\AI\ContentPublished;
use App\Models\ContentPerformance;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class UpdatePerformanceMetrics implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 2;
    public int $timeout = 30;

    public function handle(ContentPublished $event): void
    {
        ContentPerformance::create([
            'tenant_id' => $event->tenant->id,
            'content_id' => $event->contentId,
            'platform' => $event->platform,
            'post_id' => $event->postId,
            'status' => 'published',
            'published_at' => now(),
            'platform_response' => $event->response,
        ]);
    }
}