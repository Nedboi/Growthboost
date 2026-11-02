<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;

class CouponCreated extends DomainEvent
{
    public const TYPE = 'coupon.created';

    public function __construct(EventDTO $dto)
    {
        parent::__construct($dto);
    }
}