<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class AiOpportunityIdentified extends DomainEvent
{
    public const TYPE = 'opportunity.identified';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}