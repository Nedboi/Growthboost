<?php

namespace App\Jobs\AI;

use App\Models\AI\ScheduledContent;
use App\Services\AI\AiOrchestrator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ScheduleContentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public $backoff = [5, 10, 30];

    public function __construct(
        public readonly \DateTime $scheduledAt,
        public readonly string $contentId,
        public readonly string $tenantId,
        protected ?AiOrchestrator $orchestrator = null
    ) {
        $this->orchestrator = $this->orchestrator ?? new AiOrchestrator;
        $this->onQueue = 'ai-scheduled';
    }

    public function handle(): void
    {
        $scheduledContent = ScheduledContent::where('uid', $this->contentId)
            ->where('tenant_id', $this->tenantId)
            ->first();

        if (! $scheduledContent) {
            return;
        }

        if ($scheduledContent->status !== 'scheduled') {
            return;
        }

        $scheduledContent->status = 'publishing';
        $scheduledContent->save();

        $event = new \App\Events\AI\ContentScheduled(
            \App\Models\Tenant::find($this->tenantId),
            $scheduledContent->content_id,
            $scheduledContent->platform,
            $scheduledContent->scheduled_at,
            []
        );

        $this->orchestrator->route($event);

        $scheduledContent->status = 'published';
        $scheduledContent->published_at = now();
        $scheduledContent->save();
    }

    public function failed(\Throwable $exception): void
    {
        if ($this->attempts() >= $this->tries) {
            $scheduledContent = ScheduledContent::where('uid', $this->contentId)
                ->where('tenant_id', $this->tenantId)
                ->first();

            if ($scheduledContent) {
                $scheduledContent->status = 'failed';
                $scheduledContent->save();
            }
        }
    }
}
