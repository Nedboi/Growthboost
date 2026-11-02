<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class BackInStock extends DomainEvent
{
    public const TYPE = 'inventory.back_in_stock';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}