<?php

namespace App\Events\AI;

use App\Models\Tenant;

/**
 * Concrete, instantiable AI event used by the orchestrator for generic
 * SLE/business events that do not have a dedicated event class.
 */
class GenericAiEvent extends AiEvent
{
    public function __construct(
        Tenant $tenant,
        string $workerType,
        array $payload = [],
        ?string $correlationId = null,
        int $priority = 5,
        int $attempt = 1
    ) {
        parent::__construct($tenant, $workerType, $payload, $correlationId, $priority, $attempt);
    }
}