<?php

namespace App\AI;

use App\AI\Orchestrator\AIOrchestrator;
use App\AI\Contracts\WorkerInterface;
use Illuminate\Support\Facades\Facade;

/**
 * @method static void dispatch(\App\AI\Events\DomainEvent $event)
 * @method static void handleEvent(\App\AI\Events\DomainEvent $event)
 * @method static array getWorkersForEvent(string $eventType)
 * @method static void trackExecution(string $eventId, string $worker, string $status)
 * @method static array getExecutionHistory(string $eventId)
 * @method static void handleSchedule(string $scheduleType, array $context, int $tenantId)
 * @method static array getWorkers()
 * @method static void clearExecutionHistory()
 * @method static void registerWorker(WorkerInterface $worker)
 *
 * @see \App\AI\Orchestrator\AIOrchestrator
 */
class AI extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return AIOrchestrator::class;
    }
}