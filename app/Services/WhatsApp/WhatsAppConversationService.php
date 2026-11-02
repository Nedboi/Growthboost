<?php

namespace App\Services\WhatsApp;

use App\Models\Tenant;
use App\Models\TenantWhatsappSettings;
use App\Models\User;
use App\Models\WhatsappConversation;
use Illuminate\Support\Str;

/**
 * WhatsAppConversationService (Phase 5 — WhatsApp SaaS).
 *
 * Single owner of conversation THREAD identity and the AI/human control
 * state machine (AI_ACTIVE → HUMAN_REQUESTED → HUMAN_ACTIVE → AI_RESUMED …).
 *
 * Isolation rules:
 *   - every lookup is scoped by tenant_id (never trust phone alone);
 *   - a thread is unique per (tenant, connection, normalized phone);
 *   - state transitions only happen through the guarded methods below so
 *     the audit trail (human_user_id + timestamps) is always written.
 */
class WhatsAppConversationService
{
    /** Latest thread for this customer on this tenant (any connection). */
    public function findByPhone(Tenant $tenant, string $phone): ?WhatsappConversation
    {
        $normalized = WhatsappConversation::normalizePhone($phone);

        if ($normalized === '') {
            return null;
        }

        return WhatsappConversation::where('tenant_id', $tenant->id)
            ->where('external_customer_phone', $normalized)
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->first();
    }

    /** Resolve or lazily create the thread for (tenant, connection, phone). */
    public function resolveThread(
        Tenant $tenant,
        TenantWhatsappSettings $connection,
        string $phone,
        ?string $profileName = null
    ): WhatsappConversation {
        $normalized = WhatsappConversation::normalizePhone($phone);

        $thread = WhatsappConversation::where('tenant_id', $tenant->id)
            ->where('tenant_whatsapp_settings_id', $connection->id)
            ->where('external_customer_phone', $normalized)
            ->first();

        if (! $thread) {
            $thread = WhatsappConversation::create([
                'tenant_id' => $tenant->id,
                'tenant_whatsapp_settings_id' => $connection->id,
                'external_customer_phone' => $normalized,
                'profile_name' => $profileName,
                'status' => WhatsappConversation::STATUS_AI_ACTIVE,
                'last_message_at' => now(),
            ]);
        } elseif ($profileName && $thread->profile_name !== $profileName) {
            $thread->update(['profile_name' => $profileName]);
        }

        return $thread;
    }

    /** Record that an inbound message arrived on this thread. */
    public function touchInbound(WhatsappConversation $thread, ?string $externalMessageId = null): void
    {
        $thread->forceFill([
            'last_message_at' => now(),
            'last_inbound_at' => now(),
            'last_inbound_message_id' => $externalMessageId ?? $thread->last_inbound_message_id,
        ])->save();
    }

    /** Record that an outbound (AI or human) message was sent on this thread. */
    public function touchOutbound(WhatsappConversation $thread): void
    {
        $thread->forceFill([
            'last_message_at' => now(),
            'last_outbound_at' => now(),
        ])->save();
    }

    /**
     * AI (or the customer) asked for a human.
     * No-op when the conversation is already human-controlled or closed.
     */
    public function requestHandoff(WhatsappConversation $thread, ?string $worker = null): bool
    {
        if (! $thread->aiCanReply()) {
            return false;
        }

        $thread->forceFill([
            'status' => WhatsappConversation::STATUS_HUMAN_REQUESTED,
            'human_requested_at' => now(),
            'metadata' => array_merge($thread->metadata ?? [], [
                'handoff_worker' => $worker,
                'handoff_requested_at' => now()->toIso8601String(),
            ]),
        ])->save();

        return true;
    }

    /** Handoff request by phone (tool-layer entry point). Tenant-scoped. */
    public function requestHandoffByPhone(Tenant $tenant, string $phone, ?string $worker = null): ?WhatsappConversation
    {
        $thread = $this->findByPhone($tenant, $phone);

        if (! $thread) {
            return null;
        }

        $this->requestHandoff($thread, $worker);

        return $thread->refresh();
    }

    /** An authorized merchant user takes control; AI must stop replying. */
    public function takeOver(WhatsappConversation $thread, User $user): bool
    {
        if ($thread->status === WhatsappConversation::STATUS_CLOSED) {
            return false;
        }

        $thread->forceFill([
            'status' => WhatsappConversation::STATUS_HUMAN_ACTIVE,
            'human_user_id' => $user->id,
            'human_taken_over_at' => now(),
        ])->save();

        return true;
    }

    /** An authorized merchant user releases the conversation back to the AI. */
    public function resumeAi(WhatsappConversation $thread, User $user): bool
    {
        if (! $thread->isHumanControlled()) {
            return false;
        }

        $thread->forceFill([
            'status' => WhatsappConversation::STATUS_AI_RESUMED,
            'ai_resumed_at' => now(),
            'human_user_id' => null,
            'metadata' => array_merge($thread->metadata ?? [], [
                'ai_resumed_by' => $user->id,
                'ai_resumed_at' => now()->toIso8601String(),
            ]),
        ])->save();

        return true;
    }

    /** Thread-level AI gate: connection preference + handoff state. */
    public function aiAllowedForThread(WhatsappConversation $thread): bool
    {
        $connection = $thread->connection;

        if ($connection && (! $connection->ai_enabled || $connection->handoff_policy === 'human_only')) {
            return false;
        }

        return $thread->aiCanReply();
    }

    /*
     |------------------------------------------------------------------
     | Checkout lifecycle (Phase 9 wiring)
     |
     | Server-derived conversation identity only (ToolContext::
     | conversationPhone comes from the inbound event — never from model
     | output). Human-controlled/closed threads are never mutated by AI
     | tools. Commerce stays authoritative; these are THREAD states only.
     |------------------------------------------------------------------
     */

    public function markCheckoutPending(Tenant $tenant, ?string $phone): ?WhatsappConversation
    {
        return $this->transitionForTool(
            $tenant,
            $phone,
            [WhatsappConversation::STATUS_AI_ACTIVE, WhatsappConversation::STATUS_AI_RESUMED, WhatsappConversation::STATUS_CHECKOUT_PENDING],
            WhatsappConversation::STATUS_CHECKOUT_PENDING
        );
    }

    public function markOrderCompleted(Tenant $tenant, ?string $phone): ?WhatsappConversation
    {
        return $this->transitionForTool(
            $tenant,
            $phone,
            [WhatsappConversation::STATUS_AI_ACTIVE, WhatsappConversation::STATUS_AI_RESUMED, WhatsappConversation::STATUS_CHECKOUT_PENDING],
            WhatsappConversation::STATUS_ORDER_COMPLETED
        );
    }

    /** @param string[] $fromStatuses */
    protected function transitionForTool(Tenant $tenant, ?string $phone, array $fromStatuses, string $to): ?WhatsappConversation
    {
        if ($phone === null || $phone === '') {
            return null;
        }

        $thread = $this->findByPhone($tenant, $phone);

        if (! $thread || ! in_array($thread->status, $fromStatuses, true)) {
            return null;
        }

        $thread->forceFill(['status' => $to])->save();

        return $thread;
    }

    /*
     |------------------------------------------------------------------
     | Conversation summaries (bounded memory layer)
     |
     | Regenerated only when at least $minNewInbound NEW inbound messages
     | arrived since the last summary (cost-bounded). The summary is a
     | compression of the recent transcript for prompt context — it is
     | NEVER authoritative for inventory, pricing, payment or order data.
     |------------------------------------------------------------------
     */

    public function maybeRefreshSummary(WhatsappConversation $thread, ?int $minNewInbound = null): bool
    {
        $min = $minNewInbound
            ?? (int) config('ai-workforce.whatsapp.summary_min_new_inbound', 10);

        if ($min < 1) {
            return false;
        }

        $since = $thread->summary_generated_at;
        $rows = \Illuminate\Support\Facades\DB::table('sales_conversations')
            ->where('tenant_id', $thread->tenant_id)
            ->where('channel', 'whatsapp')
            ->when($since, fn ($q) => $q->where('created_at', '>', $since))
            ->orderByDesc('created_at')
            ->limit(250)
            ->get();

        $newInbound = $rows->filter(function ($m) use ($thread) {
            $meta = is_string($m->metadata ?? null)
                ? (json_decode($m->metadata, true) ?: [])
                : (array) ($m->metadata ?? []);

            return ($meta['direction'] ?? '') === 'inbound'
                && WhatsappConversation::normalizePhone((string) ($meta['phone'] ?? '')) === $thread->external_customer_phone;
        });

        if ($newInbound->count() < $min) {
            return false;
        }

        $messages = $thread->recentMessages(30);

        if ($messages === []) {
            return false;
        }

        $transcript = Str::limit(implode("\n", array_map(
            fn ($m) => ($m['direction'] === 'inbound' ? 'Customer' : 'Store').': '.$m['message'],
            $messages
        )), 6000, '…');

        try {
            $response = app(\App\Services\AI\Providers\AiProviderManager::class)->attempt(
                fn ($provider) => $provider->complete(new \App\Contracts\AI\AiProviderRequest(
                    messages: [
                        ['role' => 'system', 'content' => 'Summarize this customer-service conversation in at most 120 words of plain text. Capture: what the customer wants, products discussed, cart/order state, commitments made. Never invent facts. No preamble.'],
                        ['role' => 'user', 'content' => $transcript],
                    ],
                    model: 'gpt-4o-mini',
                    maxTokens: 300,
                    tenantId: $thread->tenant_id,
                    featureType: 'whatsapp_conversation_summary',
                )),
                null,
                null,
                'text'
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::channel('ai')->warning('WhatsApp summary refresh skipped', [
                'tenant_id' => $thread->tenant_id,
                'thread_id' => $thread->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        $summary = trim(strip_tags((string) $response->content));

        if ($summary === '') {
            return false;
        }

        $thread->forceFill([
            'summary' => Str::limit($summary, 1500, '…'),
            'summary_generated_at' => now(),
        ])->save();

        return true;
    }
}
