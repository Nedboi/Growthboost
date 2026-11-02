<?php

namespace App\Services\AI;

use App\Events\AI\AiEvent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

class AiEventBus
{
    protected array $eventHandlers = [];

    public function dispatch(AiEvent $event): bool
    {
        Log::channel('ai')->info('AI Event Dispatched', [
            'event' => get_class($event),
            'tenant_id' => $event->tenant->id,
            'worker_type' => $event->workerType,
            'correlation_id' => $event->correlationId,
            'priority' => $event->priority,
        ]);

        return Event::dispatch($event);
    }

    public function dispatchNow(AiEvent $event): mixed
    {
        Log::channel('ai')->debug('AI Event Dispatched (Sync)', [
            'event' => get_class($event),
            'tenant_id' => $event->tenant->id,
        ]);

        return Event::dispatch($event, true);
    }

    public function dispatchToWorker(AiEvent $event): mixed
    {
        return $this->dispatch($event);
    }

    public function listen(string $eventClass, callable $listener): void
    {
        $this->eventHandlers[$eventClass][] = $listener;
    }

    public function subscribe(string $eventClass, object $listener, string $method): void
    {
        Event::listen($eventClass, [$listener, $method]);
    }

    public function getHandlers(string $eventClass): array
    {
        return $this->eventHandlers[$eventClass] ?? [];
    }

    public function emit(string $eventName, Tenant $tenant, array $payload = []): AiEvent
    {
        $eventClass = "App\\Events\\AI\\{$eventName}";
        
        if (!class_exists($eventClass)) {
            $eventClass = AiEvent::class;
        }

        $event = new $eventClass($tenant, $payload['worker_type'] ?? 'generic', $payload);
        
        return $this->dispatch($event) ? $event : $event;
    }
}