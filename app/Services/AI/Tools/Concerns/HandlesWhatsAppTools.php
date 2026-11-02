<?php

namespace App\Services\AI\Tools\Concerns;

use App\Models\AI\CustomerProfile;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolResult;
use Illuminate\Support\Facades\DB;

trait HandlesWhatsAppTools
{
    protected function getWhatsAppCustomer(ToolContext $ctx, array $args): ToolResult
    {
        $phone = preg_replace('/[^0-9+]/', '', (string) $args['phone']);

        $user = \App\Models\User::where('tenant_id', $ctx->tenant->id)
            ->where('phone', $phone)
            ->first(['id', 'name', 'email', 'phone']);

        if (! $user) {
            // Not an error: an unknown WhatsApp number is a legitimate state.
            return ToolResult::success(['customer' => null], 'No registered customer with this number in this store.');
        }

        return ToolResult::success([
            'customer' => [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
            ],
        ], 'WhatsApp customer resolved.');
    }

    protected function getWhatsAppMessages(ToolContext $ctx, array $args): ToolResult
    {
        $phone = preg_replace('/[^0-9+]/', '', (string) $args['phone']);
        $limit = min(50, max(1, (int) ($args['limit'] ?? 10)));

        $messages = DB::table('sales_conversations')
            ->where('tenant_id', $ctx->tenant->id)
            ->where('channel', 'whatsapp')
            ->orderByDesc('created_at')
            ->limit($limit * 5)
            ->get();

        // metadata is a JSON column decoded per-driver (array|string|null) —
        // normalize in PHP and filter by phone here for portability.
        $filtered = $messages->filter(function ($m) use ($phone) {
            $meta = is_string($m->metadata ?? null)
                ? (json_decode($m->metadata, true) ?: [])
                : (array) ($m->metadata ?? []);

            $metaPhone = preg_replace('/[^0-9+]/', '', (string) ($meta['phone'] ?? ''));

            return $metaPhone === '' || $metaPhone === $phone;
        })->take($limit);

        return ToolResult::success([
            'count' => $filtered->count(),
            'messages' => $filtered->map(function ($m) {
                $meta = is_string($m->metadata ?? null)
                    ? (json_decode($m->metadata, true) ?: [])
                    : (array) ($m->metadata ?? []);

                return [
                    'direction' => $meta['direction'] ?? 'outbound',
                    'message' => $m->message,
                    'created_at' => $m->created_at,
                ];
            })->values()->all(),
        ], 'WhatsApp conversation retrieved.');
    }

    protected function sendWhatsApp(ToolContext $ctx, array $args): ToolResult
    {
        $phone = preg_replace('/[^0-9+]/', '', (string) $args['phone']);
        $message = strip_tags((string) $args['message']);
        $userId = isset($args['user_id']) ? (int) $args['user_id'] : null;

        // Resolve the user if only a phone was provided (tenant-scoped).
        if (! $userId) {
            $userId = \App\Models\User::where('tenant_id', $ctx->tenant->id)->where('phone', $phone)->value('id');
        }

        $governanceInput = [
            'worker_type' => $ctx->workerType,
            'trigger_event' => $args['trigger_event'] ?? ($ctx->sleEvent ?? 'tool_whatsapp_send'),
            'idempotency_key' => 'tool_'.md5($ctx->tenant->id.'|'.$phone.'|'.$message),
            'confidence' => (float) ($args['confidence'] ?? 0.9),
            'user_id' => $userId,
            'phone' => $phone,
            'channel' => 'whatsapp',
        ];

        $outcome = $this->governance->gateAndSend(
            $ctx->tenant,
            $governanceInput,
            $message,
            fn () => $this->whatsApp->send($ctx->tenant, $phone, $message)
        );

        return match ($outcome['status'] ?? 'failed') {
            'sent' => ToolResult::success($outcome, 'WhatsApp message sent.'),
            'approval_required' => ToolResult::approvalRequired(
                'Message queued for merchant approval.',
                $outcome['ledger_id'] ?? null
            ),
            'suppressed' => ToolResult::success($outcome, 'Message suppressed by governance: '.($outcome['reason'] ?? 'policy')),
            default => ToolResult::error('WHATSAPP_SEND_FAILED', 'The message could not be delivered.'),
        };
    }

    /*
     |------------------------------------------------------------------
     | Milestone 6 — read-only WhatsApp commerce + human handoff.
     |
     | Customer-safe projections only: cost, supplier, min_stock and
     | other internal fields are never exposed. Tenant-scoped via
     | Product::forTenant(). No mutations.
     |------------------------------------------------------------------
     */

    protected function searchProductsForCustomer(ToolContext $ctx, array $args): ToolResult
    {
        $query = \App\Models\Product::forTenant($ctx->tenant->id)->active();

        $term = strip_tags((string) $args['query']);
        if ($term !== '') {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$term}%")
                ->orWhere('category', 'like', "%{$term}%")
                ->orWhere('description', 'like', "%{$term}%"));
        }

        $limit = min(10, max(1, (int) ($args['limit'] ?? 5)));
        $products = $query->inStock()->orderByDesc('total_sold')->limit($limit)->get();

        return ToolResult::success([
            'count' => $products->count(),
            'products' => $products->map(fn ($p) => [
                'product_id' => $p->id,
                'name' => $p->name,
                'price' => (float) $p->price,
                'category' => $p->category,
                'in_stock' => (bool) $p->in_stock,
                'product_url' => $this->productUrl($ctx->tenant, $p->slug, $p->id),
            ])->all(),
        ], $products->isEmpty()
            ? 'No matching in-stock products found.'
            : 'In-stock products retrieved for the customer.');
    }

    protected function getLiveProductDetails(ToolContext $ctx, array $args): ToolResult
    {
        $product = \App\Models\Product::forTenant($ctx->tenant->id)->find((int) $args['product_id']);

        if (! $product) {
            return ToolResult::error('PRODUCT_NOT_FOUND', 'That product is not available in this store.');
        }

        return ToolResult::success([
            'product_id' => $product->id,
            'name' => $product->name,
            'description' => \Illuminate\Support\Str::limit((string) $product->description, 500),
            'price' => (float) $product->price,
            'category' => $product->category,
            'in_stock' => (bool) $product->in_stock,
            'product_url' => $this->productUrl($ctx->tenant, $product->slug, $product->id),
        ], 'Live product details retrieved.');
    }

    protected function getLiveProductInventory(ToolContext $ctx, array $args): ToolResult
    {
        $product = \App\Models\Product::forTenant($ctx->tenant->id)->find((int) $args['product_id']);

        if (! $product) {
            return ToolResult::error('PRODUCT_NOT_FOUND', 'That product is not available in this store.');
        }

        // Customer-safe availability bucket — internal min_stock threshold
        // is intentionally not exposed.
        $bucket = match (true) {
            (int) $product->stock <= 0 || ! $product->in_stock => 'out_of_stock',
            (int) $product->stock <= 5 => 'low_stock',
            default => 'in_stock',
        };

        return ToolResult::success([
            'product_id' => $product->id,
            'availability' => $bucket,
            'in_stock' => $bucket !== 'out_of_stock',
        ], 'Live inventory retrieved.');
    }

    protected function requestHumanHandoff(ToolContext $ctx, array $args): ToolResult
    {
        $phone = preg_replace('/[^0-9+]/', '', (string) $args['phone']);
        $reason = \Illuminate\Support\Str::limit(strip_tags((string) ($args['reason'] ?? 'Customer requested a human agent.')), 300);
        $userId = isset($args['user_id']) ? (int) $args['user_id'] : null;

        if (! $userId) {
            $userId = \App\Models\User::where('tenant_id', $ctx->tenant->id)->where('phone', $phone)->value('id');
        }

        \Illuminate\Support\Facades\DB::table('sales_conversations')->insert([
            'conversation_id' => 'handoff_'.$ctx->tenant->id.'_'.uniqid(),
            'user_id' => $userId,
            'tenant_id' => $ctx->tenant->id,
            'channel' => 'whatsapp',
            'message' => '[HUMAN_HANDOFF] '.$reason,
            'metadata' => json_encode([
                'type' => 'human_handoff',
                'phone' => $phone,
                'reason' => $reason,
                'worker' => $ctx->workerType,
                'requested_by_tool' => 'request_human_handoff',
            ]),
            'created_at' => now(),
        ]);

        // WhatsApp SaaS: transition the conversation THREAD to
        // HUMAN_REQUESTED so the inbound flow stops auto-replying (AI is
        // suspended until an authorized merchant user resumes it).
        $thread = app(\App\Services\WhatsApp\WhatsAppConversationService::class)
            ->requestHandoffByPhone($ctx->tenant, $phone, $ctx->workerType);

        return ToolResult::success([
            'handoff_requested' => true,
            'phone' => $phone,
            'reason' => $reason,
            'thread_id' => $thread?->id,
            'thread_status' => $thread?->status,
        ], 'Human handoff recorded. A team member will follow up; no automatic message was sent.');
    }
}
