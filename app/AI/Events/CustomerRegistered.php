<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class CustomerRegistered extends DomainEvent
{
    public const TYPE = 'customer.registered';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}