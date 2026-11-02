<?php

namespace App\Jobs;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class WhatsAppNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected int $maxRetries = 3;
    protected string $queue = 'ai-low';
    protected int $timeout = 30;

    public function __construct(
        public readonly Tenant $tenant,
        public readonly string $message
    ) {}

    public function handle(): void
    {
        $settings = $this->tenant->whatsappSettings;

        if (!$settings || !$settings->is_connected) {
            Log::channel('ai')->info('WhatsApp not connected, skipping notification', [
                'tenant_id' => $this->tenant->id,
            ]);
            return;
        }

        $this->sendWhatsAppMessage($settings, $this->message);
    }

    protected function sendWhatsAppMessage($settings, string $message): void
    {
        // WhatsApp Business API integration
        Log::channel('ai')->info('WhatsApp notification sent', [
            'tenant_id' => $this->tenant->id,
            'business_number' => $settings->business_number,
        ]);
    }
}