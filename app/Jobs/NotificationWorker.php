<?php

namespace App\Jobs;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class NotificationWorker implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public function __construct(
        public readonly Tenant $tenant,
        public readonly string $message,
        public readonly array $data = []
    ) {}

    public function handle(): void
    {
        $notifications = [
            'success_message' => 'Welcome to GrowthBoost! Your AI team is ready to help grow your business.',
            'completion_message' => "Your onboarding is complete. Let's start growing!",
        ];

        $message = $this->message ?: $notifications['completion_message'] ?? $this->message;

        $this->sendNotification($message);
    }

    protected function sendNotification(string $message): void
    {
        $notification = [
            'tenant_id' => $this->tenant->id,
            'channel' => \App\Models\BusinessNotification::CHANNEL_DASHBOARD,
            'title' => 'Onboarding Notification',
            'message' => $message,
            'type' => 'onboarding',
            'status' => 'pending',
            'created_at' => now(),
        ];

        // Store notification or send via WhatsApp if connected
        if ($this->tenant->whatsappSettings?->allow_ai_notifications) {
            $this->sendWhatsAppNotification($message);
        }

        // Store in database for in-app notifications
        \App\Models\BusinessNotification::create($notification);
    }

    protected function sendWhatsAppNotification(string $message): void
    {
        if (! $this->tenant->whatsappSettings?->is_connected) {
            return;
        }

        // WhatsApp API integration would go here
        // This is a placeholder for the actual WhatsApp Business API integration
    }
}
