<?php

namespace App\Listeners\AI;

use App\Events\AI\ContentGenerated;
use App\Models\AiMemory;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class UpdateMemoryBank implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 2;
    public int $timeout = 60;

    public function handle(ContentGenerated $event): void
    {
        $tenant = $event->tenant;
        $contentData = $event->content;

        if (!isset($contentData['content_id'])) {
            return;
        }

        $memory = AiMemory::firstOrCreate(
            ['tenant_id' => $tenant->id],
            ['data' => []]
        );

        $memoryData = $memory->data ?? [];

        $memoryData['last_generated_content'] = [
            'content_id' => $contentData['content_id'],
            'type' => $contentData['type'] ?? 'generic',
            'generated_at' => now()->toIso8601String(),
            'metadata' => $event->metadata ?? [],
        ];

        if (!isset($memoryData['content_history'])) {
            $memoryData['content_history'] = [];
        }

        $memoryData['content_history'][] = [
            'content_id' => $contentData['content_id'],
            'type' => $contentData['type'] ?? 'generic',
            'timestamp' => now()->toIso8601String(),
        ];

        $memory->data = $memoryData;
        $memory->save();
    }
}