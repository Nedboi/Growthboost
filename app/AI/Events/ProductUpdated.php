<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class ProductUpdated extends DomainEvent
{
    public const TYPE = 'product.updated';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}