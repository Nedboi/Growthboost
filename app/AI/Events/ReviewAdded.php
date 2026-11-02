<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class ReviewAdded extends DomainEvent
{
    public const TYPE = 'review.added';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}