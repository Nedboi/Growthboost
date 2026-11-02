<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class CustomerBirthday extends DomainEvent
{
    public const TYPE = 'customer.birthday';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}