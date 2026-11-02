<?php

namespace App\Notifications\Growth;

use App\Models\Growth\GrowthPod;
use App\Models\Growth\GrowthPost;
use App\Models\Growth\JointCampaign;
use App\Models\Growth\JointCampaignMember;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewPodInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly GrowthPod $pod
    ) {}

    public function via($notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New Pod Invitation: ' . $this->pod->name)
            ->line('You have been invited to join the "' . $this->pod->name . '" community.')
            ->line('Industry: ' . $this->pod->industry)
            ->action('View Pod', url('/growth/pods/' . $this->pod->slug))
            ->line('Click to accept the invitation.');
    }

    public function toArray($notifiable): array
    {
        return [
            'pod_id' => $this->pod->id,
            'pod_name' => $this->pod->name,
            'pod_slug' => $this->pod->slug,
            'industry' => $this->pod->industry,
            'type' => 'new_pod_invitation',
        ];
    }
}

class PodMemberAdded extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly GrowthPod $pod,
        public readonly string $role = 'member'
    ) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Member Added to ' . $this->pod->name)
            ->line('You have been added as a ' . $role . ' to the "' . $this->pod->name . '" pod.');
    }

    public function toArray($notifiable): array
    {
        return [
            'pod_id' => $this->pod->id,
            'pod_name' => $this->pod->name,
            'role' => $this->role,
            'type' => 'pod_member_added',
        ];
    }
}

class NewPostNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly GrowthPost $post
    ) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New Post: ' . $this->post->title)
            ->line($this->post->caption ?? '')
            ->action('View Post', url('/growth/posts/' . $this->post->id));
    }

    public function toArray($notifiable): array
    {
        return [
            'post_id' => $this->post->id,
            'post_title' => $this->post->title,
            'pod_id' => $this->post->pod_id,
            'type' => 'new_post',
        ];
    }
}

class CampaignInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly JointCampaign $campaign
    ) {}

    public function via($notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Campaign Invitation: ' . $this->campaign->title)
            ->line('You are invited to join the "' . $this->campaign->title . '" campaign.')
            ->line('Industry: ' . $this->campaign->industry)
            ->line('Budget per business: ' . $this->campaign->currency . ' ' . number_format($this->campaign->budget_per_business))
            ->action('View Campaign', url('/growth/campaigns/' . $this->campaign->id))
            ->line('Click to learn more and join.');
    }

    public function toArray($notifiable): array
    {
        return [
            'campaign_id' => $this->campaign->id,
            'campaign_title' => $this->campaign->title,
            'industry' => $this->campaign->industry,
            'budget_per_business' => $this->campaign->budget_per_business,
            'currency' => $this->campaign->currency,
            'type' => 'campaign_invitation',
        ];
    }
}

class PaymentReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly JointCampaign $campaign,
        public readonly float $amount,
        public readonly string $currency = 'USD'
    ) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Payment Received')
            ->line('Your payment of ' . $this->currency . ' ' . number_format($this->amount) . 
                   ' for "' . $this->campaign->title . '" has been received.');
    }

    public function toArray($notifiable): array
    {
        return [
            'campaign_id' => $this->campaign->id,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'type' => 'payment_received',
        ];
    }
}

class CampaignStarted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly JointCampaign $campaign
    ) {}

    public function via($notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Campaign Started!')
            ->line('Your campaign "' . $this->campaign->title . '" has started!')
            ->line('Get ready for collaborative success.')
            ->action('View Campaign', url('/growth/campaigns/' . $this->campaign->id));
    }

    public function toArray($notifiable): array
    {
        return [
            'campaign_id' => $this->campaign->id,
            'campaign_title' => $this->campaign->title,
            'type' => 'campaign_started',
        ];
    }
}

class CampaignCompleted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly JointCampaign $campaign,
        public readonly array $results = []
    ) {}

    public function via($notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $summary = $this->results['summary'] ?? '';
        return (new MailMessage)
            ->subject('Campaign Completed!')
            ->line('Your campaign "' . $this->campaign->title . '" has completed.')
            ->line($summary)
            ->action('View Results', url('/growth/campaigns/' . $this->campaign->id));
    }

    public function toArray($notifiable): array
    {
        return [
            'campaign_id' => $this->campaign->id,
            'campaign_title' => $this->campaign->title,
            'results' => $this->results,
            'type' => 'campaign_completed',
        ];
    }
}

class SuggestedPartner extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $partnerId,
        public readonly string $partnerName,
        public readonly float $matchScore,
        public readonly string $reason
    ) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Suggested Partnership')
            ->line('We suggest partnering with ' . $this->partnerName . '.')
            ->line('Match score: ' . $this->matchScore . '%')
            ->line('Why: ' . $this->reason)
            ->action('View Profile', url('/growth/discovery/' . $this->partnerId));
    }

    public function toArray($notifiable): array
    {
        return [
            'partner_id' => $this->partnerId,
            'partner_name' => $this->partnerName,
            'match_score' => $this->matchScore,
            'reason' => $this->reason,
            'type' => 'suggested_partner',
        ];
    }
}