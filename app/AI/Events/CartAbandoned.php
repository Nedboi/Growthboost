<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class CartAbandoned extends DomainEvent
{
    public const TYPE = 'cart.abandoned';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}