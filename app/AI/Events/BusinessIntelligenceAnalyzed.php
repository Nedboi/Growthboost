<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class BusinessIntelligenceAnalyzed extends DomainEvent
{
    public const TYPE = 'business_intelligence.analyzed';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}