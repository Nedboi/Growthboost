<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\User;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AI\Workforce\AiGovernanceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * CartRecoveryAiWorker
 *
 * Consumes cart.abandoned. Applies the tenant-configured delay, then sends
 * ONE recovery message per cart (max attempts enforced). Never chases.
 */
class CartRecoveryAiWorker extends AiWorker
{
    protected string $name = 'Cart Recovery Worker';

    protected string $type = 'cart-recovery-worker';

    public function __construct(
        protected AiGovernanceService $governance,
    ) {}

    protected function execute(AiEvent $event): mixed
    {
        $tenant = $event->tenant;
        $cartId = (int) ($event->payload['cart_id'] ?? 0);
        $userId = (int) ($event->payload['user_id'] ?? 0);

        if ($cartId <= 0 || $userId <= 0) {
            return ['status' => 'error', 'message' => 'cart_id and user_id required'];
        }

        // Tenant-configured delay: skip if the cart is still too fresh.
        $delayHours = (int) config('ai-workforce.default_limits.cart_recovery_delay_hours', 4);
        $limits = app(\App\Services\AI\Workforce\WorkerSettingsService::class)->limitsFor($tenant, $this->type);
        $delayHours = (int) ($limits['cart_recovery_delay_hours'] ?? $delayHours);

        $cart = DB::table('carts')->where('tenant_id', $tenant->id)->find($cartId);

        if (!$cart) {
            return ['status' => 'error', 'message' => 'Cart not found in tenant'];
        }

        $abandonedAt = \Illuminate\Support\Carbon::parse($cart->updated_at ?? $cart->created_at ?? now());
        if ($abandonedAt->diffInHours(now()) < $delayHours) {
            return ['status' => 'success', 'outcome' => [
                'status' => 'deferred',
                'reason' => "Cart abandoned less than {$delayHours}h ago",
            ]];
        }

        // Max attempts: never repeatedly chase.
        $maxAttempts = (int) ($limits['max_cart_recovery_attempts'] ?? 1);
        $previousAttempts = DB::table('ai_proactive_messages')
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $userId)
            ->whereJsonContains('context->cart_id', $cartId)
            ->count();

        if ($previousAttempts >= $maxAttempts) {
            return ['status' => 'success', 'outcome' => [
                'status' => 'suppressed',
                'reason' => 'max_cart_recovery_attempts_reached',
            ]];
        }

        // Cart must still have items and not be converted to an order.
        $items = DB::table('cart_items')->where('cart_id', $cartId)->get();
        if ($items->isEmpty()) {
            return ['status' => 'success', 'outcome' => ['status' => 'suppressed', 'reason' => 'cart_empty']];
        }

        $user = User::where('tenant_id', $tenant->id)->find($userId);
        if (!$user?->phone) {
            return ['status' => 'error', 'message' => 'Customer not found or has no phone'];
        }

        $itemNames = DB::table('products')
            ->whereIn('id', $items->pluck('product_id'))
            ->where('tenant_id', $tenant->id)
            ->limit(3)
            ->pluck('name')
            ->implode(', ');

        $firstName = explode(' ', trim($user->name))[0] ?: 'there';

        $message = sprintf(
            "%s

You still have these items waiting in your cart:%s

Would you like to complete your order?",
            $this->greeting($tenant, $firstName),
            $itemNames ? "
• ".str_replace(', ', "
• ", $itemNames) : ''
        );

        $outcome = $this->governance->gateAndSend($tenant, [
            'user_id' => $userId,
            'phone' => $user->phone,
            'worker_type' => $this->type,
            'trigger_event' => 'cart.abandoned',
            'idempotency_key' => "cartrecovery:{$tenant->id}:{$userId}:{$cartId}",
            'confidence' => 0.75,
            'cart_id' => $cartId,
            'reason' => 'Abandoned cart past tenant-configured delay.',
        ], $message, fn ($in, $msg) => app(\App\Services\AI\Workforce\WhatsAppSender::class)->send($tenant, $in['phone'], $msg));

        try {
            app(ServiceLevelEngine::class)->trackActivity($tenant, 'cart_recovery', $this->type, [
                'activity_id' => (string) $cartId,
                'status' => $outcome['status'],
                'approval_required' => $outcome['status'] === 'approval_required',
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('SLE tracking failed for cart recovery', ['error' => $e->getMessage()]);
        }

        return ['status' => 'success', 'outcome' => $outcome];
    }

    protected function greeting(\App\Models\Tenant $tenant, string $name): string
    {
        $style = array_merge(
            config('ai-workforce.message_style', []),
            \App\Models\AI\WorkerSetting::where('tenant_id', $tenant->id)
                ->where('worker_type', $this->type)
                ->value('message_style') ?? []
        );

        return str_replace('{name}', $name, $style['greeting'] ?? "Hi {$name} 👋");
    }
}