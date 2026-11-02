<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class PriceChanged extends DomainEvent
{
    public const TYPE = 'product.price_changed';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}