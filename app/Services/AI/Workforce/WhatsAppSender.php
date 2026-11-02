<?php

namespace App\Services\AI\Workforce;

use App\Models\GrowthBoostWhatsappIntegration;
use App\Models\Tenant;
use App\Services\WhatsJet\IntegrationGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * WhatsAppSender
 *
 * Single tenant-scoped WhatsApp egress point for the whole AI workforce.
 * Resolves the tenant's own connected WhatsApp integration (never another
 * tenant's), routes all outbound messages through the WhatsJet Integration
 * Gateway (not direct Meta Graph API), applies retry/backoff and returns
 * a normalized result.
 *
 * WhatsJet becomes the credential owner — GrowthBoost stores only
 * identifiers + metadata in growthboost_whatsapp_integrations.
 *
 * Public interface is unchanged: send(Tenant, phone, message) -> array.
 * All existing AI workers (CartRecovery, Referral, Reengagement,
 * BackInStock, PriceDrop, FeedbackRecovery) continue to call this class
 * without modification.
 */
class WhatsAppSender
{
    public function send(Tenant $tenant, ?string $phone, string $message): array
    {
        if (!$phone) {
            return ['success' => false, 'error' => 'no_phone'];
        }

        $integration = GrowthBoostWhatsappIntegration::where('tenant_id', $tenant->id)
            ->where('phone_number_id', '!=', '')
            ->where('connection_status', 'active')
            ->first();

        if (!$integration) {
            return ['success' => false, 'error' => 'whatsapp_not_connected'];
        }

        $gateway = app(IntegrationGateway::class);

        $result = $gateway->sendMessage($tenant, [
            'phone_number' => $phone,
            'message_body' => $message,
            'message_type' => 'text',
        ]);

        if (! $result['success']) {
            Log::channel('ai')->warning('WhatsApp send failed via WhatsJet', [
                'tenant_id' => $tenant->id,
                'error' => $result['message'],
            ]);

            return ['success' => false, 'error' => 'api_error', 'message' => $result['message']];
        }

        $data = $result['data'] ?? [];
        $messageId = $data['provider_message_id'] ?? null;

        $this->recordOutbound($tenant, $phone, $message, $messageId);

        return [
            'success' => true,
            'response' => $data,
            'message_id' => $messageId,
            'provider' => 'whatjet',
        ];
    }

    /**
     * Persist the outbound message row and touch the conversation thread.
     */
    protected function recordOutbound(Tenant $tenant, string $phone, string $message, ?string $messageId): void
    {
        $normalized = preg_replace('/[^0-9+]/', '', $phone);

        $thread = \App\Models\WhatsappConversation::where('tenant_id', $tenant->id)
            ->where('external_customer_phone', $normalized)
            ->orderByDesc('last_message_at')
            ->first();

        if ($thread) {
            $thread->forceFill([
                'last_message_at' => now(),
                'last_outbound_at' => now(),
            ])->saveQuietly();
        }

        DB::table('sales_conversations')->insert([
            'conversation_id' => 'wa_'.substr($messageId ?? uniqid(), 0, 80),
            'user_id' => null,
            'tenant_id' => $tenant->id,
            'channel' => 'whatsapp',
            'message' => Str::limit($message, 5000),
            'response' => null,
            'metadata' => json_encode([
                'direction' => 'outbound',
                'phone' => $phone,
                'message_id' => $messageId,
                'type' => 'text',
                'thread_id' => $thread?->id,
                'provider' => 'whatjet',
            ]),
            'created_at' => now(),
        ]);
    }
}
