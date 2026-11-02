<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class CustomerViewedProduct extends DomainEvent
{
    public const TYPE = 'customer.viewed_product';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}