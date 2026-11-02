<?php

namespace App\Services\AI\Workforce;

use App\Models\Tenant;
use App\Models\TenantWhatsappSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * WhatsAppSender
 *
 * Single tenant-scoped WhatsApp egress point for the whole AI workforce.
 * Resolves the tenant's own connected WhatsApp settings (never another
 * tenant's), applies retry/backoff and returns a normalized result.
 *
 * Credentials are read from TenantWhatsappSettings (encrypted at rest via
 * EncryptsAttributes) — never from the legacy ConnectedWebsite store.
 */
class WhatsAppSender
{
    public function send(Tenant $tenant, ?string $phone, string $message): array
    {
        if (!$phone) {
            return ['success' => false, 'error' => 'no_phone'];
        }

        $connection = TenantWhatsappSettings::where('tenant_id', $tenant->id)
            ->where('phone_id', '!=', '')
            ->where('is_connected', true)
            ->where('verification_status', 'verified')
            ->where('onboarding_state', 'ready')
            ->first();

        if (!$connection) {
            return ['success' => false, 'error' => 'whatsapp_not_connected'];
        }

        $accessToken = $connection->access_token;
        $phoneId = $connection->phone_id;

        if (!$accessToken || !$phoneId) {
            return ['success' => false, 'error' => 'whatsapp_credentials_missing'];
        }

        $apiVersion = config('services.whatsapp.api_version', 'v22.0');

        try {
            $response = Http::retry(2, 500)
                ->timeout(20)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Content-Type' => 'application/json',
                ])
                ->post("https://graph.facebook.com/{$apiVersion}/{$phoneId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'to' => $phone,
                    'text' => ['body' => $message],
                ]);

            if ($response->successful()) {
                $json = $response->json();
                $messageId = $json['messages'][0]['id'] ?? null;

                $this->recordOutbound($tenant, $phone, $message, $messageId);

                return ['success' => true, 'response' => $json, 'message_id' => $messageId];
            }

            Log::channel('ai')->warning('WhatsApp send failed', [
                'tenant_id' => $tenant->id,
                'status' => $response->status(),
                'body' => substr((string) $response->body(), 0, 500),
            ]);

            return ['success' => false, 'error' => 'api_error', 'status' => $response->status()];
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('WhatsApp send exception', [
                'tenant_id' => $tenant->id,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'error' => 'network_error'];
        }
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
            ]),
            'created_at' => now(),
        ]);
    }
}