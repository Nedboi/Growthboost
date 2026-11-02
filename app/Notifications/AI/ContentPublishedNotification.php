<?php

namespace App\Notifications\AI;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Messages\SlackMessage;
use Illuminate\Notifications\Notification;

class ContentPublishedNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 30;

    public function __construct(
        public readonly \App\Models\Tenant $tenant,
        public readonly string $contentId,
        public readonly string $platform,
        public readonly string $postId
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'slack'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject('Content Published Successfully')
            ->greeting('Content Published!')
            ->line("Your content has been successfully published on {$this->platform}.")
            ->line("Platform: {$this->platform}")
            ->action('View Content', url("/tenant/{$this->tenant->id}/content/{$this->contentId}"))
            ->line('Thank you for using GrowthBoost AI!');
    }

    public function toSlack(object $notifiable): SlackMessage
    {
        return (new SlackMessage())
            ->content('Content Published')
            ->attachment(function ($attachment) {
                $attachment->title('Content ID: ' . $this->contentId)
                    ->fields([
                        'Platform' => $this->platform,
                        'Post ID' => $this->postId,
                        'Tenant' => $this->tenant->company_name,
                    ])
                    ->color('good');
            });
    }

    public function toArray(object $notifiable): array
    {
        return [
            'content_id' => $this->contentId,
            'platform' => $this->platform,
            'post_id' => $this->postId,
            'tenant_id' => $this->tenant->id,
        ];
    }
}