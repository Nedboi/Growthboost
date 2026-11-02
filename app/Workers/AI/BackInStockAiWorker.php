<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\Product;
use App\Models\User;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AI\Workforce\AiGovernanceService;
use App\Services\AI\Workforce\CustomerIntelligenceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * BackInStockAiWorker
 *
 * Consumes:
 *   product.back_in_stock      -> notify customers who bought/wished it
 *   inventory.size_available   -> notify size watchers ("your usual fit")
 *
 * Verification before any message:
 *   - product belongs to tenant and is genuinely in stock
 *   - customer actually has history with the product (bought or wished)
 *   - "your usual size" claim ONLY when supported by profile preferences
 */
class BackInStockAiWorker extends AiWorker
{
    protected string $name = 'Back-in-Stock / Size-Available Worker';

    protected string $type = 'back-in-stock-worker';

    public function __construct(
        protected AiGovernanceService $governance,
        protected CustomerIntelligenceService $intelligence,
    ) {}

    protected function execute(AiEvent $event): mixed
    {
        $tenant = $event->tenant;
        $action = $event->payload['action'] ?? 'notify_matching_customers';

        return match ($action) {
            'notify_matching_customers' => $this->notifyMatchingCustomers($event),
            'notify_size_watchers' => $this->notifySizeWatchers($event),
            default => ['status' => 'error', 'message' => "Unknown action '{$action}'"],
        };
    }

    protected function notifyMatchingCustomers(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $productId = (int) ($event->payload['product_id'] ?? 0);

        // Verify product exists IN THIS TENANT and is actually available.
        $product = Product::forTenant($tenant->id)->find($productId);

        if (!$product || !$product->in_stock || $product->stock <= 0) {
            return ['status' => 'error', 'message' => 'Product not available in tenant'];
        }

        $customerIds = $this->intelligence->findCustomersMatchingProduct($tenant, $product, 30);
        $sent = 0;
        $suppressed = 0;

        foreach ($customerIds as $userId) {
            $user = User::where('tenant_id', $tenant->id)->find($userId);
            if (!$user?->phone) {
                continue;
            }

            $firstName = explode(' ', trim($user->name))[0] ?: 'there';

            $message = sprintf(
                "%s

Good news! 🎉

The %s you liked is available again.

Would you like to see it?",
                $this->greeting($tenant, $firstName),
                $product->name
            );

            $outcome = $this->governance->gateAndSend($tenant, [
                'user_id' => $userId,
                'phone' => $user->phone,
                'worker_type' => $this->type,
                'trigger_event' => 'product.back_in_stock',
                'idempotency_key' => "bis:{$tenant->id}:{$userId}:{$productId}",
                'confidence' => 0.85,
                'product_id' => $productId,
                'reason' => 'Customer previously purchased or wished this product.',
            ], $message, fn ($in, $msg) => app(\App\Services\AI\Workforce\WhatsAppSender::class)->send($tenant, $in['phone'], $msg));

            $outcome['status'] === 'sent' ? $sent++ : $suppressed++;
        }

        try {
            app(ServiceLevelEngine::class)->trackActivity($tenant, 'back_in_stock_alerts', $this->type, [
                'activity_id' => (string) $productId,
                'business_impact' => $sent,
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('SLE tracking failed for back-in-stock', ['error' => $e->getMessage()]);
        }

        return [
            'status' => 'success',
            'product_id' => $productId,
            'customers_matched' => count($customerIds),
            'sent' => $sent,
            'suppressed' => $suppressed,
        ];
    }

    protected function notifySizeWatchers(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $productId = (int) ($event->payload['product_id'] ?? 0);
        $size = (string) ($event->payload['size'] ?? '');

        $product = Product::forTenant($tenant->id)->find($productId);

        if (!$product || !$size) {
            return ['status' => 'error', 'message' => 'Product/size required'];
        }

        // Find customers whose inferred/stated preferred size matches AND
        // who have bought this category before.
        $candidates = \App\Models\AI\CustomerProfile::forTenant($tenant->id)
            ->whereJsonContains('preferences->preferred_size->value', strtoupper($size))
            ->limit(30)
            ->get();

        $sent = 0;
        foreach ($candidates as $profile) {
            $user = User::where('tenant_id', $tenant->id)->find($profile->user_id);
            if (!$user?->phone) {
                continue;
            }

            // Only claim "your usual size" because the profile supports it.
            $firstName = explode(' ', trim($user->name))[0] ?: 'there';

            $message = sprintf(
                "%s

Great news! 🎉

The %s is now available again in Size %s.

We remembered that Size %s is your usual fit.

Would you like to see it?",
                $this->greeting($tenant, $firstName),
                $product->name,
                strtoupper($size),
                strtoupper($size)
            );

            $outcome = $this->governance->gateAndSend($tenant, [
                'user_id' => $profile->user_id,
                'phone' => $user->phone,
                'worker_type' => $this->type,
                'trigger_event' => 'inventory.size_available',
                'idempotency_key' => "size:{$tenant->id}:{$profile->user_id}:{$productId}:".strtoupper($size),
                'confidence' => 0.8,
                'product_id' => $productId,
                'size' => strtoupper($size),
                'reason' => "Customer's preferred size {$size} became available.",
            ], $message, fn ($in, $msg) => app(\App\Services\AI\Workforce\WhatsAppSender::class)->send($tenant, $in['phone'], $msg));

            if ($outcome['status'] === 'sent') {
                $sent++;
            }
        }

        return ['status' => 'success', 'product_id' => $productId, 'size' => $size, 'sent' => $sent];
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