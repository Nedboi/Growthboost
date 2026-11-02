<?php

namespace App\Notifications\AI;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AiReportNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 30;

    public function __construct(
        public readonly \App\Models\Tenant $tenant,
        public readonly string $reportType,
        public readonly string $reportUrl,
        public readonly int $healthScore = 0
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject("GrowthBoost Report: {$this->reportType}")
            ->greeting("Your {$this->reportType} Report is Ready")
            ->line("Your automated {$this->reportType} report has been generated.")
            ->line("Current Health Score: {$this->healthScore}%")
            ->action('View Report', $this->reportUrl)
            ->line('Review your report to discover growth opportunities.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'report_type' => $this->reportType,
            'report_url' => $this->reportUrl,
            'health_score' => $this->healthScore,
            'tenant_id' => $this->tenant->id,
        ];
    }
}