<?php

namespace App\AI\Orchestrator;

use App\AI\Contracts\OrchestratorInterface;
use App\AI\Contracts\WorkerInterface;
use App\AI\Events\DomainEvent;
use App\AI\Events\DailySchedule;
use App\AI\Events\MonthlySchedule;
use App\AI\Events\WeeklySchedule;
use App\AI\Events\EventDTO;
use App\AI\Workers\StoreWorker;
use App\AI\Workers\ProductWorker;
use App\AI\Workers\CustomerWorker;
use App\AI\Workers\OrderWorker;
use App\AI\Workers\NotificationWorker;
use App\AI\Workers\BusinessIntelligenceWorker;
use App\AI\Workers\SocialOptimizationWorker;
use App\AI\Workers\ContentOptimizationWorker;
use App\Jobs\StoreWorker as StoreWorkerJob;
use App\Jobs\ProductWorker as ProductWorkerJob;
use App\Jobs\CustomerWorker as CustomerWorkerJob;
use App\Jobs\OrderWorker as OrderWorkerJob;
use App\Jobs\NotificationWorker as NotificationWorkerJob;
use App\Jobs\BusinessIntelligenceWorker as BusinessIntelligenceWorkerJob;
use App\Jobs\SocialOptimizationWorker as SocialOptimizationJob;
use App\Jobs\ContentOptimizationWorker as ContentOptimizationJob;

class AIOrchestrator implements OrchestratorInterface
{
    private array $workers = [];
    private array $eventToWorkerMap = [];
    private array $executionHistory = [];

    public function __construct()
    {
        $this->registerDefaultWorkers();
    }

    public function registerWorker(WorkerInterface $worker): void
    {
        $this->workers[get_class($worker)] = $worker;

        foreach ($worker->getSupportedEvents() as $event) {
            $this->eventToWorkerMap[$event][] = get_class($worker);
        }
    }

    private function registerDefaultWorkers(): void
    {
        $this->registerWorker(new StoreWorker());
        $this->registerWorker(new ProductWorker());
        $this->registerWorker(new CustomerWorker());
        $this->registerWorker(new OrderWorker());
        $this->registerWorker(new NotificationWorker());
        $this->registerWorker(new BusinessIntelligenceWorker());
        $this->registerWorker(new SocialOptimizationWorker());
        $this->registerWorker(new ContentOptimizationWorker());
    }

    public function dispatch(DomainEvent $event): void
    {
        $eventType = $event->getEventType();
        $workers = $this->getWorkersForEvent($eventType);

        foreach ($workers as $workerClass) {
            $this->dispatchToWorker($workerClass, $event);
        }
    }

    public function handleEvent(DomainEvent $event): void
    {
        $this->dispatch($event);
        $this->notifyDashboard($event);
    }

    public function getWorkersForEvent(string $eventType): array
    {
        return $this->eventToWorkerMap[$eventType] ?? [];
    }

    private function dispatchToWorker(string $workerClass, DomainEvent $event): void
    {
        $payload = array_merge($event->toDTO()->toArray(), [
            'worker' => $workerClass,
            'scheduled_at' => now()->toIso8601String(),
        ]);

        $jobClass = $this->mapWorkerToJob($workerClass);

        $this->trackExecution($event->getEventId(), $workerClass, 'queued');

        $jobClass::dispatch($payload)
            ->onQueue((new $workerClass)->getQueue())
            ->delay(now()->addSeconds(5));

        Log::channel('ai')->info('Event dispatched to worker', [
            'event_id' => $event->getEventId(),
            'event_type' => $event->getEventType(),
            'worker' => $workerClass,
            'tenant_id' => $event->getTenantId(),
        ]);
    }

    private function mapWorkerToJob(string $workerClass): string
    {
        return match ($workerClass) {
            StoreWorker::class => StoreWorkerJob::class,
            ProductWorker::class => ProductWorkerJob::class,
            CustomerWorker::class => CustomerWorkerJob::class,
            OrderWorker::class => OrderWorkerJob::class,
            NotificationWorker::class => NotificationWorkerJob::class,
            BusinessIntelligenceWorker::class => BusinessIntelligenceWorkerJob::class,
            SocialOptimizationWorker::class => SocialOptimizationJob::class,
            ContentOptimizationWorker::class => ContentOptimizationJob::class,
            default => $workerClass,
        };
    }

    public function trackExecution(string $eventId, string $worker, string $status): void
    {
        $this->executionHistory[] = [
            'event_id' => $eventId,
            'worker' => $worker,
            'status' => $status,
            'timestamp' => now()->toIso8601String(),
        ];
    }

    public function getExecutionHistory(string $eventId): array
    {
        return collect($this->executionHistory)
            ->where('event_id', $eventId)
            ->values()
            ->all();
    }

    private function notifyDashboard(DomainEvent $event): void
    {
        Log::channel('ai')->info('Event processed', [
            'event_id' => $event->getEventId(),
            'event_type' => $event->getEventType(),
            'tenant_id' => $event->getTenantId(),
            'workers_dispatched' => count($this->getWorkersForEvent($event->getEventType())),
        ]);
    }

    public function handleSchedule(string $scheduleType, array $context, int $tenantId): void
    {
        $eventDto = new EventDTO(
            eventId: uniqid('schedule_', true),
            eventType: match ($scheduleType) {
                'daily' => DailySchedule::TYPE,
                'weekly' => WeeklySchedule::TYPE,
                'monthly' => MonthlySchedule::TYPE,
            },
            payload: $context,
            tenantId: $tenantId,
            metadata: ['schedule_type' => $scheduleType]
        );

        event(new DailySchedule($eventDto));
        event(new WeeklySchedule($eventDto));
        event(new MonthlySchedule($eventDto));
    }

    public function getWorkers(): array
    {
        return array_keys($this->workers);
    }

    public function clearExecutionHistory(): void
    {
        $this->executionHistory = [];
    }
}