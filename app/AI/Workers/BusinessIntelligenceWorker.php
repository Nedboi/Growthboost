<?php

namespace App\AI\Workers;

use App\Enums\PostStatus;
use App\Models\Tenant;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;

class BusinessIntelligenceWorker extends AbstractWorker
{
    protected string $queue = 'ai-high';
    protected int $timeout = 180;
    protected int $maxRetries = 3;

    public function getSupportedEvents(): array
    {
        return [
            'schedule.daily',
            'schedule.weekly',
            'schedule.monthly',
            'tenant.created',
            'product.created',
            'product.updated',
            'order.completed',
            'review.submitted',
        ];
    }

    protected function execute(array $payload): array
    {
        $tenantId = $payload['tenant_id'] ?? null;
        if (!$tenantId) {
            return ['status' => 'skipped', 'reason' => 'tenant_not_found'];
        }

        $tenant = Tenant::find($tenantId);
        if (!$tenant) {
            return ['status' => 'skipped', 'reason' => 'tenant_not_found'];
        }

        $eventType = $payload['event_type'] ?? 'analysis';

        $intelligence = $this->analyzeBusiness($tenant);
        $this->storeIntelligence($tenant, $intelligence);

        if ($eventType === 'schedule.daily') {
            $this->dispatchOpportunities($tenant, $intelligence);
        }

        return [
            'status' => 'completed',
            'tenant_id' => $tenantId,
            'intelligence_generated' => true,
            'metrics_count' => count($intelligence),
        ];
    }

    protected function analyzeBusiness(Tenant $tenant): array
    {
        Log::channel('ai')->info('Business intelligence analysis started', [
            'tenant_id' => $tenant->id,
        ]);

        return [
            'revenue_analysis' => $this->analyzeRevenue($tenant),
            'product_analysis' => $this->analyzeProducts($tenant),
            'customer_analysis' => $this->analyzeCustomers($tenant),
            'conversion_analysis' => $this->analyzeConversions($tenant),
            'inventory_analysis' => $this->analyzeInventory($tenant),
            'marketing_analysis' => $this->analyzeMarketing($tenant),
            'opportunities' => $this->identifyOpportunities($tenant),
        ];
    }

    protected function analyzeRevenue(Tenant $tenant): array
    {
        $totalRevenue = DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->sum('total_amount');

        $thisMonthRevenue = DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum('total_amount');

        $lastMonthRevenue = DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->whereBetween('created_at', [now()->subMonth()->startOfMonth(), now()->subMonth()->endOfMonth()])
            ->sum('total_amount');

        $revenueGrowth = $lastMonthRevenue > 0 
            ? (($thisMonthRevenue - $lastMonthRevenue) / $lastMonthRevenue) * 100 
            : 0;

        $totalOrders = DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->count();

        $avgOrderValue = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;

        return [
            'total_revenue' => $totalRevenue,
            'monthly_revenue' => $thisMonthRevenue,
            'revenue_growth' => $revenueGrowth,
            'total_orders' => $totalOrders,
            'average_order_value' => $avgOrderValue,
        ];
    }

    protected function analyzeProducts(Tenant $tenant): array
    {
        $totalProducts = Product::where('tenant_id', $tenant->id)->count();

        $topSellingProducts = Product::where('tenant_id', $tenant->id)
            ->orderByDesc('total_sold')
            ->limit(10)
            ->get();

        $categoryDistribution = Product::where('tenant_id', $tenant->id)
            ->select('category', DB::raw('count(*) as count'))
            ->groupBy('category')
            ->get()
            ->mapWithKeys(fn($item) => [$item->category => $item->count])
            ->toArray();

        $lowStockProducts = Product::where('tenant_id', $tenant->id)
            ->where('stock', '<=', 5)
            ->where('stock', '>', 0)
            ->count();

        $outOfStockProducts = Product::where('tenant_id', $tenant->id)
            ->where('stock', 0)
            ->count();

        return [
            'total_products' => $totalProducts,
            'top_sellers' => $topSellingProducts->map(fn($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'total_sold' => $p->total_sold,
            ])->toArray(),
            'category_distribution' => $categoryDistribution,
            'low_stock_count' => $lowStockProducts,
            'out_of_stock_count' => $outOfStockProducts,
        ];
    }

    protected function analyzeCustomers(Tenant $tenant): array
    {
        $totalCustomers = $tenant->users()->count();

        $newCustomers = $tenant->users()
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();

        $repeatCustomers = $this->calculateRepeatCustomers($tenant);

        $avgPurchases = $this->calculateAvgPurchasesPerCustomer($tenant);

        $customerSegments = $this->segmentCustomers($tenant);

        return [
            'total_customers' => $totalCustomers,
            'new_customers' => $newCustomers,
            'repeat_customers' => $repeatCustomers,
            'avg_purchases_per_customer' => $avgPurchases,
            'segments' => $customerSegments,
        ];
    }

    protected function analyzeConversions(Tenant $tenant): array
    {
        $totalProductViews = Product::where('tenant_id', $tenant->id)->sum('views');

        $totalCarts = DB::table('carts')
            ->where('tenant_id', $tenant->id)
            ->count() ?? 0;

        $completedPurchases = DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->count();

        $conversionRate = $totalCarts > 0 
            ? ($completedPurchases / $totalCarts) * 100 
            : 0;

        $cartAbandonmentRate = $totalCarts > 0
            ? (($totalCarts - $completedPurchases) / $totalCarts) * 100
            : 0;

        return [
            'total_views' => $totalProductViews,
            'total_carts' => $totalCarts,
            'completed_purchases' => $completedPurchases,
            'conversion_rate' => $conversionRate,
            'cart_abandonment_rate' => $cartAbandonmentRate,
        ];
    }

    protected function analyzeInventory(Tenant $tenant): array
    {
        $totalProducts = Product::where('tenant_id', $tenant->id)->count();

        $inStockProducts = Product::where('tenant_id', $tenant->id)
            ->where('stock', '>', 0)
            ->count();

        $lowStockProducts = Product::where('tenant_id', $tenant->id)
            ->where('stock', '<=', 5)
            ->where('stock', '>', 0)
            ->count();

        $outOfStockProducts = Product::where('tenant_id', $tenant->id)
            ->where('stock', '<=', 0)
            ->count();

        $inventoryTurnover = $this->calculateInventoryTurnover($tenant);

        return [
            'total_products' => $totalProducts,
            'in_stock' => $inStockProducts,
            'low_stock' => $lowStockProducts,
            'out_of_stock' => $outOfStockProducts,
            'inventory_turnover_rate' => $inventoryTurnover,
        ];
    }

    protected function analyzeMarketing(Tenant $tenant): array
    {
        $totalPosts = $tenant->socialPosts()->count();
        $successfulPosts = $tenant->socialPosts()->where('status', strval(PostStatus::SUCCESS->value))->count();
        $engagementScore = $tenant->contentPerformances()->sum('engagement_score');

        $channelPerformance = DB::table('content_performances')
            ->where('tenant_id', $tenant->id)
            ->select('platform', DB::raw('avg(engagement_score) as avg_engagement'))
            ->groupBy('platform')
            ->get()
            ->mapWithKeys(fn($item) => [$item->platform => $item->avg_engagement])
            ->toArray();

        return [
            'total_posts' => $totalPosts,
            'successful_posts' => $successfulPosts,
            'engagement_score' => $engagementScore,
            'channel_performance' => $channelPerformance,
        ];
    }

    protected function identifyOpportunities(Tenant $tenant): array
    {
        $opportunities = [];

        $products = Product::where('tenant_id', $tenant->id)->get();
        $highInterestLowConversion = $products->filter(fn($p) => $p->views > 100 && ($p->total_sold / $p->views) < 0.02);

        foreach ($highInterestLowConversion as $product) {
            $opportunities[] = [
                'type' => 'SEO_OPPORTUNITY',
                'product_id' => $product->id,
                'title' => "Improve SEO for {$product->name}",
                'reason' => "High views ({$product->views}) but low conversion",
                'estimated_impact' => 10,
            ];
        }

        $categories = $products->pluck('category')->unique()->filter();
        foreach ($categories as $category) {
            $categoryProducts = $products->where('category', $category);
            if ($categoryProducts->count() > 3) {
                $opportunities[] = [
                    'type' => 'CROSS_SELL_OPPORTUNITY',
                    'category' => $category,
                    'title' => "Cross-sell within {$category}",
                    'reason' => "Multiple products in same category",
                    'estimated_impact' => 15,
                ];
            }
        }

        return $opportunities;
    }

    protected function calculateRepeatCustomers(Tenant $tenant): float
    {
        $usersWithMultipleOrders = User::whereHas('orders', function ($q) use ($tenant) {
            $q->where('tenant_id', $tenant->id)
              ->where('status', 'completed')
              ->groupBy('user_id')
              ->havingRaw('COUNT(*) > 1');
        }, '=', 1)->count();

        $totalCustomers = $tenant->users()->count();

        return $totalCustomers > 0 ? ($usersWithMultipleOrders / $totalCustomers) * 100 : 0;
    }

    protected function calculateAvgPurchasesPerCustomer(Tenant $tenant): float
    {
        $totalPurchases = DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->count();

        $totalCustomers = $tenant->users()->count();

        return $totalCustomers > 0 ? $totalPurchases / $totalCustomers : 0;
    }

    protected function segmentCustomers(Tenant $tenant): array
    {
        $customers = $tenant->users()->with('orders')->get();

        $segments = [
            'new' => [],
            'repeat' => [],
            'high_value' => [],
            'at_risk' => [],
        ];

        foreach ($customers as $customer) {
            $ordersCount = $customer->orders()->where('status', 'completed')->count();
            $totalSpent = $customer->orders()->where('status', 'completed')->sum('total_amount');
            $lastOrder = $customer->orders()->where('status', 'completed')
                ->latest()
                ->first();

            $daysSinceLastOrder = $lastOrder 
                ? now()->diffInDays($lastOrder->created_at) 
                : 90;

            if ($ordersCount === 0) {
                $segments['new'][] = $customer->id;
            } elseif ($ordersCount >= 3 && $totalSpent > 500) {
                $segments['high_value'][] = $customer->id;
            } elseif ($ordersCount >= 2) {
                $segments['repeat'][] = $customer->id;
            }

            if ($daysSinceLastOrder > 60) {
                $segments['at_risk'][] = $customer->id;
            }
        }

        return $segments;
    }

    protected function calculateInventoryTurnover(Tenant $tenant): float
    {
        $totalSold = Product::where('tenant_id', $tenant->id)->sum('total_sold');
        $avgInventory = Product::where('tenant_id', $tenant->id)->avg('stock');

        return $avgInventory > 0 ? $totalSold / $avgInventory : 0;
    }

    protected function storeIntelligence(Tenant $tenant, array $intelligence): void
    {
        $product = $tenant->aiMemoryEntry()->create([
            'category' => 'business_intelligence',
            'key' => 'latest_analysis_' . now()->timestamp,
            'value' => $intelligence,
            'ttl_days' => 7,
        ]);

        Log::channel('ai')->info('Business intelligence stored', [
            'tenant_id' => $tenant->id,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    protected function dispatchOpportunities(Tenant $tenant, array $intelligence): void
    {
        foreach ($intelligence['opportunities'] ?? [] as $opportunity) {
            \App\AI\Events\AiOpportunityIdentified::dispatch(
                new \App\AI\DTO\EventDTO(
                    eventId: 'opp_' . uniqid('evt_', true),
                    eventType: 'opportunity.identified',
                    tenantId: $tenant->id,
                    payload: [
                        'type' => $opportunity['type'],
                        'title' => $opportunity['title'],
                        'description' => $opportunity['reason'],
                        'recommended_action' => $opportunity['recommended_action'] ?? null,
                        'estimated_impact' => $opportunity['estimated_impact'] ?? 0,
                    ]
                )
            );
        }
    }
}