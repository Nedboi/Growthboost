<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class InventoryChanged extends DomainEvent
{
    public const TYPE = 'product.inventory_changed';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}