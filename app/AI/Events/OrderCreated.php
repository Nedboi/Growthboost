<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class OrderCreated extends DomainEvent
{
    public const TYPE = 'order.created';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}