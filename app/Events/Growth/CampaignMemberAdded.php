<?php

namespace App\Events\Growth;

use App\Models\Growth\JointCampaign;
use App\Models\Growth\JointCampaignMember;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CampaignMemberAdded
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly JointCampaign $campaign,
        public readonly JointCampaignMember $member
    ) {}
}
