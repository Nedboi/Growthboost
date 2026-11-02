<?php

namespace App\Jobs;

use App\AI\Events\DailySchedule;
use App\AI\Events\WeeklySchedule;
use App\AI\Events\MonthlySchedule;
use App\AI\Events\EventDTO;
use App\AI\Orchestrator\AIOrchestrator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessAiEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    protected string $queue = 'ai-medium';

    public function __construct(
        public readonly array $payload
    ) {}

    public function handle(): void
    {
        $eventType = $this->payload['event_type'] ?? null;
        $tenantId = $this->payload['tenant_id'] ?? null;

        if (!$eventType) {
            return;
        }

        $orchestrator = app(AIOrchestrator::class);

        $eventClass = match ($eventType) {
            'schedule.daily' => DailySchedule::class,
            'schedule.weekly' => WeeklySchedule::class,
            'schedule.monthly' => MonthlySchedule::class,
            default => null,
        };

        if (!$eventClass) {
            return;
        }

        $dto = new EventDTO(
            eventId: uniqid('schedule_', true),
            eventType: $eventType,
            payload: $this->payload,
            tenantId: $tenantId ?? 1,
            createdAt: new \DateTimeImmutable(),
            metadata: ['is_schedule' => true]
        );

        $event = new $eventClass($dto);
        $orchestrator->handleEvent($event);
    }
}