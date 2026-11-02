<?php

namespace App\Events\Growth;

use App\Models\Growth\GrowthPod;
use App\Models\Growth\GrowthPost;
use App\Models\Growth\JointCampaign;
use App\Models\Growth\JointCampaignMember;
use App\Models\Growth\GrowthExchangeRequest;
use App\Models\Growth\CampaignPayment;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PodCreated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly GrowthPod $pod,
        public readonly User $creator
    ) {}
}

class PodMemberAdded
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly GrowthPod $pod,
        public readonly User $member
    ) {}
}

class PodMemberRemoved
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly GrowthPod $pod,
        public readonly User $user,
        public readonly string $role
    ) {}
}

class PostCreated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly GrowthPost $post,
        public readonly User $author
    ) {}
}

class PostLiked
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly GrowthPost $post,
        public readonly User $user
    ) {}
}

class PostCommented
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly GrowthPost $post,
        public readonly User $commenter,
        public readonly string $content
    ) {}
}

class PostShared
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly GrowthPost $post,
        public readonly User $sharer,
        public readonly string $platform = 'cross_post'
    ) {}
}

class PostReported
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly GrowthPost $post,
        public readonly User $reporter,
        public readonly array $report
    ) {}
}

class CampaignCreated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly JointCampaign $campaign,
        public readonly User $creator
    ) {}
}

class CampaignMemberAdded
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly JointCampaign $campaign,
        public readonly JointCampaignMember $member
    ) {}
}

class CampaignStarted
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly JointCampaign $campaign
    ) {}
}

class CampaignCompleted
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly JointCampaign $campaign
    ) {}
}

class PaymentInitiated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly JointCampaign $campaign,
        public readonly User $tenant,
        public readonly CampaignPayment $payment
    ) {}
}

class PaymentCompleted
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly JointCampaign $campaign,
        public readonly User $tenant,
        public readonly CampaignPayment $payment
    ) {}
}

class PaymentFailed
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly JointCampaign $campaign,
        public readonly User $tenant,
        public readonly CampaignPayment $payment
    ) {}
}

class PartnershipEstablished
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly JointCampaign $campaign,
        public readonly User $initiator,
        public readonly User $partner
    ) {}
}

class ExchangeRequestSent
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly GrowthExchangeRequest $request,
        public readonly User $sender,
        public readonly User $recipient
    ) {}
}

class ExchangeRequestAccepted
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly GrowthExchangeRequest $request,
        public readonly User $acceptor
    ) {}
}

class ExchangeCompleted
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly GrowthExchangeRequest $request,
        public readonly User $tenantOne,
        public readonly User $tenantTwo
    ) {}
}