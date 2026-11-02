<?php

namespace App\Workers\AI;

use App\Contracts\CommerceConnectorInterface;
use App\Events\AI\AiEvent;
use App\Models\AI\AiMemoryBank;
use App\Services\AI\ServiceLevelEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InventoryAiWorker extends AiWorker
{
    protected string $name = 'Inventory AI Worker';

    protected string $type = 'inventory-worker';

    protected ?CommerceConnectorInterface $connector = null;

    protected AiMemoryBank $memoryBank;

    public function __construct(?CommerceConnectorInterface $connector = null)
    {
        $this->connector = $connector;
        $this->memoryBank = new AiMemoryBank;
    }

    protected function execute(AiEvent $event): mixed
    {
        $action = $event->payload['action'] ?? 'monitor';

        return match ($action) {
            'monitor' => $this->monitorInventory($event),
            'alert' => $this->generateAlerts($event),
            'back-in-stock' => $this->checkBackInStock($event),
            'low-stock' => $this->checkLowStock($event),
            'dead-stock' => $this->checkDeadStock($event),
            'seasonal' => $this->checkSeasonalProducts($event),
            'optimize' => $this->optimizeInventory($event),
            'daily_inventory_scan' => $this->dailyScan($event),
            default => $this->monitorInventory($event),
        };
    }

    /**
     * ENRICHED daily scan: velocity-based stock-out risk, demand shifts and
     * dead stock from REAL order data; alerts recorded for the owner.
     */
    protected function dailyScan(AiEvent $event): array
    {
        $tenant = $event->tenant;

        $products = \App\Models\Product::forTenant($tenant->id)->active()->limit(300)->get();

        $stockoutRisks = [];
        $demandUp = [];
        $deadStock = [];

        foreach ($products as $product) {
            $velocity14 = $this->salesVelocity($tenant, $product->id, 14);
            $velocityPrev = $this->salesInWindow($tenant, $product->id, now()->subDays(28), now()->subDays(14)) / 14;

            if ($velocity14 > 0 && $product->stock > 0) {
                $daysLeft = (int) floor($product->stock / $velocity14);
                if ($daysLeft <= 5) {
                    $stockoutRisks[] = [
                        'product_id' => $product->id,
                        'name' => $product->name,
                        'stock' => (int) $product->stock,
                        'daily_velocity' => round($velocity14, 1),
                        'days_of_stock_left' => $daysLeft,
                    ];
                }
            }

            if ($velocityPrev > 0 && $velocity14 >= $velocityPrev * 1.25) {
                $demandUp[] = [
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'change_percent' => round((($velocity14 - $velocityPrev) / $velocityPrev) * 100),
                ];
            }

            if ($product->stock > 0 && $velocity14 === 0.0 && $this->salesInWindow($tenant, $product->id, now()->subDays(90), now()) === 0) {
                $deadStock[] = [
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'stock' => (int) $product->stock,
                ];
            }
        }

        // Record owner alerts through the opportunity pipeline.
        $opportunities = app(\App\Services\AI\Workforce\GrowthOpportunityService::class);

        foreach (array_slice($stockoutRisks, 0, 5) as $risk) {
            $opportunities->record($tenant, [
                'type' => 'inventory_stockout_risk',
                'title' => sprintf('%s may run out in ~%d days', $risk['name'], $risk['days_of_stock_left']),
                'description' => sprintf('Selling %.1f/day with %d units left.', $risk['daily_velocity'], $risk['stock']),
                'reason' => 'Sales velocity will exhaust current stock within days.',
                'priority' => 1,
                'confidence' => 0.8,
                'recommended_action' => ['action' => 'replenish', 'product_id' => $risk['product_id']],
                'target' => ['product_id' => $risk['product_id']],
            ]);
        }

        try {
            app(ServiceLevelEngine::class)->trackActivity($tenant, 'inventory_reviews', $this->type, [
                'activity_id' => (string) now()->format('Ymd'),
                'business_impact' => count($stockoutRisks) + count($deadStock),
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('SLE tracking failed for inventory scan', ['error' => $e->getMessage()]);
        }

        return [
            'status' => 'success',
            'products_scanned' => $products->count(),
            'stockout_risks' => $stockoutRisks,
            'demand_increases_14d' => array_slice($demandUp, 0, 5),
            'dead_stock_90d' => array_slice($deadStock, 0, 5),
        ];
    }

    protected function monitorInventory(AiEvent $event): array
    {
        // Legacy connector path removed: all inventory analysis runs on real
        // tenant data (products + order_items) via dailyScan.
        return $this->dailyScan($event);
    }

    protected function generateAlerts(AiEvent $event): array
    {
        return $this->checkLowStock($event);
    }

    protected function checkBackInStock(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $customerId = $event->payload['customer_id'] ?? null;
        $wishlist = $this->memoryBank->get('wishlist_'.$customerId, []);

        $backInStock = \App\Models\Product::forTenant($tenant->id)
            ->whereIn('id', array_map('intval', (array) $wishlist))
            ->inStock()
            ->get(['id', 'name', 'stock'])
            ->map(fn ($p) => [
                'product_id' => $p->id,
                'product_name' => $p->name,
                'quantity' => (int) $p->stock,
            ])->all();

        return [
            'status' => 'success',
            'products_back_in_stock' => $backInStock,
            'customer_id' => $customerId,
        ];
    }

    protected function checkLowStock(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $threshold = (int) ($event->payload['threshold'] ?? 10);

        $lowStock = \App\Models\Product::forTenant($tenant->id)
            ->active()
            ->lowStock($threshold)
            ->get(['id', 'name', 'stock'])
            ->map(fn ($p) => [
                'product_id' => $p->id,
                'product_name' => $p->name,
                'quantity' => (int) $p->stock,
                'threshold' => $threshold,
            ])->all();

        return [
            'status' => 'success',
            'low_stock_items' => $lowStock,
            'threshold' => $threshold,
        ];
    }

    protected function checkDeadStock(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $days = (int) ($event->payload['days'] ?? 90);

        // ENRICHED: direct tenant-scoped query instead of per-product connector calls.
        $deadStock = \App\Models\Product::forTenant($tenant->id)
            ->active()
            ->where('stock', '>', 0)
            ->whereNotExists(function ($query) use ($tenant, $days) {
                $query->select(DB::raw(1))
                    ->from('order_items')
                    ->join('orders', function ($join) use ($tenant) {
                        $join->on('order_items.order_id', '=', 'orders.id')
                            ->where('orders.tenant_id', $tenant->id);
                    })
                    ->whereColumn('order_items.product_id', 'products.id')
                    ->where('order_items.tenant_id', $tenant->id)
                    ->where('orders.created_at', '>=', now()->subDays($days));
            })
            ->get(['id', 'name', 'stock'])
            ->map(fn ($p) => [
                'product_id' => $p->id,
                'product_name' => $p->name,
                'quantity' => (int) $p->stock,
                'days_without_sales' => $days,
            ])->all();

        return [
            'status' => 'success',
            'dead_stock_items' => $deadStock,
            'analysis_period_days' => $days,
        ];
    }

    protected function checkSeasonalProducts(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $currentMonth = now()->month;

        $seasonalProducts = $this->getSeasonalProducts($currentMonth, (int) $tenant->id);

        return [
            'status' => 'success',
            'seasonal_products' => $seasonalProducts,
            'current_month' => $currentMonth,
        ];
    }

    protected function optimizeInventory(AiEvent $event): array
    {
        // Recommendation detail lives in dailyScan (velocity + dead stock);
        // this action returns the same grounded summary.
        return $this->dailyScan($event);
    }

    protected function analyzeInventoryLevel(array $product, array $inventory): array
    {
        $quantity = $inventory['quantity'] ?? 0;
        $threshold = $this->getStockThreshold($product);

        $alert = false;
        $alertType = null;

        if ($quantity <= 0) {
            $alert = true;
            $alertType = 'out_of_stock';
        } elseif ($quantity <= $threshold) {
            $alert = true;
            $alertType = 'low_stock';
        }

        return [
            'product_id' => $product['id'],
            'quantity' => $quantity,
            'threshold' => $threshold,
            'alert' => $alert,
            'alert_type' => $alertType,
        ];
    }

    protected function getStockThreshold(array $product): int
    {
        $category = $product['categories'][0] ?? null;

        return match ($category) {
            'seasonal' => 50,
            'high-demand' => 100,
            default => 20,
        };
    }

    protected function calculateUrgency(int $quantity, int $threshold): string
    {
        if ($quantity <= 0) {
            return 'critical';
        }
        if ($quantity <= $threshold / 2) {
            return 'high';
        }
        if ($quantity <= $threshold) {
            return 'medium';
        }

        return 'low';
    }

    /**
     * ENRICHED: was a stub returning 0 (dead-stock detection never worked).
     * Now reads REAL tenant-scoped order history.
     */
    protected function getProductSales(string $productId, int $days): int
    {
        return (int) DB::table('order_items')
            ->join('orders', function ($join) use ($productId) {
                $join->on('order_items.order_id', '=', 'orders.id');
            })
            ->where('order_items.tenant_id', $this->tenant?->id ?? 0)
            ->where('order_items.product_id', (int) $productId)
            ->where('orders.created_at', '>=', now()->subDays($days))
            ->sum('order_items.quantity');
    }

    protected function salesVelocity(\App\Models\Tenant $tenant, int $productId, int $days): float
    {
        return $this->salesInWindow($tenant, $productId, now()->subDays($days), now()) / max(1, $days);
    }

    protected function salesInWindow(\App\Models\Tenant $tenant, int $productId, $from, $to): float
    {
        return (float) DB::table('order_items')
            ->join('orders', function ($join) use ($tenant) {
                $join->on('order_items.order_id', '=', 'orders.id')
                    ->where('orders.tenant_id', $tenant->id);
            })
            ->where('order_items.tenant_id', $tenant->id)
            ->where('order_items.product_id', $productId)
            ->whereBetween('orders.created_at', [$from, $to])
            ->sum('order_items.quantity');
    }

    protected function getSeasonalProducts(int $month, int $tenantId): array
    {
        $seasonalCategories = [
            12 => ['gifts', 'holiday', 'seasonal'],
            1 => ['winter', 'cold', 'seasonal'],
            6 => ['summer', 'beach', 'outdoor'],
            7 => ['vacation', 'travel', 'summer'],
            10 => ['halloween', 'fall', 'seasonal'],
        ];

        $categories = $seasonalCategories[$month] ?? [];

        if ($categories === []) {
            return [];
        }

        // Tenant-scoped, DB-backed — CommerceConnectorInterface is optional
        // and normally unbound, so $this->connector may be null here.
        $products = \App\Models\Product::forTenant($tenantId)
            ->active()
            ->whereIn('category', $categories)
            ->limit(100)
            ->get(['id', 'name', 'category']);

        return $products->map(fn ($p) => [
            'product_id' => $p->id,
            'product_name' => $p->name,
            'category' => $p->category,
        ])->all();
    }

    protected function calculateOptimization(array $product, array $inventory): array
    {
        $quantity = $inventory['quantity'] ?? 0;
        $threshold = $this->getStockThreshold($product);
        $recommended = false;
        $action = null;

        if ($quantity <= 0) {
            $recommended = true;
            $action = 'restock';
        } elseif ($quantity <= $threshold) {
            $recommended = true;
            $action = 'replenish';
        } elseif ($quantity > $threshold * 10) {
            $recommended = true;
            $action = 'promote';
        }

        return [
            'product_id' => $product['id'],
            'current_quantity' => $quantity,
            'recommended_action' => $action,
            'recommended' => $recommended,
        ];
    }
}
