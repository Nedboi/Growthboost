<?php

namespace App\Events\Growth;

use App\Models\Growth\GrowthExchangeRequest;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ExchangeRequestSent
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly GrowthExchangeRequest $request,
        public readonly User $sender,
        public readonly ?User $recipient
    ) {}
}
