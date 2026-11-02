<?php

namespace App\Jobs\AI;

use App\Events\AI\AiEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Event;

class ProcessAiEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;
    public int $maxExceptions = 5;
    public $backoff = [5, 10, 30];
    // NOTE: do not redeclare $middleware here — the Queueable trait already
    // defines it; redeclaring with a different definition causes a fatal
    // "incompatible composition" error.

    protected AiEvent $event;

    public function __construct(AiEvent $event)
    {
        $this->event = $event;
        $this->onQueue = 'ai-events';
        $this->priority = $this->event->priority;
    }

    public function handle(): void
    {
        Event::dispatch($this->event);
    }

    public function failed(\Throwable $exception): void
    {
        logger('ai')->error('AI Event Processing Failed', [
            'event' => get_class($this->event),
            'tenant_id' => $this->event->tenant->id,
            'error' => $exception->getMessage(),
            'attempt' => $this->attempts(),
        ]);

        if ($this->attempts() >= $this->tries) {
            $this->event->tenant->events()->create([
                'type' => 'ai_event_failed',
                'payload' => [
                    'event' => get_class($this->event),
                    'error' => $exception->getMessage(),
                ],
            ]);
        }
    }
}