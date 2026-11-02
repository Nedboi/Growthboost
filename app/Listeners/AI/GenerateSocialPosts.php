<?php

namespace App\Listeners\AI;

use App\Events\AI\ContentGenerated;
use App\Models\Content;
use App\Models\SocialPost;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class GenerateSocialPosts implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;
    public int $timeout = 120;

    public function handle(ContentGenerated $event): void
    {
        $tenant = $event->tenant;
        $contentData = $event->content;

        $content = Content::create([
            'tenant_id' => $tenant->id,
            'type' => $contentData['type'] ?? 'blog',
            'title' => $contentData['title'] ?? 'AI Generated Content',
            'content' => $contentData['body'] ?? '',
            'excerpt' => $contentData['excerpt'] ?? '',
            'status' => 'draft',
        ]);

        $event->content['content_id'] = $content->id;
    }
}