<?php

namespace App\Events\Growth;

use App\Models\Growth\JointCampaign;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CampaignCreated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly JointCampaign $campaign,
        public readonly User $creator
    ) {}
}
