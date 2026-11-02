<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class OrderCompleted extends DomainEvent
{
    public const TYPE = 'order.completed';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}