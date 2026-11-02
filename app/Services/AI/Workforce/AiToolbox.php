<?php

namespace App\Services\AI\Workforce;

use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * AiToolbox
 *
 * Explicit, permission-scoped tools for AI workers (Phase 25).
 * Workers NEVER get unrestricted database access. Every tool:
 *   - enforces tenant_id scoping,
 *   - validates inputs,
 *   - validates outputs,
 *   - writes an audit log entry.
 *
 * REFACTOR (AI Tool Registry integration):
 *   This class is kept for backwards compatibility with existing workers.
 *   Every call is now DELEGATED to the central ToolRegistry, which adds
 *   tool-level permissions, schema validation, risk/approval policy,
 *   normalized result envelopes and a dedicated execution log
 *   (ai_tool_executions). Worker permission maps below are translated into
 *   registry permissions so legacy workers keep working unchanged.
 */
class AiToolbox
{
    /**
     * Worker -> allowed tools (legacy map). Translated to ToolRegistry
     * permissions on every call; anything not listed is still denied.
     */
    protected array $permissions = [
        'customer-intelligence-worker' => ['get_customer', 'get_customer_history', 'get_customer_preferences', 'get_product', 'search_products', 'get_order', 'update_customer_insights'],
        'whatsapp-worker' => ['get_customer', 'get_product', 'search_products', 'get_order', 'send_whatsapp'],
        'recommendation-worker' => ['get_customer', 'get_customer_history', 'get_product', 'search_products', 'create_recommendation'],
        'upsell-worker' => ['get_product', 'search_products', 'create_recommendation'],
        'cross-sell-worker' => ['get_product', 'search_products', 'create_recommendation'],
        'inventory-worker' => ['get_inventory', 'search_products', 'create_owner_alert'],
        'reengagement-worker' => ['get_customer', 'get_customer_history', 'get_customer_preferences', 'get_product', 'send_whatsapp'],
        'back-in-stock-worker' => ['get_customer', 'get_product', 'get_inventory', 'send_whatsapp'],
        'price-drop-worker' => ['get_customer', 'get_product', 'send_whatsapp'],
        'cart-recovery-worker' => ['get_customer', 'get_cart', 'get_product', 'send_whatsapp'],
        'referral-worker' => ['get_customer', 'create_referral', 'send_whatsapp'],
        'feedback-recovery-worker' => ['get_customer', 'get_order', 'record_feedback', 'request_human_handoff', 'send_whatsapp'],
        'opportunity-worker' => ['search_products', 'get_inventory', 'create_owner_alert'],
        'owner-insight-worker' => ['get_customer', 'search_products', 'get_inventory', 'create_owner_alert'],
    ];

    /**
     * Legacy tool name -> ToolRegistry tool name + required permission.
     * The registry enforces the permission; this map keeps legacy worker
     * call-sites working without modification.
     */
    protected array $toolMap = [
        'get_customer' => ['tool' => 'get_customer', 'permission' => 'read_customer'],
        'get_customer_history' => ['tool' => 'get_customer_orders', 'permission' => 'read_order'],
        'get_customer_preferences' => ['tool' => 'get_customer_preferences', 'permission' => 'read_customer'],
        'update_customer_insights' => ['tool' => 'update_customer_insights', 'permission' => 'read_customer'],
        'get_product' => ['tool' => 'get_product', 'permission' => 'read_product'],
        'search_products' => ['tool' => 'search_products', 'permission' => 'read_product'],
        'get_inventory' => ['tool' => 'get_product_inventory', 'permission' => 'read_product'],
        'get_order' => ['tool' => 'get_order', 'permission' => 'read_order'],
        'get_cart' => ['tool' => null, 'permission' => 'read_order'],
        'create_recommendation' => ['tool' => 'create_recommendation_opportunity', 'permission' => 'read_analytics'],
        'create_referral' => ['tool' => null, 'permission' => null],
        'record_feedback' => ['tool' => null, 'permission' => null],
        'request_human_handoff' => ['tool' => null, 'permission' => null],
        'create_owner_alert' => ['tool' => null, 'permission' => null],
        'send_whatsapp' => ['tool' => 'send_whatsapp_message', 'permission' => 'send_whatsapp'],
    ];

    public function __construct(
        protected WorkerSettingsService $settings,
        protected ToolRegistry $registry
    ) {}

    /**
     * Execute a tool on behalf of a worker.
     *
     * Mapped tools are delegated to the central ToolRegistry (permission +
     * schema validation + approval policy + execution log). Legacy-only
     * tools (owner alerts, referrals, feedback, handoff) keep their
     * tenant-scoped implementations below and their ai_worker_runs audit.
     */
    public function call(Tenant $tenant, string $workerType, string $tool, array $args = []): array
    {
        // Permission check (legacy map) — anything not listed is denied.
        if (!in_array($tool, $this->permissions[$workerType] ?? [], true)) {
            $this->audit($tenant, $workerType, $tool, $args, 'denied');

            return ['ok' => false, 'error' => "Tool '{$tool}' not granted to '{$workerType}'"];
        }

        $mapping = $this->toolMap[$tool] ?? null;

        // Registry-backed tool: delegate with full pipeline.
        if ($mapping && $mapping['tool'] !== null) {
            $result = $this->registry->execute(
                new ToolContext($tenant, $workerType, $args['user_id'] ?? null, null, $args['trigger_event'] ?? null),
                $mapping['tool'],
                $args
            );

            // Normalize the registry envelope to the legacy {ok, ...} shape.
            return $this->toLegacyShape($tool, $result);
        }

        // Legacy-only tool: keep the existing implementation.
        try {
            $result = match ($tool) {
                'get_cart' => $this->getCart($tenant, $args),
                'create_referral' => $this->createReferral($tenant, $args),
                'record_feedback' => $this->recordFeedback($tenant, $args),
                'request_human_handoff' => $this->requestHumanHandoff($tenant, $workerType, $args),
                'create_owner_alert' => $this->createOwnerAlert($tenant, $workerType, $args),
                default => ['ok' => false, 'error' => "Unknown tool '{$tool}'"],
            };
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('Tool execution failed', [
                'tenant_id' => $tenant->id,
                'worker' => $workerType,
                'tool' => $tool,
                'error' => $e->getMessage(),
            ]);

            $result = ['ok' => false, 'error' => 'tool_execution_failed'];
        }

        $this->audit($tenant, $workerType, $tool, $args, ($result['ok'] ?? false) ? 'ok' : 'error');

        return $result;
    }

    /**
     * Convert the registry envelope into the legacy toolbox shape so existing
     * worker call-sites keep working unchanged.
     */
    protected function toLegacyShape(string $legacyTool, array $result): array
    {
        if (! ($result['success'] ?? false)) {
            $shape = ['ok' => false, 'error' => $result['error_code'] ?? 'tool_execution_failed'];

            if (($result['error_code'] ?? null) === 'approval_required') {
                $shape['approval_required'] = true;
                $shape['approval_id'] = $result['approval_id'] ?? null;
            }

            return $shape;
        }

        $data = $result['data'] ?? [];

        // Legacy read tools returned the payload at the top level.
        return array_merge(['ok' => true], $data);
    }

    // ------------------------------------------------------------------
    // READ TOOLS
    // ------------------------------------------------------------------

    protected function getCustomer(Tenant $tenant, array $args): array
    {
        $userId = (int) ($args['user_id'] ?? 0);
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'user_id required'];
        }

        $user = User::where('tenant_id', $tenant->id)->find($userId);
        if (!$user) {
            return ['ok' => true, 'customer' => null]; // Tenant-isolated: missing stays missing.
        }

        return ['ok' => true, 'customer' => [
            'id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'email' => $user->email,
        ]];
    }

    protected function getCustomerHistory(Tenant $tenant, array $args): array
    {
        $userId = (int) ($args['user_id'] ?? 0);
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'user_id required'];
        }

        $orders = DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['id', 'status', 'total_amount', 'created_at']);

        return ['ok' => true, 'orders' => $orders->map(fn ($o) => [
            'id' => $o->id,
            'status' => $o->status,
            'total' => (float) $o->total_amount,
            'date' => $o->created_at,
        ])->all()];
    }

    protected function getCustomerPreferences(Tenant $tenant, array $args): array
    {
        $profile = \App\Models\AI\CustomerProfile::forTenant($tenant->id)
            ->where('user_id', (int) ($args['user_id'] ?? 0))
            ->first();

        return ['ok' => true, 'preferences' => $profile?->preferences ?? [], 'tier' => $profile?->tier ?? 'standard'];
    }

    protected function updateCustomerInsights(Tenant $tenant, array $args): array
    {
        $service = app(CustomerIntelligenceService::class);
        $profile = $service->buildProfile($tenant, (int) ($args['user_id'] ?? 0));

        return ['ok' => $profile !== null, 'profile_id' => $profile?->id];
    }

    protected function getProduct(Tenant $tenant, array $args): array
    {
        $product = Product::forTenant($tenant->id)->find((int) ($args['product_id'] ?? 0));

        if (!$product) {
            return ['ok' => true, 'product' => null];
        }

        return ['ok' => true, 'product' => [
            'id' => $product->id,
            'name' => $product->name,
            'price' => (float) $product->price,
            'stock' => (int) $product->stock,
            'in_stock' => (bool) $product->in_stock,
            'category' => $product->category,
            'url' => rtrim($tenant->domain ?: config('app.url'), '/').'/p/'.$product->slug,
        ]];
    }

    protected function searchProducts(Tenant $tenant, array $args): array
    {
        $query = trim((string) ($args['query'] ?? ''));
        if ($query === '') {
            return ['ok' => false, 'error' => 'query required'];
        }

        $products = Product::forTenant($tenant->id)
            ->active()
            ->where(fn ($q) => $q->where('name', 'like', "%{$query}%")
                ->orWhere('sku', 'like', "%{$query}%")
                ->orWhere('category', 'like', "%{$query}%"))
            ->limit((int) ($args['limit'] ?? 10))
            ->get();

        return ['ok' => true, 'products' => $products->map(fn (Product $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'price' => (float) $p->price,
            'stock' => (int) $p->stock,
            'url' => rtrim($tenant->domain ?: config('app.url'), '/').'/p/'.$p->slug,
        ])->all()];
    }

    protected function getInventory(Tenant $tenant, array $args): array
    {
        if (!empty($args['product_id'])) {
            $product = Product::forTenant($tenant->id)->find((int) $args['product_id']);

            return ['ok' => true, 'inventory' => $product ? [
                'product_id' => $product->id,
                'quantity' => (int) $product->stock,
                'min_stock' => (int) $product->min_stock,
                'in_stock' => (bool) $product->in_stock,
            ] : null];
        }

        $lowStock = Product::forTenant($tenant->id)
            ->active()
            ->lowStock((int) ($args['threshold'] ?? 10))
            ->get(['id', 'name', 'stock', 'min_stock']);

        return ['ok' => true, 'low_stock' => $lowStock->all()];
    }

    protected function getOrder(Tenant $tenant, array $args): array
    {
        $order = DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('id', (int) ($args['order_id'] ?? 0))
            ->first();

        if (!$order) {
            return ['ok' => true, 'order' => null];
        }

        $items = DB::table('order_items')->where('tenant_id', $tenant->id)->where('order_id', $order->id)->get();

        return ['ok' => true, 'order' => [
            'id' => $order->id,
            'user_id' => $order->user_id,
            'status' => $order->status,
            'total' => (float) $order->total_amount,
            'items' => $items->map(fn ($i) => ['product_id' => $i->product_id, 'qty' => $i->quantity])->all(),
        ]];
    }

    protected function getCart(Tenant $tenant, array $args): array
    {
        $cartId = (int) ($args['cart_id'] ?? 0);
        if ($cartId <= 0) {
            return ['ok' => false, 'error' => 'cart_id required'];
        }

        $cart = DB::table('carts')->where('tenant_id', $tenant->id)->find($cartId);
        if (!$cart) {
            return ['ok' => true, 'cart' => null];
        }

        $items = DB::table('cart_items')->where('cart_id', $cart->id)->get();

        return ['ok' => true, 'cart' => [
            'id' => $cart->id,
            'user_id' => $cart->user_id ?? null,
            'items' => $items->map(fn ($i) => [
                'product_id' => $i->product_id,
                'qty' => $i->quantity ?? 1,
            ])->all(),
        ]];
    }

    // ------------------------------------------------------------------
    // WRITE TOOLS
    // ------------------------------------------------------------------

    protected function createRecommendation(Tenant $tenant, string $workerType, array $args): array
    {
        $opportunities = app(GrowthOpportunityService::class);

        $record = $opportunities->record($tenant, [
            'type' => $args['type'] ?? "{$workerType}_recommendation",
            'title' => $args['title'] ?? 'Product recommendation',
            'description' => $args['description'] ?? '',
            'reason' => $args['reason'] ?? '',
            'confidence' => (float) ($args['confidence'] ?? 0.5),
            'priority' => (int) ($args['priority'] ?? 3),
            'recommended_action' => ['action' => 'show_recommendation', 'products' => $args['products'] ?? []],
            'target' => [
                'user_id' => isset($args['user_id']) ? (int) $args['user_id'] : null,
                'product_id' => isset($args['product_id']) ? (int) $args['product_id'] : null,
            ],
        ]);

        return ['ok' => $record !== null, 'opportunity_id' => $record?->id];
    }

    protected function createReferral(Tenant $tenant, array $args): array
    {
        $referrerId = (int) ($args['referrer_id'] ?? 0);
        if ($referrerId <= 0 || !User::where('tenant_id', $tenant->id)->whereKey($referrerId)->exists()) {
            return ['ok' => false, 'error' => 'valid referrer_id required'];
        }

        $referral = \App\Models\Referral::create([
            'tenant_id' => $tenant->id,
            'referrer_id' => $referrerId,
            'status' => \App\Models\Referral::STATUS_INVITED,
        ]);

        $referral->update(['referral_link' => rtrim(config('app.url'), '/').'/r/'.$referral->referral_code]);

        return ['ok' => true, 'referral_code' => $referral->referral_code, 'referral_link' => $referral->referral_link];
    }

    protected function recordFeedback(Tenant $tenant, array $args): array
    {
        DB::table('ai_learning_records')->insert([
            'uid' => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id' => $tenant->id,
            'event_type' => 'feedback',
            'event_data' => json_encode($args),
            'action_type' => $args['sentiment'] ?? 'neutral',
            'outcome_score_before' => '0',
            'outcome_score_after' => '0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['ok' => true];
    }

    protected function requestHumanHandoff(Tenant $tenant, string $workerType, array $args): array
    {
        app(GrowthOpportunityService::class)->record($tenant, [
            'type' => 'human_handoff_required',
            'title' => $args['title'] ?? 'AI requests human help',
            'description' => $args['description'] ?? '',
            'reason' => $args['reason'] ?? 'Worker could not resolve autonomously.',
            'priority' => 1,
            'confidence' => 1.0,
            'recommended_action' => ['action' => 'review_and_respond', 'channel' => 'command_center'],
            'target' => ['user_id' => isset($args['user_id']) ? (int) $args['user_id'] : null],
        ]);

        return ['ok' => true];
    }

    protected function createOwnerAlert(Tenant $tenant, string $workerType, array $args): array
    {
        $record = app(GrowthOpportunityService::class)->record($tenant, [
            'type' => $args['alert_type'] ?? "{$workerType}_alert",
            'title' => $args['title'] ?? 'Owner alert',
            'description' => $args['description'] ?? '',
            'reason' => $args['reason'] ?? '',
            'priority' => (int) ($args['priority'] ?? 2),
            'confidence' => (float) ($args['confidence'] ?? 0.8),
            'recommended_action' => ['action' => $args['action'] ?? 'review'],
            'target' => [],
        ]);

        return ['ok' => $record !== null, 'alert_id' => $record?->id];
    }

    protected function audit(Tenant $tenant, string $workerType, string $tool, array $args, string $status): void
    {
        try {
            DB::table('ai_worker_runs')->insert([
                'uid' => (string) \Illuminate\Support\Str::uuid(),
                'tenant_id' => $tenant->id,
                'worker' => $workerType,
                'task' => "tool:{$tool}",
                'input_reference' => json_encode(array_intersect_key($args, array_flip(['user_id', 'product_id', 'order_id', 'cart_id']))),
                'result_status' => $status === 'denied' ? 'denied' : ($status === 'ok' ? 'success' : 'failed'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable) {
            // Audit must never break worker execution.
        }
    }
}