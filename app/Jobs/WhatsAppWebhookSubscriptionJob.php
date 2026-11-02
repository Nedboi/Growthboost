<?php

namespace App\Jobs;

use App\Models\TenantWhatsappSettings;
use App\Services\WhatsApp\WhatsAppCloudApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Subscribes a tenant's WhatsApp Business Account to the app's webhook endpoint.
 *
 * Dispatched after Embedded Signup v4 onboarding completes so Meta delivers
 * message webhooks to GrowthBoost's webhook endpoint.
 *
 * @see https://developers.facebook.com/docs/whatsapp/business-management-api/webhooks
 */
class WhatsAppWebhookSubscriptionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected string $jobQueue = 'whatsapp';
    protected int $jobTimeout = 120;
    public int $jobTries = 3;
    public int $jobBackoff = 60;

    public function __construct(
        public readonly TenantWhatsappSettings $whatsappConnection,
    ) {}

    public function handle(WhatsAppCloudApiService $service): void
    {
        $connection = $this->whatsappConnection;
        $wabaId = $connection->waba_id;

        if (! $wabaId) {
            Log::channel('ai')->warning('WhatsAppWebhookSubscriptionJob: no WABA ID', [
                'tenant_id' => $connection->tenant_id,
                'phone_id' => $connection->phone_id,
            ]);
            $connection->setOnboardingState('action_required');
            $connection->recordError('no_waba_id', 'WABA ID not found for webhook subscription');
            return;
        }

        try {
            $service = WhatsAppCloudApiService::forConnection($connection);
            $result = $service->subscribeWebhook($connection->phone_id);

            if ($result['success'] ?? false) {
                $connection->update([
                    'webhook_subscription_state' => 'subscribed',
                    'webhook_subscribed_at' => now(),
                    'webhook_status' => 'subscribed',
                ]);

                Log::channel('ai')->info('WhatsApp webhook subscribed', [
                    'tenant_id' => $connection->tenant_id,
                    'phone_id' => $connection->phone_id,
                    'waba_id' => $wabaId,
                ]);
            } else {
                Log::channel('ai')->warning('WhatsApp webhook subscription returned non-success', [
                    'tenant_id' => $connection->tenant_id,
                    'result' => $result,
                ]);
            }
        } catch (\Throwable $e) {
            Log::channel('ai')->error('WhatsAppWebhookSubscriptionJob failed', [
                'tenant_id' => $connection->tenant_id,
                'phone_id' => $connection->phone_id,
                'error' => $e->getMessage(),
            ]);

            $connection->recordError('webhook_subscription_failed', $e->getMessage());

            if ($this->attempts() >= $this->jobTries) {
                $connection->setOnboardingState('action_required');
            }

            throw $e;
        }
    }
}
