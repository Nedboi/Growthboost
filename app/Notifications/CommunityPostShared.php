<?php

namespace App\Notifications;

use App\Models\Community;
use App\Models\SocialPost;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CommunityPostShared extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Community $community,
        public $sharer,
        public SocialPost $socialPost,
        public string $originalUrl = ''
    ) {}

    public function via($notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New post shared in '.$this->community->name)
            ->line("{$this->sharer->name} shared a new post to {$this->socialPost->platform}")
            ->line('Check out the community to see the post!')
            ->action('View Community', url('/communities/'.$this->community->slug));
    }

    public function toArray($notifiable): array
    {
        return [
            'community_id' => $this->community->id,
            'community_name' => $this->community->name,
            'sharer_id' => $this->sharer->id,
            'sharer_name' => $this->sharer->name,
            'platform' => $this->socialPost->platform,
            'original_url' => $this->originalUrl,
        ];
    }
}
