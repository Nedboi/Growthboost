<?php

namespace App\Jobs\AI;

use App\Events\AI\AiEvent;
use App\Models\Tenant;
use App\Workers\AI\WhatsAppCommerceWorker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Queued WhatsApp inbound AI dispatch (WhatsApp SaaS Phase 6/9).
 *
 * The webhook claims + persists the message and returns 200 to Meta
 * immediately; the LLM tool-loop draft + governed delivery run HERE on the
 * queue (queue: ai-events). Tenant context is carried via the serialized
 * Tenant model, so retries can never leak across tenants. With
 * QUEUE_CONNECTION=sync (tests) it executes inline — same observability.
 */
class ProcessWhatsAppInbound implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 180;

    public int $maxExceptions = 5;

    public $backoff = [10, 30, 60];

    public function __construct(
        public Tenant $tenant,
        public array $payload
    ) {
        $this->onQueue = 'ai-events';
    }

    public function handle(): void
    {
        $worker = app(WhatsAppCommerceWorker::class);

        $event = new AiEvent(
            $this->tenant,
            $this->payload['action'] ?? 'auto-respond',
            $this->payload,
            $this->payload['correlation_id'] ?? null,
        );

        $worker->handle($event);
    }

    public function failed(\Throwable $exception): void
    {
        // Failure visibility WITHOUT secrets or message content.
        Log::channel('ai')->error('WhatsApp inbound AI dispatch failed permanently', [
            'tenant_id' => $this->tenant->id,
            'phone' => $this->payload['phone'] ?? null,
            'message_id' => $this->payload['message_id'] ?? null,
            'error' => $exception->getMessage(),
            'attempts' => $this->attempts(),
        ]);
    }
}
