<?php

namespace App\AI\Contracts;

interface EventInterface
{
    public function getEventId(): string;

    public function getEventType(): string;

    public function getPayload(): array;

    public function getTenantId(): int;

    public function getCreatedAt(): \DateTimeInterface;

    public function getMetadata(): array;
}