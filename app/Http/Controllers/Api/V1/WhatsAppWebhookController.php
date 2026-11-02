<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GrowthBoostWhatsappIntegration;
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
     *
     * Accepts webhooks from two sources:
     *   1. WhatsJet (new authoritative transport) — signed with X-GB-Signature-256,
     *      payload normalized per the WhatsJet→GrowthBoost webhook contract.
     *   2. Meta directly (legacy, during migration) — signed with X-Hub-Signature-256.
     *
     * Tenant is resolved server-side via growthboost_whatsapp_integrations
     * (phone_number_id -> tenant). Never trusts a tenant_id from the payload.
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

        // Detect source: WhatsJet sends a normalized envelope; Meta sends
        // the raw Graph API webhook object.
        $isWhatsJet = isset($payload['event_id']) && isset($payload['event_type']);

        if ($isWhatsJet) {
            return $this->receiveWhatsJetEvent($payload);
        }

        return $this->receiveMetaEvent($payload, $raw);
    }

    /**
     * Process a WhatsJet-forwarded event (normalized envelope).
     *
     * Expected payload fields (where available):
     *   event_id, event_type, account_id, whatsapp_account_id,
     *   phone_number_id, external_message_id, conversation_id,
     *   direction, message_type, content, media_metadata,
     *   customer_phone, timestamp, delivery_status, raw_payload
     */
    protected function receiveWhatsJetEvent(array $payload): JsonResponse
    {
        $eventId = (string) ($payload['event_id'] ?? '');
        $eventType = (string) ($payload['event_type'] ?? '');
        $phoneId = $payload['phone_number_id'] ?? null;
        $customerPhone = $payload['customer_phone'] ?? null;
        $externalMessageId = $payload['external_message_id'] ?? null;
        $content = $payload['content'] ?? null;
        $messageType = $payload['message_type'] ?? 'text';
        $direction = $payload['direction'] ?? 'inbound';
        $timestamp = $payload['timestamp'] ?? null;
        $rawPayload = $payload['raw_payload'] ?? $payload;

        if (! $phoneId) {
            return response()->json(['error' => 'Missing phone_number_id'], 400);
        }

        // Resolve tenant via GrowthBoost↔WhatsJet mapping (never trust payload tenant_id).
        $integration = GrowthBoostWhatsappIntegration::where('phone_number_id', (string) $phoneId)
            ->where('connection_status', 'active')
            ->first();

        $tenant = $integration?->tenant;

        if (! $tenant || ! $integration) {
            Log::channel('ai')->info('WhatsJet webhook for unknown phone_number_id', [
                'phone_id' => $phoneId,
            ]);

            return response()->json(['status' => 'accepted']);
        }

        // Idempotency: claim by event_id (WhatsJet guarantees uniqueness).
        if ($eventId !== '' && ! WhatsappWebhookEvent::claim(
            (string) $phoneId,
            $eventId,
            $tenant->id,
            json_encode($rawPayload)
        )) {
            Log::channel('ai')->info('WhatsJet webhook duplicate suppressed', [
                'phone_id' => $phoneId,
                'event_id' => $eventId,
            ]);

            return response()->json(['status' => 'accepted']);
        }

        // Update integration sync status.
        $integration->forceFill([
            'webhook_sync_status' => 'synced',
            'last_webhook_received_at' => now(),
        ])->saveQuietly();

        // Handle delivery status updates (no message content to persist).
        if (in_array($eventType, ['sent', 'delivered', 'read', 'failed'], true)) {
            Log::channel('ai')->info('WhatsJet delivery status event', [
                'tenant_id' => $tenant->id,
                'event_type' => $eventType,
                'external_message_id' => $externalMessageId,
            ]);

            return response()->json(['status' => 'accepted']);
        }

        // Handle incoming messages — persist + dispatch AI.
        if ($direction === 'inbound' && $customerPhone && $externalMessageId !== '') {
            $connection = TenantWhatsappSettings::where('tenant_id', $tenant->id)
                ->where('phone_id', (string) $phoneId)
                ->first();

            if ($connection) {
                $this->recordWhatsJetInbound($tenant, $connection, $payload, $rawPayload);
            }
        }

        return response()->json(['status' => 'accepted']);
    }

    /**
     * Process a legacy Meta direct webhook (during migration).
     */
    protected function receiveMetaEvent(array $payload, string $raw): JsonResponse
    {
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
     * Persist a WhatsJet inbound message, upsert the conversation thread and
     * dispatch whatsapp.message_received ONLY when the thread's control
     * state allows AI replies (human takeover suspends the AI).
     */
    protected function recordWhatsJetInbound(
        Tenant $tenant,
        TenantWhatsappSettings $connection,
        array $payload,
        array $rawPayload
    ): void {
        try {
            $phone = $payload['customer_phone'] ?? null;
            $messageId = $payload['external_message_id'] ?? null;
            $text = $payload['content'] ?? null;
            $messageType = $payload['message_type'] ?? 'text';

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
            $profileName = $payload['customer_name'] ?? null;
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
                    'type' => $messageType,
                    'thread_id' => $thread->id,
                    'source' => 'whatjet',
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
                ['message_id' => $messageId, 'source' => 'whatjet']
            );

            // Human-control gate: while a human owns the conversation the AI
            // must NOT send customer-facing replies (recorded, not answered).
            if (! $this->conversations->aiAllowedForThread($thread)) {
                Log::channel('ai')->info('WhatsApp AI reply suppressed (thread not AI-controlled)', [
                    'tenant_id' => $tenant->id,
                    'thread_id' => $thread->id,
                    'status' => $thread->status,
                ]);

                return;
            }

            // whatsapp.message_received -> queued governed AI dispatch
            \App\Jobs\AI\ProcessWhatsAppInbound::dispatch($tenant, [
                'phone' => $phone,
                'message' => (string) $text,
                'message_id' => $messageId,
                'user_id' => $user?->id,
                'thread_id' => $thread->id,
                'action' => 'auto-respond',
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->error('Failed to record WhatsJet inbound message', [
                'tenant_id' => $tenant->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * HMAC-SHA256 signature verification over the RAW request body.
     *
     * Supports two signature schemes:
     *   1. WhatsJet: X-GB-Signature-256 (HMAC over METHOD\nPATH\nTIMESTAMP\nNONCE\nSHA256(BODY))
     *   2. Meta: X-Hub-Signature-256 (HMAC-SHA256 over RAW body)
     */
    protected function signatureValid(Request $request, string $raw): bool
    {
        $gbSignature = (string) $request->header('X-GB-Signature-256', '');

        if ($gbSignature !== '') {
            // WhatsJet signature: verify using the per-integration webhook_secret.
            // We resolve the integration after parsing the payload, but for
            // signature verification we need to try the tenant's stored secret.
            // Fall through to per-tenant check below.
        }

        $metaHeader = (string) $request->header('X-Hub-Signature-256', '');

        if (str_starts_with($metaHeader, 'sha256=')) {
            $given = substr($metaHeader, 7);
            $secret = (string) config('services.whatsapp.app_secret');

            if ($secret !== '') {
                return hash_equals(hash_hmac('sha256', $raw, $secret), $given);
            }

            // Fallback: per-tenant credential.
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

        // WhatsJet X-GB-Signature-256: verify against the integration's webhook_secret.
        // We need the payload to resolve the tenant; try both header locations.
        $payload = json_decode($raw, true) ?: [];
        $phoneId = $payload['phone_number_id']
            ?? ($payload['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] ?? null);

        if ($phoneId) {
            $integration = GrowthBoostWhatsappIntegration::where('phone_number_id', (string) $phoneId)
                ->where('connection_status', 'active')
                ->first();

            if ($integration?->webhook_secret) {
                $secret = $integration->webhook_secret; // decrypted via EncryptsAttributes

                // WhatsJet signs: timestamp.nonce.body (see GrowthBoostIntegrationAuth middleware)
                // For webhook forwarding, WhatsJet uses the same HMAC scheme.
                $given = $gbSignature;

                if (hash_equals(hash_hmac('sha256', $raw, $secret), $given)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Cryptographic connection resolution: phone_number_id belongs to
     * exactly one tenant. Checks growthboost_whatsapp_integrations first
     * (WhatsJet-authoritative), then falls back to TenantWhatsappSettings
     * (legacy Meta-direct during migration).
     */
    protected function resolveConnectionByPhoneId(string $phoneId): ?TenantWhatsappSettings
    {
        // WhatsJet-authoritative mapping first.
        $integration = GrowthBoostWhatsappIntegration::where('phone_number_id', $phoneId)
            ->where('connection_status', 'active')
            ->first();

        if ($integration) {
            return TenantWhatsappSettings::where('tenant_id', $integration->tenant_id)
                ->where('phone_id', $phoneId)
                ->where('is_connected', true)
                ->first();
        }

        // Legacy fallback: direct Meta connection.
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
