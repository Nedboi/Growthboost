<?php

namespace App\Services\AI\Tools;

use App\Models\Tenant;

/**
 * Immutable execution context for one tool call.
 *
 * The tenant is ALWAYS resolved server-side (from the authenticated worker
 * event or the authenticated user) — never from AI-generated arguments or
 * frontend input (Phase 2). Every handler receives this context and must
 * scope all queries through $context->tenant.
 */
class ToolContext
{
    public function __construct(
        public readonly Tenant $tenant,
        public readonly string $workerType,
        public readonly ?int $userId = null,
        public readonly ?string $correlationId = null,
        public readonly ?string $sleEvent = null,
        /**
         * WhatsApp conversation identity of the CURRENT customer (normalized
         * digits). Server-derived from the inbound event — NEVER from model
         * output. Lets checkout/cart handlers transition the owning thread
         * (CHECKOUT_PENDING / ORDER_COMPLETED) without a second lookup.
         */
        public readonly ?string $conversationPhone = null
    ) {}

    public function toArray(): array
    {
        return [
            'tenant_id' => $this->tenant->id,
            'worker' => $this->workerType,
            'user_id' => $this->userId,
            'correlation_id' => $this->correlationId,
            'sle_event' => $this->sleEvent,
        ];
    }
}
