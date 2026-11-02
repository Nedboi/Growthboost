<?php

namespace App\AI\DTO;

use DateTimeImmutable;

readonly class ExecutionHistoryDTO
{
    public function __construct(
        public string $eventId,
        public string $workerClass,
        public string $status,
        public int $attempt = 1,
        public ?string $errorMessage = null,
        public ?DateTimeImmutable $startedAt = null,
        public ?DateTimeImmutable $completedAt = null,
        public array $context = []
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            eventId: $data['event_id'],
            workerClass: $data['worker_class'],
            status: $data['status'],
            attempt: $data['attempt'] ?? 1,
            errorMessage: $data['error_message'] ?? null,
            startedAt: isset($data['started_at']) ? new DateTimeImmutable($data['started_at']) : null,
            completedAt: isset($data['completed_at']) ? new DateTimeImmutable($data['completed_at']) : null,
            context: $data['context'] ?? []
        );
    }

    public function toArray(): array
    {
        return [
            'event_id' => $this->eventId,
            'worker_class' => $this->workerClass,
            'status' => $this->status,
            'attempt' => $this->attempt,
            'error_message' => $this->errorMessage,
            'started_at' => $this->startedAt?->format('c'),
            'completed_at' => $this->completedAt?->format('c'),
            'context' => $this->context,
        ];
    }

    public static function success(string $eventId, string $workerClass, array $context = []): self
    {
        return new self(
            eventId: $eventId,
            workerClass: $workerClass,
            status: 'success',
            context: $context
        );
    }

    public static function failure(string $eventId, string $workerClass, string $error, array $context = []): self
    {
        return new self(
            eventId: $eventId,
            workerClass: $workerClass,
            status: 'failed',
            errorMessage: $error,
            context: $context
        );
    }

    public static function queued(string $eventId, string $workerClass, array $context = []): self
    {
        return new self(
            eventId: $eventId,
            workerClass: $workerClass,
            status: 'queued',
            startedAt: new DateTimeImmutable(),
            context: $context
        );
    }
}