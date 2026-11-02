<?php

namespace App\AI\Contracts;

use App\AI\Events\DomainEvent;

interface OrchestratorInterface
{
    public function registerWorker(WorkerInterface $worker): void;

    public function dispatch(DomainEvent $event): void;

    public function handleEvent(DomainEvent $event): void;

    public function getWorkersForEvent(string $eventType): array;

    public function trackExecution(string $eventId, string $worker, string $status): void;

    public function getExecutionHistory(string $eventId): array;
}