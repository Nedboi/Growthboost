<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class DailySchedule extends DomainEvent
{
    public const TYPE = 'schedule.daily';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}