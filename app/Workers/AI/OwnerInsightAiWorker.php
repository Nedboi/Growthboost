<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\Product;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AI\Workforce\CustomerIntelligenceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * OwnerInsightAiWorker
 *
 * Daily business intelligence narrative for the owner. Never just raw
 * numbers — always separates:
 *
 *   OBSERVED     (facts from data)
 *   INFERRED     (patterns with confidence)
 *   RECOMMENDED  (concrete next actions)
 */
class OwnerInsightAiWorker extends AiWorker
{
    protected string $name = 'Owner Business Intelligence Worker';

    protected string $type = 'owner-insight-worker';

    public function __construct(
        protected CustomerIntelligenceService $intelligence,
    ) {}

    protected function execute(AiEvent $event): mixed
    {
        return $this->dailyReport($event);
    }

    protected function dailyReport(AiEvent $event): array
    {
        $tenant = $event->tenant;

        // ---- OBSERVED -----------------------------------------------------
        $today = DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->whereDate('created_at', today())
            ->whereIn('status', ['completed', 'delivered', 'paid'])
            ->selectRaw('COUNT(*) as orders, COALESCE(SUM(total_amount),0) as revenue')
            ->first();

        $yesterday = DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->whereDate('created_at', today()->subDay())
            ->whereIn('status', ['completed', 'delivered', 'paid'])
            ->selectRaw('COALESCE(SUM(total_amount),0) as revenue')
            ->value('revenue');

        $topProduct = DB::table('order_items')
            ->join('orders', function ($join) use ($tenant) {
                $join->on('order_items.order_id', '=', 'orders.id')
                    ->where('orders.tenant_id', $tenant->id)
                    ->whereDate('orders.created_at', today());
            })
            ->join('products', function ($join) use ($tenant) {
                $join->on('order_items.product_id', '=', 'products.id')
                    ->where('products.tenant_id', $tenant->id);
            })
            ->where('order_items.tenant_id', $tenant->id)
            ->groupBy('products.name')
            ->orderByRaw('SUM(order_items.quantity) DESC')
            ->limit(1)
            ->pluck('products.name');

        // ---- INFERRED ------------------------------------------------------
        $reorderDue = count($this->intelligence->findReorderDueCustomers($tenant, 50));
        $inactive = count($this->intelligence->findInactiveCustomers($tenant, 50));

        $demandShifts = $this->detectDemandShifts($tenant);

        // ---- RECOMMENDED ----------------------------------------------------
        $recommendations = [];

        if ($reorderDue > 0) {
            $recommendations[] = sprintf(
                '%d customers are approaching their normal reorder period — run a re-engagement nudge.',
                $reorderDue
            );
        }

        foreach ($demandShifts as $shift) {
            $recommendations[] = sprintf(
                '%s demand %s %.0f%% over the last 14 days — consider %s.',
                $shift['name'],
                $shift['direction'] === 'up' ? 'increased' : 'decreased',
                abs($shift['change_percent']),
                $shift['direction'] === 'up' ? 'replenishing stock' : 'a promotion'
            );
        }

        $lowStock = Product::forTenant($tenant->id)->active()->lowStock(5)->count();
        if ($lowStock > 0) {
            $recommendations[] = sprintf('%d products are low on stock and may run out tomorrow.', $lowStock);
        }

        if (empty($recommendations)) {
            $recommendations[] = 'No high-confidence actions detected today. Business is steady.';
        }

        $report = [
            'observed' => [
                'sales_today' => (float) ($today->revenue ?? 0),
                'orders_today' => (int) ($today->orders ?? 0),
                'sales_yesterday' => (float) $yesterday,
                'top_product_today' => $topProduct->first(),
            ],
            'inferred' => [
                'customers_ready_to_reorder' => $reorderDue,
                'inactive_customers' => $inactive,
                'demand_shifts_14d' => $demandShifts,
                'confidence_note' => 'Inferences are pattern-based estimates, not facts.',
            ],
            'recommended' => $recommendations,
        ];

        try {
            app(ServiceLevelEngine::class)->trackActivity($tenant, 'business_reports', $this->type, [
                'activity_id' => (string) now()->format('Ymd'),
                'status' => 'completed',
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('SLE tracking failed for owner insight', ['error' => $e->getMessage()]);
        }

        return ['status' => 'success', 'report' => $report];
    }

    /**
     * Compare product demand: last 7 days vs the 7 days before that.
     */
    protected function detectDemandShifts(\App\Models\Tenant $tenant, int $limit = 3): array
    {
        $current = DB::table('order_items')
            ->join('orders', function ($join) use ($tenant) {
                $join->on('order_items.order_id', '=', 'orders.id')
                    ->where('orders.tenant_id', $tenant->id)
                    ->where('orders.created_at', '>=', now()->subDays(7));
            })
            ->where('order_items.tenant_id', $tenant->id)
            ->groupBy('order_items.product_id')
            ->selectRaw('order_items.product_id, SUM(order_items.quantity) as qty')
            ->pluck('qty', 'product_id');

        $previous = DB::table('order_items')
            ->join('orders', function ($join) use ($tenant) {
                $join->on('order_items.order_id', '=', 'orders.id')
                    ->where('orders.tenant_id', $tenant->id)
                    ->whereBetween('orders.created_at', [now()->subDays(14), now()->subDays(7)]);
            })
            ->where('order_items.tenant_id', $tenant->id)
            ->groupBy('order_items.product_id')
            ->selectRaw('order_items.product_id, SUM(order_items.quantity) as qty')
            ->pluck('qty', 'product_id');

        $names = Product::forTenant($tenant->id)
            ->whereIn('id', $current->keys()->merge($previous->keys()))
            ->pluck('name', 'id');

        $shifts = [];
        foreach ($current as $productId => $qty) {
            $prevQty = (float) ($previous[$productId] ?? 0);
            if ($prevQty <= 0 && $qty >= 5) {
                $changePercent = 100.0;
            } elseif ($prevQty > 0) {
                $changePercent = (($qty - $prevQty) / $prevQty) * 100;
            } else {
                continue;
            }

            if (abs($changePercent) >= 25) {
                $shifts[] = [
                    'name' => $names[$productId] ?? "Product #{$productId}",
                    'direction' => $changePercent > 0 ? 'up' : 'down',
                    'change_percent' => round(abs($changePercent)),
                ];
            }
        }

        usort($shifts, fn ($a, $b) => $b['change_percent'] <=> $a['change_percent']);

        return array_slice($shifts, 0, $limit);
    }
}