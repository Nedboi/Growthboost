<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\Product;
use App\Models\User;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AI\Workforce\AiGovernanceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * PriceDropAiWorker
 *
 * Consumes product.price_changed / wishlist.product_price_drop.
 *
 * Verifies before messaging:
 *   - customer actually has the product on their wishlist
 *   - product belongs to tenant and is still available
 *   - new price is genuinely lower than the old price
 */
class PriceDropAiWorker extends AiWorker
{
    protected string $name = 'Price Drop / Wishlist Worker';

    protected string $type = 'price-drop-worker';

    public function __construct(
        protected AiGovernanceService $governance,
    ) {}

    protected function execute(AiEvent $event): mixed
    {
        return $this->notifyWishlistWatchers($event);
    }

    protected function notifyWishlistWatchers(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $productId = (int) ($event->payload['product_id'] ?? 0);
        $oldPrice = (float) ($event->payload['old_price'] ?? 0);
        $newPrice = (float) ($event->payload['new_price'] ?? 0);

        // Verify the drop is real.
        if ($newPrice <= 0 || ($oldPrice > 0 && $newPrice >= $oldPrice)) {
            return ['status' => 'error', 'message' => 'Not a valid price drop'];
        }

        // Product must belong to this tenant and be purchasable.
        $product = Product::forTenant($tenant->id)->find($productId);

        if (!$product || !$product->in_stock || $product->stock <= 0) {
            return ['status' => 'error', 'message' => 'Product not available in tenant'];
        }

        // Use the authoritative current price from the DB when payload omits it.
        if ($oldPrice <= 0) {
            $oldPrice = (float) ($product->regular_price ?: $product->price);
            if ($newPrice >= $oldPrice) {
                return ['status' => 'error', 'message' => 'No actual price reduction detected'];
            }
        }

        // Customers who have this product on their wishlist (tenant-scoped).
        $watchers = DB::table('wishlists')
            ->where('tenant_id', $tenant->id)
            ->where('product_id', $productId)
            ->pluck('user_id');

        $sent = 0;
        $suppressed = 0;

        foreach ($watchers as $userId) {
            $user = User::where('tenant_id', $tenant->id)->find($userId);
            if (!$user?->phone) {
                continue;
            }

            $firstName = explode(' ', trim($user->name))[0] ?: 'there';
            $currencySymbol = $product->currency === 'NGN' ? '₦' : ($product->currency === 'USD' ? '$' : '');

            $message = sprintf(
                "%s

Great news! 🌸

The %s on your wishlist has just dropped from %s%s to %s%s.

Would you like to take a look?",
                $this->greeting($tenant, $firstName),
                $product->name,
                $currencySymbol,
                number_format($oldPrice),
                $currencySymbol,
                number_format((float) $product->price)
            );

            $outcome = $this->governance->gateAndSend($tenant, [
                'user_id' => $userId,
                'phone' => $user->phone,
                'worker_type' => $this->type,
                'trigger_event' => 'wishlist.product_price_drop',
                'idempotency_key' => "pricedrop:{$tenant->id}:{$userId}:{$productId}:".now()->format('Ymd'),
                'confidence' => 0.9,
                'product_id' => $productId,
                'old_price' => $oldPrice,
                'new_price' => (float) $product->price,
                'reason' => sprintf('Wishlist item dropped %.0f%%.', max(1, round(($oldPrice - $product->price) / max(1, $oldPrice) * 100))),
            ], $message, fn ($in, $msg) => app(\App\Services\AI\Workforce\WhatsAppSender::class)->send($tenant, $in['phone'], $msg));

            $outcome['status'] === 'sent' ? $sent++ : $suppressed++;
        }

        try {
            app(ServiceLevelEngine::class)->trackActivity($tenant, 'price_drop_alerts', $this->type, [
                'activity_id' => (string) $productId,
                'business_impact' => $sent,
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('SLE tracking failed for price-drop', ['error' => $e->getMessage()]);
        }

        return [
            'status' => 'success',
            'product_id' => $productId,
            'watchers' => $watchers->count(),
            'sent' => $sent,
            'suppressed' => $suppressed,
        ];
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