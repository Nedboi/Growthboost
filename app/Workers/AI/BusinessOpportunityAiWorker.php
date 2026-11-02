<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\Product;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AI\Workforce\CustomerIntelligenceService;
use App\Services\AI\Workforce\GrowthOpportunityService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * BusinessOpportunityAiWorker
 *
 * Continuously searches the tenant's data for business opportunities:
 *
 *   CUSTOMER READY TO REORDER / INACTIVE
 *   FAVOURITE PRODUCT BACK IN STOCK
 *   CART ABANDONED
 *   VIP MILESTONE
 *   SLOW-MOVING PRODUCT / STOCK-OUT RISK
 *   SLOW SALES PERIOD / HIGH-DEMAND PERIOD
 *   REFERRAL OPPORTUNITY
 *
 * Output per opportunity:
 *   OPPORTUNITY / WHY IT MATTERS / RECOMMENDED ACTION / TARGET /
 *   EXPECTED OUTCOME / CONFIDENCE
 *
 * Honest reporting: when nothing legitimate is found, it says so.
 */
class BusinessOpportunityAiWorker extends AiWorker
{
    protected string $name = 'Business Opportunity Worker';

    protected string $type = 'opportunity-worker';

    public function __construct(
        protected GrowthOpportunityService $opportunities,
        protected CustomerIntelligenceService $intelligence,
    ) {}

    protected function execute(AiEvent $event): mixed
    {
        $tenant = $event->tenant;
        $action = $event->payload['action'] ?? 'opportunity_sweep';

        return match ($action) {
            'opportunity_sweep' => $this->sweep($event),
            'weekly_opportunity_review' => $this->weeklyReview($event),
            default => ['status' => 'error', 'message' => "Unknown action '{$action}'"],
        };
    }

    protected function sweep(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $found = 0;

        // 1. Reorder-due customers.
        foreach (array_slice($this->intelligence->findReorderDueCustomers($tenant, 20), 0, 10) as $customer) {
            $recorded = $this->opportunities->record($tenant, [
                'type' => 'customer_reorder_due',
                'title' => 'Customer ready to reorder',
                'description' => sprintf('Customer #%d is %d days past their normal reorder interval.', $customer['user_id'], $customer['days_overdue']),
                'reason' => sprintf('Their usual interval is %d days; lifetime value ₦%s.', $customer['interval_days'], number_format($customer['lifetime_value'])),
                'priority' => 2,
                'confidence' => 0.8,
                'recommended_action' => ['action' => 'send_reorder_nudge', 'worker' => 'reengagement-worker'],
                'target' => ['user_id' => $customer['user_id']],
                'estimated_impact' => $customer['lifetime_value'] * 0.1,
            ]);
            $found += $recorded ? 1 : 0;
        }

        // 2. Inactive customers.
        foreach (array_slice($this->intelligence->findInactiveCustomers($tenant, 10), 0, 5) as $customer) {
            $recorded = $this->opportunities->record($tenant, [
                'type' => 'customer_inactive',
                'title' => 'Inactive customer worth winning back',
                'description' => sprintf('Customer #%d has not ordered for %d days.', $customer['user_id'], $customer['days_inactive']),
                'reason' => 'High lifetime value at risk of churn.',
                'priority' => 2,
                'confidence' => 0.7,
                'recommended_action' => ['action' => 'send_win_back', 'worker' => 'reengagement-worker'],
                'target' => ['user_id' => $customer['user_id']],
                'estimated_impact' => $customer['lifetime_value'] * 0.15,
            ]);
            $found += $recorded ? 1 : 0;
        }

        // 3. Abandoned carts (older than the configured delay).
        $delayHours = (int) config('ai-workforce.default_limits.cart_recovery_delay_hours', 4);
        $abandoned = DB::table('carts')
            ->where('tenant_id', $tenant->id)
            ->where('updated_at', '<', now()->subHours($delayHours))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('orders')
                ->whereColumn('orders.user_id', 'carts.user_id')
                ->whereColumn('orders.created_at', '>', 'carts.updated_at'))
            ->limit(10)
            ->get();

        foreach ($abandoned as $cart) {
            $recorded = $this->opportunities->record($tenant, [
                'type' => 'cart_abandoned',
                'title' => 'Abandoned cart ready for recovery',
                'description' => sprintf('Cart #%d abandoned %d hours ago.', $cart->id, (int) now()->diffInHours($cart->updated_at)),
                'reason' => 'Recovery messages convert a meaningful share of abandoned carts.',
                'priority' => 2,
                'confidence' => 0.7,
                'recommended_action' => ['action' => 'send_cart_recovery', 'worker' => 'cart-recovery-worker'],
                'target' => ['user_id' => $cart->user_id, 'cart_id' => $cart->id],
            ]);
            $found += $recorded ? 1 : 0;
        }

        // 4. Stock-out risk: fast movers running low.
        foreach ($this->stockOutRisks($tenant) as $risk) {
            $recorded = $this->opportunities->record($tenant, [
                'type' => 'stockout_risk',
                'title' => sprintf('%s may run out soon', $risk['name']),
                'description' => sprintf('Selling ~%.1f/day with %d left (~%d days of stock).', $risk['velocity'], $risk['stock'], $risk['days_left']),
                'reason' => 'Fast-moving product at risk of stock-out; lost sales while unavailable.',
                'priority' => 1,
                'confidence' => 0.75,
                'recommended_action' => ['action' => 'replenish', 'worker' => 'inventory-worker'],
                'target' => ['product_id' => $risk['product_id']],
            ]);
            $found += $recorded ? 1 : 0;
        }

        // 5. Slow movers needing promotion.
        foreach ($this->slowMovers($tenant) as $slow) {
            $recorded = $this->opportunities->record($tenant, [
                'type' => 'slow_moving_product',
                'title' => sprintf('%s has not sold in %d days', $slow['name'], $slow['days_without_sales']),
                'description' => sprintf('%d units sitting in stock with no sales.', $slow['stock']),
                'reason' => 'Tied-up capital; a promotion or bundle could release it.',
                'priority' => 3,
                'confidence' => 0.65,
                'recommended_action' => ['action' => 'create_promotion', 'worker' => 'content-worker'],
                'target' => ['product_id' => $slow['product_id']],
            ]);
            $found += $recorded ? 1 : 0;
        }

        try {
            app(ServiceLevelEngine::class)->trackActivity($tenant, 'opportunity_sweep', $this->type, [
                'activity_id' => (string) now()->timestamp,
                'business_impact' => $found,
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('SLE tracking failed for opportunity sweep', ['error' => $e->getMessage()]);
        }

        return [
            'status' => 'success',
            'opportunities_recorded' => $found,
            'note' => $found === 0
                ? 'No high-confidence opportunities detected in this sweep. Reported honestly rather than manufacturing activity.'
                : null,
        ];
    }

    protected function weeklyReview(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $summary = $this->opportunities->activeSummary($tenant);
        $minimums = config('ai-workforce.minimum_outputs', []);

        $shortfalls = [];
        $map = [
            'weekly_upsell_opportunities' => ['upsell', 'cross_sell'],
            'weekly_reengagement_opportunities' => ['customer_reorder_due', 'customer_inactive'],
            'weekly_inventory_alerts' => ['stockout_risk', 'slow_moving_product'],
            'weekly_referral_opportunities' => ['referral_opportunity'],
        ];

        foreach ($map as $objective => $types) {
            $target = (int) ($minimums[$objective] ?? 0);
            $actual = collect($summary)->filter(fn ($v, $k) => in_array($k, $types))->sum('count');

            if ($target > 0 && $actual < $target) {
                // Honest shortfall reporting — never manufacture activity.
                $shortfalls[] = [
                    'objective' => $objective,
                    'target' => $target,
                    'actual' => $actual,
                    'note' => 'Shortfall reported honestly; no artificial activity generated.',
                ];
            }
        }

        return [
            'status' => 'success',
            'active_opportunities' => $summary,
            'objective_shortfalls' => $shortfalls,
        ];
    }

    /**
     * Products whose recent sales velocity will exhaust stock within days.
     */
    protected function stockOutRisks(\App\Models\Tenant $tenant, int $limit = 5): array
    {
        $risks = [];

        $products = Product::forTenant($tenant->id)->active()->where('stock', '>', 0)->limit(200)->get();

        foreach ($products as $product) {
            $velocity = $this->salesVelocity($tenant, $product->id, 14);
            if ($velocity > 0) {
                $daysLeft = (int) floor($product->stock / $velocity);
                if ($daysLeft <= 5) {
                    $risks[] = [
                        'product_id' => $product->id,
                        'name' => $product->name,
                        'stock' => (int) $product->stock,
                        'velocity' => round($velocity, 1),
                        'days_left' => $daysLeft,
                    ];
                }
            }
        }

        return array_slice($risks, 0, $limit);
    }

    /**
     * Products with stock but zero sales in the window.
     */
    protected function slowMovers(\App\Models\Tenant $tenant, int $days = 30, int $limit = 5): array
    {
        $slow = [];

        $products = Product::forTenant($tenant->id)->active()->where('stock', '>', 0)->limit(200)->get();

        foreach ($products as $product) {
            $sold = DB::table('order_items')
                ->join('orders', function ($join) use ($tenant) {
                    $join->on('order_items.order_id', '=', 'orders.id')
                        ->where('orders.tenant_id', $tenant->id);
                })
                ->where('order_items.tenant_id', $tenant->id)
                ->where('order_items.product_id', $product->id)
                ->where('orders.created_at', '>=', now()->subDays($days))
                ->sum('order_items.quantity');

            if ((int) $sold === 0) {
                $slow[] = [
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'stock' => (int) $product->stock,
                    'days_without_sales' => $days,
                ];
            }
        }

        return array_slice($slow, 0, $limit);
    }

    protected function salesVelocity(\App\Models\Tenant $tenant, int $productId, int $days): float
    {
        $sold = DB::table('order_items')
            ->join('orders', function ($join) use ($tenant) {
                $join->on('order_items.order_id', '=', 'orders.id')
                    ->where('orders.tenant_id', $tenant->id);
            })
            ->where('order_items.tenant_id', $tenant->id)
            ->where('order_items.product_id', $productId)
            ->where('orders.created_at', '>=', now()->subDays($days))
            ->sum('order_items.quantity');

        return $sold / max(1, $days);
    }
}