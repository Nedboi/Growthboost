<?php

namespace App\Services\Mobile;

use App\Models\AnalyticsEvent;
use App\Models\Order;
use App\Models\PostAnalytic;
use App\Models\SocialPost;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Range-aware, tenant-scoped data for the mobile Home dashboard.
 *
 * Every KPI is derived from real backend records; when the source has no
 * data the metric is returned with 'available' => false so the UI can show
 * an honest insufficient-data state instead of fabricated numbers.
 */
class MobileDashboardService
{
    public const RANGES = ['today' => 1, '7d' => 7, '30d' => 30, '90d' => 90];

    /** Order statuses excluded from revenue (never counted as earned). */
    public const REVENUE_EXCLUDED = ['cancelled', 'canceled', 'refunded', 'failed', 'void'];

    protected array $currencyCache = [];

    public function __construct(
        protected Tenant $tenant,
        protected int $days = 7
    ) {
    }

    public static function normalizeRange(?string $range): string
    {
        return array_key_exists((string) $range, self::RANGES) ? (string) $range : '7d';
    }

    public function build(): array
    {
        $days = $this->days;
        $from = Carbon::today()->subDays($days - 1);
        $to = Carbon::now();
        $prevFrom = $from->copy()->subDays($days);
        $prevTo = $from->copy()->subSecond();

        $orders = $this->ordersBetween($from, $to);
        $prevOrders = $this->ordersBetween($prevFrom, $prevTo);

        $revenue = $this->sumRevenue($orders);
        $prevRevenue = $this->sumRevenue($prevOrders);
        $newCustomers = $this->newCustomers($from, $to);
        $prevNewCustomers = $this->newCustomers($prevFrom, $prevTo);
        $engagement = $this->engagementRate($from, $to);
        $prevEngagement = $this->engagementRate($prevFrom, $prevTo);
        $storeVisits = $this->storeVisits($from, $to);

        return [
            'range' => array_search($days, self::RANGES),
            'days' => $days,
            'kpis' => [
                'revenue' => $this->kpi($revenue, $prevRevenue, 'money'),
                'orders' => $this->kpi($orders->count(), $prevOrders->count(), 'int'),
                'customers' => $this->kpi($newCustomers, $prevNewCustomers, 'int'),
                'engagement' => $engagement === null
                    ? ['available' => false, 'display' => '—', 'delta' => null, 'trend' => 'flat']
                    : $this->kpi($engagement, $prevEngagement, 'percent', $prevEngagement !== null),
                'store_visits' => $storeVisits === null ? null : $this->kpi($storeVisits, null, 'int', false),
            ],
            'chart' => $this->revenueSeries($from, $to, $days),
            'recent_orders' => Order::with('items.product')
                ->forTenant($this->tenant->id)
                ->whereBetween('created_at', [$from, $to])
                ->latest()
                ->take(5)
                ->get(),
            'top_products' => $this->topProducts(),
            'top_content' => SocialPost::with(['account.platform', 'postAnalytic'])
                ->where('tenant_id', $this->tenant->id)
                ->success()
                ->latest()
                ->take(5)
                ->get(),
            'alerts' => $this->alerts(),
            'store' => $this->storeSummary(),
        ];
    }

    protected function ordersBetween(Carbon $from, Carbon $to): Collection
    {
        return Order::forTenant($this->tenant->id)
            ->whereBetween('created_at', [$from, $to])
            ->get(['id', 'user_id', 'total_amount', 'currency', 'status', 'created_at']);
    }

    protected function sumRevenue(Collection $orders): float
    {
        $total = 0.0;
        foreach ($orders as $order) {
            if (in_array(strtolower((string) $order->status), self::REVENUE_EXCLUDED, true)) {
                continue;
            }
            $total += $this->toBase((float) $order->total_amount, $order->currency);
        }

        return round($total, 2);
    }

    protected function toBase(float $amount, ?string $currency): float
    {
        $code = strtoupper((string) ($currency ?: 'USD'));
        if ($code === $this->defaultCurrencyCode()) {
            return $amount;
        }
        if (! array_key_exists($code, $this->currencyCache)) {
            $this->currencyCache[$code] = \App\Models\Admin\Currency::where('code', $code)->first();
        }
        $cur = $this->currencyCache[$code];
        if (! $cur) {
            return $amount;
        }

        try {
            return (float) convert_to_base($amount, $cur);
        } catch (\Throwable $e) {
            return $amount;
        }
    }

    protected function defaultCurrencyCode(): string
    {
        try {
            return strtoupper((string) (base_currency()->code ?? 'USD'));
        } catch (\Throwable $e) {
            return 'USD';
        }
    }

    protected function newCustomers(Carbon $from, Carbon $to): int
    {
        $firstOrders = Order::forTenant($this->tenant->id)
            ->whereNotNull('user_id')
            ->where('created_at', '<=', $to)
            ->groupBy('user_id')
            ->selectRaw('user_id, MIN(created_at) as first_order')
            ->get();

        return $firstOrders->filter(function ($row) use ($from, $to) {
            $first = $row->first_order instanceof Carbon ? $row->first_order : Carbon::parse($row->first_order);

            return $first->betweenIncluded($from, $to);
        })->count();
    }

    protected function engagementRate(Carbon $from, Carbon $to): ?float
    {
        $analytics = PostAnalytic::where('tenant_id', $this->tenant->id)
            ->where('analytics_date', '>=', $from->toDateString())
            ->where('analytics_date', '<=', $to->toDateString())
            ->get();

        $impressions = (int) $analytics->sum('impressions');
        if ($analytics->isEmpty() || $impressions <= 0) {
            return null;
        }

        $engagements = $analytics->sum('likes') + $analytics->sum('shares') + $analytics->sum('comments');

        return round(($engagements / max(1, $impressions)) * 100, 1);
    }

    protected function storeVisits(Carbon $from, Carbon $to): ?int
    {
        $visits = AnalyticsEvent::where('tenant_id', $this->tenant->id)
            ->whereIn('event_type', ['store_visit', 'store_visits', 'visit'])
            ->whereBetween('recorded_at', [$from, $to])
            ->sum('value');

        return $visits > 0 ? (int) $visits : null;
    }

    protected function kpi(int|float $value, int|float|null $prev, string $type, bool $compare = true): array
    {
        $delta = null;
        $trend = 'flat';
        if ($compare && $prev !== null && $prev > 0) {
            $delta = round((($value - $prev) / $prev) * 100, 1);
            $trend = $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'flat');
        }

        $display = match ($type) {
            'money' => $this->money($value),
            'percent' => number_format((float) $value, 1).'%',
            default => number_format((float) $value),
        };

        return [
            'available' => true,
            'value' => $value,
            'display' => $display,
            'delta' => $delta,
            'trend' => $trend,
            'compare_label' => $this->days === 1 ? translate('vs yesterday') : translate('vs previous period'),
        ];
    }

    public function money(int|float $amount): string
    {
        return static::formatMoney($amount);
    }

    /**
     * Static money formatter shared by mobile controllers/views.
     * Uses the base currency symbol with NGN support.
     */
    public static function formatMoney(int|float $amount): string
    {
        $decimals = abs((float) $amount) > 0 && abs((float) $amount) < 100 ? 2 : 0;

        return static::currencySymbol().number_format((float) $amount, $decimals);
    }

    protected static function currencySymbol(): string
    {
        $symbols = ['NGN' => "\u{20A6}", 'USD' => '$', 'EUR' => "\u{20AC}", 'GBP' => "\u{00A3}",
            'JPY' => "\u{00A5}", 'GHS' => "GH\u{20B5}", 'KES' => 'KSh', 'ZAR' => 'R'];
        try {
            $base = base_currency();

            return $symbols[strtoupper((string) ($base->code ?? 'USD'))] ?? ($base->symbol ?? '$');
        } catch (\Throwable $e) {
            return "\u{20A6}";
        }
    }

    protected function baseSymbol(): string
    {
        $symbols = ['NGN' => '₦', 'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'JPY' => '¥', 'GHS' => 'GH₵', 'KES' => 'KSh', 'ZAR' => 'R'];
        try {
            $base = base_currency();

            return $symbols[strtoupper((string) ($base->code ?? 'USD'))] ?? ($base->symbol ?? '$');
        } catch (\Throwable $e) {
            return '₦';
        }
    }

    /**
     * Daily (≤30d) or weekly (90d) revenue series for the bar chart.
     *
     * @return array<int, array{label: string, value: float, display: string}>
     */
    protected function revenueSeries(Carbon $from, Carbon $to, int $days): array
    {
        $orders = Order::forTenant($this->tenant->id)
            ->whereBetween('created_at', [$from, $to])
            ->get(['total_amount', 'currency', 'status', 'created_at']);

        $buckets = [];
        if ($days <= 30) {
            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $buckets[$d->toDateString()] = ['label' => $d->format('j'), 'value' => 0.0];
            }
            foreach ($orders as $order) {
                if (in_array(strtolower((string) $order->status), self::REVENUE_EXCLUDED, true)) {
                    continue;
                }
                $key = Carbon::parse($order->created_at)->toDateString();
                if (isset($buckets[$key])) {
                    $buckets[$key]['value'] += $this->toBase((float) $order->total_amount, $order->currency);
                }
            }
        } else {
            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $key = $d->format('Y-\WW');
                if (! isset($buckets[$key])) {
                    $buckets[$key] = ['label' => $d->format('d M'), 'value' => 0.0];
                }
            }
            foreach ($orders as $order) {
                if (in_array(strtolower((string) $order->status), self::REVENUE_EXCLUDED, true)) {
                    continue;
                }
                $key = Carbon::parse($order->created_at)->format('Y-\WW');
                if (isset($buckets[$key])) {
                    $buckets[$key]['value'] += $this->toBase((float) $order->total_amount, $order->currency);
                }
            }
        }

        return collect($buckets)->map(function ($bucket) {
            $bucket['value'] = round($bucket['value'], 2);
            $bucket['display'] = $this->money($bucket['value']);

            return $bucket;
        })->values()->all();
    }

    /**
     * Best sellers for the tenant (units sold, falling back to views).
     */
    protected function topProducts(): Collection
    {
        $products = Product::forTenant($this->tenant->id)
            ->active()
            ->orderByDesc('total_sold')
            ->orderByDesc('views')
            ->take(5)
            ->get(['id', 'name', 'price', 'sale_price', 'currency', 'stock', 'total_sold', 'views', 'images']);

        if ($products->isEmpty()) {
            $products = Product::forTenant($this->tenant->id)
                ->latest()
                ->take(5)
                ->get(['id', 'name', 'price', 'sale_price', 'currency', 'stock', 'total_sold', 'views', 'images']);
        }

        return $products;
    }

    /**
     * Real, data-backed alert rows for the home screen.
     */
    protected function alerts(): array
    {
        $alerts = [];

        $lowStock = Product::forTenant($this->tenant->id)
            ->where('status', 'active')
            ->whereColumn('stock', '<=', 'min_stock')
            ->orWhere(function ($q) {
                $q->where('tenant_id', $this->tenant->id)
                  ->where('status', 'active')
                  ->where('stock', '<=', 10);
            })
            ->count();

        if ($lowStock > 0) {
            $alerts[] = [
                'key' => 'low_stock',
                'icon' => 'bi-exclamation-triangle-fill',
                'tint' => 'var(--gb-tint-amber)',
                'color' => '#b54708',
                'title' => translate('Inventory Alert'),
                'subtitle' => $lowStock.' '.translate('products are running low'),
                'url' => route('user.store.index', ['filter' => 'low-stock']),
            ];
        }

        $scheduled = SocialPost::where('tenant_id', $this->tenant->id)
            ->schedule()
            ->count();

        if ($scheduled > 0) {
            $alerts[] = [
                'key' => 'scheduled',
                'icon' => 'bi-calendar-check-fill',
                'tint' => 'var(--gb-tint-purple)',
                'color' => 'var(--gb-purple)',
                'title' => translate('Scheduled Content Ready'),
                'subtitle' => $scheduled.' '.translate('posts are queued for publication'),
                'url' => route('user.content.index', ['status' => 'scheduled']),
            ];
        }

        $abandoned = \Illuminate\Support\Facades\DB::table('carts')
            ->where('tenant_id', $this->tenant->id)
            ->where('status', 'abandoned')
            ->count();

        if ($abandoned > 0) {
            $alerts[] = [
                'key' => 'abandoned',
                'icon' => 'bi-cart-x-fill',
                'tint' => 'var(--gb-tint-green)',
                'color' => '#039874',
                'title' => $abandoned.' '.translate('Abandoned Carts'),
                'subtitle' => translate('Recover sales with follow-up messages'),
                'url' => route('user.copilot.index'),
            ];
        }

        $failed = SocialPost::where('tenant_id', $this->tenant->id)->failed()->count();
        if ($failed > 0) {
            $alerts[] = [
                'key' => 'failed',
                'icon' => 'bi-x-octagon-fill',
                'tint' => 'var(--gb-tint-red)',
                'color' => '#b42318',
                'title' => translate('Failed Publications'),
                'subtitle' => $failed.' '.translate('posts need your attention'),
                'url' => route('user.content.index', ['status' => 'failed']),
            ];
        }

        return $alerts;
    }

    /**
     * Connected store summary (BeePost ConnectedWebsite = store record).
     */
    protected function storeSummary(): ?array
    {
        try {
            $store = ConnectedWebsite::where('tenant_id', $this->tenant->id)
                ->orderByRaw("CASE status WHEN 'connected' THEN 1 WHEN 'pending' THEN 2 WHEN 'error' THEN 3 WHEN 'disconnected' THEN 4 ELSE 5 END")
                ->latest()
                ->first();
        } catch (\Throwable $e) {
            $store = null;
        }

        if (! $store) {
            return null;
        }

        return [
            'id' => $store->id,
            'uid' => $store->uid,
            'name' => $store->name,
            'url' => $store->website_url,
            'connector' => $store->connector_type,
            'status' => $store->status,
            'last_sync_at' => $store->last_sync_at,
            'last_error_message' => $store->last_error_message,
            'product_count' => Product::forTenant($this->tenant->id)->count(),
            'order_count' => Order::forTenant($this->tenant->id)->count(),
        ];
    }
}


