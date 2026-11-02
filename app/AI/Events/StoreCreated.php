<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class StoreCreated extends DomainEvent
{
    public const TYPE = 'store.created';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}