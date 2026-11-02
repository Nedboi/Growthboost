<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantWhatsappSettings;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappWebhookEvent;
use App\Services\AI\AiOrchestrator;
use App\Services\AnalyticsService;
use App\Services\WhatsApp\WhatsAppConversationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * WhatsApp Cloud API webhook (Phases 6.6, 18 + WhatsApp SaaS Phases 2/5).
 *
 * Inbound customer messages -> verify Meta signature -> claim the delivery
 * (whatsapp_webhook_events unique insert, replay/duplicate safe) -> resolve
 * tenant by phone_number_id (server-side, never user input) -> persist the
 * message + upsert the conversation THREAD -> dispatch
 * whatsapp.message_received to the WhatsApp commerce AI worker ONLY when the
 * thread's control state allows AI replies (human takeover suspends AI).
 * No AI work happens inside the HTTP request beyond the governed dispatch.
 *
 * Security:
 *   - X-Hub-Signature-256 verified (HMAC-SHA256 over the RAW body) against a
 *     platform secret or the tenant's stored credential before processing.
 *   - GET verification (hub.challenge) supported for the Meta hand-shake.
 *   - Tenant resolution is cryptographic (phone_number_id -> tenant row).
 */
class WhatsAppWebhookController extends Controller
{
    public function __construct(
        protected AiOrchestrator $orchestrator,
        protected AnalyticsService $analytics,
        protected WhatsAppConversationService $conversations
    ) {}

    /**
     * Meta webhook verification handshake (GET).
     */
    public function verify(Request $request): mixed
    {
        $verifyToken = (string) config('services.whatsapp.verify_token');

        if ($verifyToken === '') {
            return response()->json(['error' => 'Webhook not configured'], 503);
        }

        if ($request->query('hub_mode') === 'subscribe'
            && hash_equals($verifyToken, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)
                ->header('Content-Type', 'text/plain');
        }

        return response()->json(['error' => 'Verification failed'], 403);
    }

    /**
     * Inbound message / status callback (POST).
     */
    public function receive(Request $request): JsonResponse
    {
        $raw = $request->getContent();

        if (! $this->signatureValid($request, $raw)) {
            Log::channel('ai')->warning('WhatsApp webhook signature rejected', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['error' => 'Invalid signature'], 401);
        }

        $payload = json_decode($raw, true);

        if (! is_array($payload)) {
            return response()->json(['error' => 'Invalid payload'], 400);
        }

        // Always ACK quickly; all AI work happens on the queue.
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                $phoneId = $value['metadata']['phone_number_id'] ?? null;

                if (! $phoneId) {
                    continue;
                }

                $connection = $this->resolveConnectionByPhoneId((string) $phoneId);
                $tenant = $connection?->tenant;

                foreach ($value['messages'] ?? [] as $message) {
                    $messageId = (string) ($message['id'] ?? '');

                    if ($messageId === '') {
                        continue;
                    }

                    // Claim BEFORE any processing: duplicate/replay protection
                    // (unique insert — safe under concurrent deliveries).
                    if (! WhatsappWebhookEvent::claim(
                        (string) $phoneId,
                        $messageId,
                        $tenant?->id,
                        $raw
                    )) {
                        Log::channel('ai')->info('WhatsApp webhook duplicate suppressed', [
                            'phone_id' => $phoneId,
                            'message_id' => $messageId,
                        ]);

                        continue;
                    }

                    if (! $tenant || ! $connection) {
                        // Claimed with tenant NULL — hostile replays of unknown
                        // numbers can never hammer resolution queries.
                        Log::channel('ai')->info('WhatsApp webhook for unknown phone_number_id', [
                            'phone_id' => $phoneId,
                        ]);

                        continue;
                    }

                    $this->recordInbound($tenant, $connection, $value, $message, $raw);
                }
            }
        }

        return response()->json(['status' => 'accepted']);
    }

    /**
     * HMAC-SHA256 signature verification over the RAW request body.
     */
    protected function signatureValid(Request $request, string $raw): bool
    {
        $header = (string) $request->header('X-Hub-Signature-256', '');

        if (! str_starts_with($header, 'sha256=')) {
            return false;
        }

        $given = substr($header, 7);

        $secret = (string) config('services.whatsapp.app_secret');

        if ($secret !== '') {
            return hash_equals(hash_hmac('sha256', $raw, $secret), $given);
        }

        // Fallback: per-tenant credential from the payload's phone_number_id.
        $payload = json_decode($raw, true) ?: [];
        $phoneId = $payload['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] ?? null;

        if ($phoneId) {
            $settings = TenantWhatsappSettings::where('phone_id', (string) $phoneId)->first();

            if ($settings?->api_key) {
                return hash_equals(hash_hmac('sha256', $raw, $settings->api_key), $given);
            }
        }

        return false;
    }

    /**
     * Cryptographic connection resolution: phone_number_id belongs to
     * exactly one tenant's WhatsApp settings. Never trusts payload tenant
     * identifiers. The connection row (not the website row) is the source
     * of truth for inbound routing.
     */
    protected function resolveConnectionByPhoneId(string $phoneId): ?TenantWhatsappSettings
    {
        return TenantWhatsappSettings::where('phone_id', $phoneId)
            ->where('is_connected', true)
            ->first();
    }

    /**
     * Persist the inbound message, upsert the conversation thread and
     * dispatch whatsapp.message_received ONLY when the thread's control
     * state allows AI replies (human takeover suspends the AI).
     */
    protected function recordInbound(
        Tenant $tenant,
        TenantWhatsappSettings $connection,
        array $value,
        array $message,
        string $raw = ''
    ): void {
        try {
            $phone = $message['from'] ?? null;
            $text = $message['text']['body'] ?? null;
            $messageId = $message['id'] ?? null;

            if (! $phone || ! $messageId) {
                return;
            }

            // Secondary legacy guard: rows created before the
            // whatsapp_webhook_events claim table existed.
            $exists = DB::table('sales_conversations')
                ->where('tenant_id', $tenant->id)
                ->where('channel', 'whatsapp')
                ->where('metadata->message_id', $messageId)
                ->exists();

            if ($exists) {
                return;
            }

            // Tenant-scoped customer resolution (never create cross-tenant users).
            $user = User::where('tenant_id', $tenant->id)->where('phone', $phone)->first();

            // Conversation THREAD (tenant + connection + customer phone).
            $profileName = $value['contacts'][0]['profile']['name'] ?? null;
            $thread = $this->conversations->resolveThread($tenant, $connection, (string) $phone, $profileName);
            $this->conversations->touchInbound($thread, (string) $messageId);

            DB::table('sales_conversations')->insert([
                'conversation_id' => 'wa_'.mb_substr($messageId, 0, 80),
                'user_id' => $user?->id,
                'tenant_id' => $tenant->id,
                'channel' => 'whatsapp',
                'message' => mb_substr((string) $text, 0, 5000),
                'response' => null,
                'metadata' => json_encode([
                    'direction' => 'inbound',
                    'phone' => $phone,
                    'message_id' => $messageId,
                    'profile_name' => $profileName,
                    'type' => $message['type'] ?? 'text',
                    'thread_id' => $thread->id,
                ]),
                'created_at' => now(),
            ]);

            $connection->forceFill(['last_inbound_at' => now()])->saveQuietly();

            $this->analytics->recordEvent(
                (int) $tenant->id,
                'whatsapp_message_received',
                1,
                'whatsapp',
                $user?->id,
                null,
                'whatsapp_message',
                ['message_id' => $messageId]
            );

            // Human-control gate: while a human owns the conversation the AI
            // must NOT send customer-facing replies (recorded, not answered).
            if (! $this->conversations->aiAllowedForThread($thread)) {
                Log::channel('ai')->info('WhatsApp AI reply suppressed (thread not AI-controlled)', [
                    'tenant_id' => $tenant->id,
                    'thread_id' => $thread->id,
                    'status' => $thread->status,
                ]);

                $this->analytics->recordEvent(
                    (int) $tenant->id,
                    'whatsapp_message_ai_suppressed',
                    1,
                    'whatsapp',
                    $user?->id,
                    null,
                    'whatsapp_message',
                    ['thread_id' => $thread->id, 'status' => $thread->status]
                );

                return;
            }

            // whatsapp.message_received -> queued governed AI dispatch
            // (webhook returns 200 to Meta immediately; the LLM tool-loop
            // draft + governed delivery run on queue ai-events).
            \App\Jobs\AI\ProcessWhatsAppInbound::dispatch($tenant, [
                'phone' => $phone,
                'message' => (string) $text,
                'message_id' => $messageId,
                'user_id' => $user?->id,
                'thread_id' => $thread->id,
                'action' => 'auto-respond',
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->error('Failed to record inbound WhatsApp message', [
                'tenant_id' => $tenant->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
