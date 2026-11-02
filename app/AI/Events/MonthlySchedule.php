<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class MonthlySchedule extends DomainEvent
{
    public const TYPE = 'schedule.monthly';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}