<?php

namespace App\Events\AI;

use App\Models\Tenant;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

abstract class AiEvent
{
    use Dispatchable, SerializesModels;

    public Tenant $tenant;
    public string $workerType;
    public array $payload;
    public ?string $correlationId;
    public int $priority;
    public int $attempt;

    public function __construct(
        Tenant $tenant,
        string $workerType,
        array $payload = [],
        ?string $correlationId = null,
        int $priority = 5,
        int $attempt = 1
    ) {
        $this->tenant = $tenant;
        $this->workerType = $workerType;
        $this->payload = $payload;
        $this->correlationId = $correlationId ?? uniqid('event_', true);
        $this->priority = $priority;
        $this->attempt = $attempt;
    }

    public function broadcastOn(): array
    {
        return [];
    }
}