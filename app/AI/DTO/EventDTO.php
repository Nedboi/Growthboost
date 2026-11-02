<?php

namespace App\AI\DTO;

use DateTimeImmutable;

readonly class EventDTO
{
    public function __construct(
        public string $eventId,
        public string $eventType,
        public array $payload,
        public int $tenantId,
        public DateTimeImmutable $createdAt = new DateTimeImmutable(),
        public array $metadata = []
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            eventId: $data['event_id'] ?? uniqid('evt_', true),
            eventType: $data['event_type'],
            payload: $data['payload'] ?? [],
            tenantId: $data['tenant_id'],
            createdAt: new DateTimeImmutable($data['created_at'] ?? now()->toIso8601String()),
            metadata: $data['metadata'] ?? []
        );
    }

    public function toArray(): array
    {
        return [
            'event_id' => $this->eventId,
            'event_type' => $this->eventType,
            'payload' => $this->payload,
            'tenant_id' => $this->tenantId,
            'created_at' => $this->createdAt->format('c'),
            'metadata' => $this->metadata,
        ];
    }

    public function withMetadata(array $additional): self
    {
        return new self(
            eventId: $this->eventId,
            eventType: $this->eventType,
            payload: $this->payload,
            tenantId: $this->tenantId,
            createdAt: $this->createdAt,
            metadata: array_merge($this->metadata, $additional)
        );
    }
}