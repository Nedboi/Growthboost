<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class WeeklySchedule extends DomainEvent
{
    public const TYPE = 'schedule.weekly';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}