<?php

namespace App\Events;

use App\Models\BusinessProfile;
use App\Models\Tenant;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BusinessProfileGenerated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly BusinessProfile $businessProfile,
        public readonly ?Tenant $tenant = null
    ) {
        $this->tenant = $tenant ?? $businessProfile->tenant;
    }

    public function broadcastOn(): array
    {
        return [];
    }
}