<?php

namespace App\Services\AI\Tools\Concerns;

use App\Models\ConnectedWebsite;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolResult;
use Illuminate\Support\Facades\DB;

trait HandlesCommerceTools
{
    protected function getStore(ToolContext $ctx): ToolResult
    {
        $website = ConnectedWebsite::where('tenant_id', $ctx->tenant->id)
            ->where('status', 'connected')
            ->first();

        return ToolResult::success([
            'business_name' => $ctx->tenant->company_name,
            'store_url' => $website?->website_url ?? $ctx->tenant->domain ?? config('app.url'),
            'commerce_platform' => $website?->connector_type,
            'store_status' => $website?->status ?? 'not_connected',
        ], 'Store summary retrieved.');
    }

    protected function getStoreUrl(ToolContext $ctx): ToolResult
    {
        $website = ConnectedWebsite::where('tenant_id', $ctx->tenant->id)
            ->where('status', 'connected')
            ->first();

        return ToolResult::success([
            'store_url' => $website?->website_url ?? $ctx->tenant->domain ?? config('app.url'),
        ], 'Store URL retrieved.');
    }

    protected function getOrders(ToolContext $ctx, array $args): ToolResult
    {
        $query = DB::table('orders')->where('tenant_id', $ctx->tenant->id);

        if (! empty($args['status'])) {
            $query->where('status', $args['status']);
        }

        if (! empty($args['user_id'])) {
            $query->where('user_id', (int) $args['user_id']);
        }

        $limit = min(50, max(1, (int) ($args['limit'] ?? 10)));

        $orders = $query->orderByDesc('created_at')->limit($limit)
            ->get(['id', 'user_id', 'status', 'total_amount', 'created_at']);

        return ToolResult::success([
            'count' => $orders->count(),
            'orders' => $orders->map(fn ($o) => [
                'order_id' => $o->id,
                'user_id' => $o->user_id,
                'status' => $o->status,
                'total' => (float) $o->total_amount,
                'date' => $o->created_at,
            ])->all(),
        ], 'Orders retrieved.');
    }

    protected function getOrder(ToolContext $ctx, array $args): ToolResult
    {
        $order = DB::table('orders')
            ->where('tenant_id', $ctx->tenant->id)
            ->where('id', (int) $args['order_id'])
            ->first();

        if (! $order) {
            return ToolResult::error('ORDER_NOT_FOUND', 'The requested order does not exist.');
        }

        $items = DB::table('order_items')
            ->where('tenant_id', $ctx->tenant->id)
            ->where('order_id', $order->id)
            ->get();

        return ToolResult::success([
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'status' => $order->status,
            'total' => (float) $order->total_amount,
            'items' => $items->map(fn ($i) => [
                'product_id' => $i->product_id,
                'quantity' => $i->quantity ?? 1,
            ])->all(),
        ], 'Order retrieved.');
    }

    protected function getSalesSummary(ToolContext $ctx, array $args): ToolResult
    {
        $days = min(365, max(1, (int) ($args['days'] ?? 30)));
        $since = now()->subDays($days);

        // Table-qualified columns: orders/order_items/products all carry
        // tenant_id, created_at and status — unqualified references are
        // ambiguous on MySQL (SQLSTATE 23000 / error 1052) once the joins
        // below are applied to this base query.
        $base = DB::table('orders')
            ->where('orders.tenant_id', $ctx->tenant->id)
            ->where('orders.created_at', '>=', $since);
        $completed = (clone $base)->whereIn('orders.status', ['completed', 'delivered']);

        $revenue = (float) $completed->sum('total_amount');
        $orderCount = (int) $completed->count();

        $products = (clone $completed)
            ->join('order_items', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.tenant_id', $ctx->tenant->id)
            ->join('products', function ($join) use ($ctx) {
                $join->on('order_items.product_id', '=', 'products.id')
                    ->where('products.tenant_id', $ctx->tenant->id);
            })
            ->selectRaw('products.name, SUM(order_items.quantity) as units')
            ->groupBy('products.name')
            ->orderByDesc('units')
            ->limit(5)
            ->get();

        return ToolResult::success([
            'period_days' => $days,
            'revenue' => round($revenue, 2),
            'orders' => $orderCount,
            'average_order_value' => $orderCount > 0 ? round($revenue / $orderCount, 2) : 0,
            'top_products' => $products->map(fn ($p) => ['name' => $p->name, 'units' => (int) $p->units])->all(),
        ], 'Sales summary retrieved.');
    }
}
