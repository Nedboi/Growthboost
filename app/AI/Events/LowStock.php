<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class LowStock extends DomainEvent
{
    public const TYPE = 'inventory.low_stock';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}