<?php

namespace App\Events\Growth;

use App\Models\Growth\GrowthPod;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PodMemberAdded
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly GrowthPod $pod,
        public readonly User $member
    ) {}
}
