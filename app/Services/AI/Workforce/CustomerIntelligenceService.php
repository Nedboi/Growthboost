<?php

namespace App\Services\AI\Workforce;

use App\Models\AI\CustomerProfile;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * CustomerIntelligenceService
 *
 * Builds and maintains Customer 360 per tenant.
 *
 * Data classification (never mix them up):
 *   FACT                     — observed from orders / POS / website events
 *   CUSTOMER_STATED_PREFERENCE — explicitly told by the customer
 *   INFERENCE                — derived pattern with a confidence score
 *   PREDICTION               — forward-looking estimate, never stored as fact
 *
 * All queries are tenant-scoped. Weak inferences are never promoted to facts.
 */
class CustomerIntelligenceService
{
    /** Minimum orders before we infer a reorder interval. */
    protected int $minOrdersForInterval = 2;

    /**
     * Build or refresh the Customer 360 profile for one customer.
     */
    public function buildProfile(Tenant $tenant, int $userId): ?CustomerProfile
    {
        $user = User::where('tenant_id', $tenant->id)->find($userId);

        if (!$user) {
            return null; // Never leak across tenants: missing => null.
        }

        // ---- FACTS: purchase history -------------------------------------
        $orders = DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $userId)
            ->orderBy('created_at')
            ->get();

        $completedOrders = $orders->whereIn('status', ['completed', 'delivered']);

        $orderItems = DB::table('order_items')
            ->join('products', function ($join) use ($tenant) {
                $join->on('order_items.product_id', '=', 'products.id')
                    ->where('products.tenant_id', $tenant->id);
            })
            ->where('order_items.tenant_id', $tenant->id)
            ->whereIn('order_items.order_id', $completedOrders->pluck('id'))
            ->select(
                'order_items.product_id',
                'order_items.quantity',
                'order_items.unit_price',
                'products.name as product_name',
                'products.category',
                'products.subcategory',
                'products.brand',
                'products.variants',
                'products.tags'
            )
            ->get();

        $productCounts = $orderItems->groupBy('product_id')
            ->map(fn ($rows) => [
                'name' => $rows->first()->product_name,
                'times_purchased' => $rows->sum('quantity') ?: $rows->count(),
            ])
            ->sortByDesc('times_purchased');

        $categoryCounts = $orderItems->groupBy('category')
            ->map->count()
            ->sortDesc();

        $lifetimeValue = (float) $completedOrders->sum('total_amount');
        $orderCount = $completedOrders->count();
        $aov = $orderCount > 0 ? round($lifetimeValue / $orderCount, 2) : 0.0;

        // ---- PREDICTION: reorder interval ---------------------------------
        $avgIntervalDays = null;
        if ($orderCount >= $this->minOrdersForInterval) {
            $timestamps = $completedOrders->pluck('created_at')->map(fn ($d) => \Illuminate\Support\Carbon::parse($d));
            $gaps = [];
            for ($i = 1; $i < $timestamps->count(); $i++) {
                $gaps[] = $timestamps[$i - 1]->diffInDays($timestamps[$i]);
            }
            $gaps = array_filter($gaps, fn ($g) => $g > 0 && $g <= 365);
            if (!empty($gaps)) {
                $avgIntervalDays = (int) round(array_sum($gaps) / count($gaps));
            }
        }

        $lastOrderAt = $completedOrders->max('created_at');
        $daysSinceLastOrder = $lastOrderAt ? (int) now()->diffInDays(\Illuminate\Support\Carbon::parse($lastOrderAt)) : null;

        $churnRisk = $this->estimateChurnRisk($avgIntervalDays, $daysSinceLastOrder, $orderCount);

        // ---- INFERENCE: preferences with confidence ------------------------
        $preferences = $this->inferPreferences($orderItems, $profile = CustomerProfile::forTenant($tenant->id)->where('user_id', $userId)->first());

        // ---- VIP detection (configurable tenant rules) ----------------------
        $tier = $this->evaluateTier($tenant, $lifetimeValue, $orderCount, $daysSinceLastOrder);

        return CustomerProfile::updateOrCreate(
            ['tenant_id' => $tenant->id, 'user_id' => $userId],
            [
                'facts' => [
                    'total_orders' => $orderCount,
                    'average_order_value' => $aov,
                    'favourite_products' => $productCounts->take(5)->values()->all(),
                    'favourite_categories' => $categoryCounts->take(5)->toArray(),
                    'data_sources' => ['pos', 'website'],
                    'updated_from' => 'customer_intelligence_worker',
                ],
                'preferences' => $preferences,
                'predictions' => [
                    'reorder_interval_days' => $avgIntervalDays,
                    'churn_risk' => $churnRisk,
                    'confidence_note' => 'Predictions are estimates, not facts.',
                ],
                'lifetime_value' => $lifetimeValue,
                'order_count' => $orderCount,
                'avg_order_interval_days' => $avgIntervalDays,
                'last_order_at' => $lastOrderAt ? \Illuminate\Support\Carbon::parse($lastOrderAt) : null,
                'tier' => $tier,
            ]
        );
    }

    /**
     * Infer size/colour/style/category preferences from purchased variants.
     * Confidence scales with sample size; stated preferences always win.
     */
    protected function inferPreferences($orderItems, ?CustomerProfile $existing): array
    {
        $sizes = [];
        $colors = [];
        $styles = [];

        foreach ($orderItems as $item) {
            $variants = json_decode($item->variants ?? '[]', true) ?: [];
            foreach ($variants as $variant) {
                $size = $variant['size'] ?? $variant['Size'] ?? null;
                $color = $variant['color'] ?? $variant['colour'] ?? $variant['Color'] ?? null;
                if ($size !== null) {
                    $sizes[strtoupper((string) $size)] = ($sizes[strtoupper((string) $size)] ?? 0) + 1;
                }
                if ($color !== null) {
                    $colors[ucwords(strtolower((string) $color))] = ($colors[ucwords(strtolower((string) $color))] ?? 0) + 1;
                }
            }

            foreach ((array) ($item->tags ? json_decode($item->tags, true) : []) as $tag) {
                $styles[strtolower((string) $tag)] = ($styles[strtolower((string) $tag)] ?? 0) + 1;
            }
        }

        arsort($sizes);
        arsort($colors);
        arsort($styles);

        $sampleCount = max(1, $orderItems->count());
        $confidenceFor = fn (int $occurrences) => round(min(0.95, $occurrences / max(3, $sampleCount)), 2);

        $preferences = [];

        if (!empty($sizes)) {
            $topSize = array_key_first($sizes);
            $preferences['preferred_size'] = [
                'value' => $topSize,
                'type' => 'inference',
                'confidence' => $confidenceFor($sizes[$topSize]),
            ];
        }

        if (!empty($colors)) {
            $topColor = array_key_first($colors);
            $preferences['preferred_colour'] = [
                'value' => $topColor,
                'type' => 'inference',
                'confidence' => $confidenceFor($colors[$topColor]),
            ];
        }

        if (!empty($styles)) {
            $topStyle = array_key_first($styles);
            $preferences['preferred_style'] = [
                'value' => $topStyle,
                'type' => 'inference',
                'confidence' => $confidenceFor($styles[$topStyle]),
            ];
        }

        // Stated preferences from prior memory always override inference.
        if ($existing && !empty($existing->preferences)) {
            foreach ($existing->preferences as $key => $pref) {
                if (($pref['type'] ?? '') === 'stated') {
                    $preferences[$key] = $pref;
                }
            }
        }

        return $preferences;
    }

    /**
     * Churn risk heuristic: how overdue is this customer vs their own rhythm?
     */
    protected function estimateChurnRisk(?int $intervalDays, ?int $daysSince, int $orderCount): string
    {
        if (!$intervalDays || $daysSince === null || $orderCount === 0) {
            return 'unknown';
        }

        $ratio = $daysSince / $intervalDays;

        return match (true) {
            $ratio >= 3 => 'high',
            $ratio >= 2 => 'elevated',
            $ratio >= 1 => 'moderate',
            default => 'low',
        };
    }

    /**
     * VIP evaluation with tenant-configurable rules (never hard-coded globally).
     * Rules live in tenant settings under ai.vip_rules:
     *   { min_lifetime_spend, min_orders, max_days_since_last_order }
     */
    public function evaluateTier(Tenant $tenant, float $lifetimeValue, int $orderCount, ?int $daysSinceLastOrder): string
    {
        $rules = data_get($tenant->settings, 'ai.vip_rules');

        if (!is_array($rules)) {
            // Sensible defaults scaled to the tenant's own order values.
            $tenantAov = (float) DB::table('orders')
                ->where('tenant_id', $tenant->id)
                ->whereIn('status', ['completed', 'delivered'])
                ->avg('total_amount');

            $rules = [
                'min_lifetime_spend' => max(50000, $tenantAov * 10),
                'min_orders' => 5,
                'max_days_since_last_order' => 90,
            ];
        }

        $qualifies =
            $lifetimeValue >= (float) ($rules['min_lifetime_spend'] ?? PHP_FLOAT_MAX)
            && $orderCount >= (int) ($rules['min_orders'] ?? PHP_INT_MAX)
            && ($daysSinceLastOrder === null || $daysSinceLastOrder <= (int) ($rules['max_days_since_last_order'] ?? 90));

        return $qualifies ? CustomerProfile::TIER_VIP : CustomerProfile::TIER_STANDARD;
    }

    /**
     * Customers whose history matches a product (bought before, or preference
     * match). Used by back-in-stock / new-arrival workers.
     */
    public function findCustomersMatchingProduct(Tenant $tenant, Product $product, int $limit = 50): array
    {
        // 1. Customers who previously bought this exact product.
        $previousBuyers = DB::table('order_items')
            ->join('orders', function ($join) use ($tenant) {
                $join->on('order_items.order_id', '=', 'orders.id')
                    ->where('orders.tenant_id', $tenant->id);
            })
            ->where('order_items.tenant_id', $tenant->id)
            ->where('order_items.product_id', $product->id)
            ->distinct()
            ->pluck('orders.user_id');

        // 2. Customers whose preferred category matches.
        $categoryLovers = CustomerProfile::forTenant($tenant->id)
            ->where(function ($q) use ($product) {
                $q->whereJsonContains('facts->favourite_categories', [$product->category])
                  ->orWhereRaw("JSON_SEARCH(facts, 'one', ?, NULL, '$.favourite_categories**.key') IS NOT NULL", [$product->category]);
            })
            ->when(!empty($product->category), fn ($q) => $q)
            ->limit($limit)
            ->pluck('user_id');

        return $previousBuyers
            ->merge($categoryLovers)
            ->unique()
            ->filter() // drop nulls
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * Customers approaching their normal reorder window (not yet overdue).
     */
    public function findReorderDueCustomers(Tenant $tenant, int $limit = 100): array
    {
        return CustomerProfile::forTenant($tenant->id)
            ->whereNotNull('avg_order_interval_days')
            ->whereNotNull('last_order_at')
            ->where('marketing_opt_in', true)
            ->where('order_count', '>=', $this->minOrdersForInterval)
            ->get()
            ->filter(function (CustomerProfile $profile) {
                $daysSince = $profile->daysSinceLastOrder();
                $interval = $profile->avg_order_interval_days;

                return $daysSince !== null
                    && $interval !== null
                    && $daysSince >= $interval          // due
                    && $daysSince <= $interval * 2;      // but not long gone
            })
            ->sortByDesc(fn (CustomerProfile $p) => $p->lifetime_value)
            ->take($limit)
            ->map(fn (CustomerProfile $p) => [
                'user_id' => $p->user_id,
                'days_overdue' => $p->daysSinceLastOrder() - $p->avg_order_interval_days,
                'interval_days' => $p->avg_order_interval_days,
                'lifetime_value' => (float) $p->lifetime_value,
                'favourite_products' => data_get($p->facts, 'favourite_products', []),
            ])
            ->values()
            ->all();
    }

    /**
     * Inactive customers: no order for 2x their normal interval (or 60 days).
     */
    public function findInactiveCustomers(Tenant $tenant, int $limit = 100): array
    {
        return CustomerProfile::forTenant($tenant->id)
            ->where('marketing_opt_in', true)
            ->whereNotNull('last_order_at')
            ->get()
            ->filter(function (CustomerProfile $profile) {
                $daysSince = $profile->daysSinceLastOrder();
                if ($daysSince === null) {
                    return false;
                }

                $threshold = ($profile->avg_order_interval_days ?: 30) * 2;

                return $daysSince >= max(60, $threshold);
            })
            ->sortByDesc(fn (CustomerProfile $p) => $p->lifetime_value)
            ->take($limit)
            ->map(fn (CustomerProfile $p) => [
                'user_id' => $p->user_id,
                'days_inactive' => $p->daysSinceLastOrder(),
                'lifetime_value' => (float) $p->lifetime_value,
                'favourite_products' => data_get($p->facts, 'favourite_products', []),
            ])
            ->values()
            ->all();
    }

    public function recordContact(CustomerProfile|int $profileOrUserId, Tenant $tenant): void
    {
        $profile = $profileOrUserId instanceof CustomerProfile
            ? $profileOrUserId
            : CustomerProfile::forTenant($tenant->id)->where('user_id', $profileOrUserId)->first();

        $profile?->update(['last_contacted_at' => now()]);
    }

    public function recordEngagement(int $tenantId, int $userId): void
    {
        CustomerProfile::forTenant($tenantId)
            ->where('user_id', $userId)
            ->update(['last_engaged_at' => now()]);
    }
}