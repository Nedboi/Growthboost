<?php

namespace App\Events\AI;

use App\Models\Tenant;

/**
 * WorkerEvent
 *
 * Concrete, reusable AiEvent for routing ad-hoc work to any registered
 * worker type through the AI Orchestrator (e.g. SEO / SMO / recommendation
 * follow-ups after PRODUCT_CREATED_FROM_SOCIAL).
 */
class WorkerEvent extends AiEvent
{
    public function __construct(Tenant $tenant, string $workerType, array $payload = [])
    {
        parent::__construct($tenant, $workerType, $payload);
    }
}