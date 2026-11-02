<?php

namespace App\Notifications\AI;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RecommendationNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 30;

    public function __construct(
        public readonly \App\Models\Tenant $tenant,
        public readonly string $recommendationId,
        public readonly string $title,
        public readonly string $description,
        public readonly int $priority = 3
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $priorityLabel = match ($this->priority) {
            1 => 'Critical',
            2 => 'High',
            3 => 'Medium',
            default => 'Low',
        };

        return (new MailMessage())
            ->subject("AI Recommendation: {$this->title}")
            ->greeting('AI Recommendation for Your Business')
            ->line("Priority: {$priorityLabel}")
            ->line($this->description)
            ->action('View Recommendation', url("/tenant/{$this->tenant->id}/recommendations"))
            ->line('Act quickly to maximize your growth potential!');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'recommendation_id' => $this->recommendationId,
            'title' => $this->title,
            'description' => $this->description,
            'priority' => $this->priority,
            'tenant_id' => $this->tenant->id,
        ];
    }
}