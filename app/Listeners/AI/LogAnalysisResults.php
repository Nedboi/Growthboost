<?php

namespace App\Listeners\AI;

use App\Events\AI\ContentAnalyzed;
use App\Models\AiAnalysisLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class LogAnalysisResults implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 2;
    public int $timeout = 30;

    public function handle(ContentAnalyzed $event): void
    {
        AiAnalysisLog::create([
            'tenant_id' => $event->tenant->id,
            'content_id' => $event->contentId,
            'analysis_type' => $event->analysisType,
            'analysis' => $event->analysis,
            'confidence' => $event->confidence,
            'processed_at' => now(),
        ]);
    }
}