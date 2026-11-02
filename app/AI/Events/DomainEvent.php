<?php

namespace App\AI\Events;

use App\AI\Contracts\EventInterface;
use App\AI\DTO\EventDTO;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

abstract class DomainEvent implements EventInterface
{
    use Dispatchable, SerializesModels;

    protected EventDTO $dto;

    public function __construct(EventDTO $dto)
    {
        $this->dto = $dto;
    }

    public function getEventId(): string
    {
        return $this->dto->eventId;
    }

    public function getEventType(): string
    {
        return $this->dto->eventType;
    }

    public function getPayload(): array
    {
        return $this->dto->payload;
    }

    public function getTenantId(): int
    {
        return $this->dto->tenantId;
    }

    public function getCreatedAt(): \DateTimeInterface
    {
        return $this->dto->createdAt;
    }

    public function getMetadata(): array
    {
        return $this->dto->metadata;
    }

    public function toDTO(): EventDTO
    {
        return $this->dto;
    }
}