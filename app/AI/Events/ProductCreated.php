<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class ProductCreated extends DomainEvent
{
    public const TYPE = 'product.created';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}