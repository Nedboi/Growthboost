@extends('layouts.gbapp')

@section('content')
@php
    $kpis = $data['kpis'] ?? [];
    $kpiCards = [
        ['key' => 'revenue', 'icon' => 'bi-wallet2', 'tint' => 'gb-kpi-purple', 'label' => translate('Total Revenue'), 'url' => route('user.analytics.index', ['range' => $data['range']])],
        ['key' => 'orders', 'icon' => 'bi-bag-check', 'tint' => 'gb-kpi-blue', 'label' => translate('Total Orders'), 'url' => route('user.orders.index')],
        ['key' => 'customers', 'icon' => 'bi-people', 'tint' => 'gb-kpi-green', 'label' => translate('New Customers'), 'url' => route('user.analytics.index', ['range' => $data['range']])],
        ['key' => 'engagement', 'icon' => 'bi-heart', 'tint' => 'gb-kpi-pink', 'label' => translate('Engagement Rate'), 'url' => route('user.analytics.index', ['range' => $data['range']])],
    ];
    $ranges = ['today' => translate('Today'), '7d' => translate('7 days'), '30d' => translate('30 days'), '90d' => translate('90 days')];
@endphp

{{-- Greeting --}}
<div class="gb-greet-row">
    <div>
        @php
            $hour = (int) date('G');
            $greeting = $hour < 12 ? translate('Good morning') : ($hour < 17 ? translate('Good afternoon') : translate('Good evening'));
        @endphp
        <p>{{ $greeting }}, {{ auth_user('web')->name ?? '' }} 👋</p>
        <h2>{{ translate('Your business at a glance') }}</h2>
    </div>
    <a href="{{ route('user.profile') }}" aria-label="{{ translate('Profile') }}">
        <img class="gb-greet-avatar" src="{{ imageURL(@auth_user('web')->file, 'profile,user', true) }}"
             alt="{{ auth_user('web')->name ?? '' }}" data-fallback="{{ get_default_img() }}" />
    </a>
</div>

{{-- Date-range selector --}}
<div class="gb-range-row">
    @foreach ($ranges as $key => $label)
        <a class="gb-tab {{ ($data['range'] ?? '7d') === $key ? 'is-active' : '' }}"
           href="{{ route('user.home', ['range' => $key]) }}">{{ $label }}</a>
    @endforeach
</div>

@if (!empty($data['dashboard_error']))
    <div class="gb-alert gb-alert-warning">
        <i class="bi bi-exclamation-triangle"></i>
        {{ translate('Some dashboard data could not be loaded. Please refresh.') }}
    </div>
@endif

{{-- KPI cards --}}
<div class="gb-mini-kpis">
    @foreach ($kpiCards as $card)
        @php $kpi = $kpis[$card['key']] ?? ['available' => false, 'display' => '—']; @endphp
        <a class="gb-mini-kpi" href="{{ $card['url'] }}">
            <span class="gb-mk-icon {{ $card['tint'] }}"><i class="bi {{ $card['icon'] }}"></i></span>
            <span class="gb-mk-label">{{ $card['label'] }}</span>
            <span class="gb-mk-value">{{ $kpi['display'] ?? '—' }}</span>
            @if (!empty($kpi['available']) && isset($kpi['delta']) && $kpi['delta'] !== null)
                <span class="gb-mk-trend is-{{ $kpi['trend'] ?? 'flat' }}">
                    <i class="bi bi-arrow-{{ ($kpi['trend'] ?? 'flat') === 'down' ? 'down' : (($kpi['trend'] ?? '') === 'up' ? 'up-right' : 'right') }}-short"></i>
                    {{ abs($kpi['delta']) }}%
                </span>
                <span class="gb-hint-text">{{ $kpi['compare_label'] ?? '' }}</span>
            @elseif (empty($kpi['available']))
                <span class="gb-hint-text">{{ translate('Not enough data yet') }}</span>
            @endif
        </a>
    @endforeach
    @if (!empty($kpis['store_visits']))
        <a class="gb-mini-kpi" href="{{ route('user.analytics.index') }}">
            <span class="gb-mk-icon gb-kpi-amber"><i class="bi bi-eye"></i></span>
            <span class="gb-mk-label">{{ translate('Store Visits') }}</span>
            <span class="gb-mk-value">{{ $kpis['store_visits']['display'] }}</span>
            <span class="gb-hint-text">{{ translate('Tracked events') }}</span>
        </a>
    @endif
</div>

{{-- Revenue overview chart --}}
<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title">{{ translate('Revenue Overview') }}</div>
        <a class="gb-section-link" href="{{ route('user.analytics.index', ['range' => $data['range']]) }}">{{ translate('View all') }}</a>
    </div>
    @php $chart = $data['chart'] ?? []; $maxChart = max(array_column($chart, 'value'), 1); @endphp
    @if (count($chart) > 1)
        <div class="gb-chart-scroll">
            <div class="gb-chart">
                @foreach ($chart as $point)
                    <div class="gb-chart-col">
                        <div class="gb-chart-bar {{ $point['value'] <= 0 ? 'is-zero' : '' }}"
                             style="height: {{ max(3, (int) round(($point['value'] / $maxChart) * 100)) }}%"
                             title="{{ $point['display'] }}"></div>
                        <span class="gb-chart-label">{{ $point['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @else
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-bar-chart-line"></i></span>
            <h5>{{ translate('Not enough data for this range') }}</h5>
            <p>{{ translate('Orders placed in this period will show up here.') }}</p>
        </div>
    @endif
</div>

{{-- AI Growth Copilot preview --}}
@php
    $aiDashboard = $data['ai_dashboard'] ?? null;
    $opportunity = $aiDashboard['top_opportunity'] ?? null;
    $recommendation = $opportunity ?: (($aiDashboard['recommendations'] ?? [])[0] ?? null);
@endphp
<a class="gb-rec-card {{ $opportunity ? 'is-warning' : '' }}" href="{{ route('user.copilot.index') }}">
    <div class="gb-rec-title">
        <i class="bi bi-robot"></i>
        {{ translate('AI Growth Copilot') }}
        <i class="bi bi-chevron-right" style="margin-left:auto"></i>
    </div>
    @if ($recommendation)
        <div class="gb-rec-text"><strong>{{ $recommendation['title'] ?? '' }}</strong></div>
        <div class="gb-rec-evidence">{{ \Illuminate\Support\Str::limit($recommendation['description'] ?? '', 140) }}</div>
    @else
        <div class="gb-rec-text">{{ translate('Ask for recommendations on products, content and growth.') }}</div>
    @endif
</a>

{{-- Alerts --}}
@foreach (($data['alerts'] ?? []) as $alert)
    <a class="gb-row" href="{{ $alert['url'] }}">
        <span class="gb-row-icon" style="background:{{ $alert['tint'] }};color:{{ $alert['color'] }}"><i class="bi {{ $alert['icon'] }}"></i></span>
        <span class="gb-row-body">
            <span class="gb-row-title">{{ $alert['title'] }}</span>
            <span class="gb-row-sub">{{ $alert['subtitle'] }}</span>
        </span>
        <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
    </a>
@endforeach

{{-- Recent orders --}}
<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title">{{ translate('Recent Orders') }}</div>
        <a class="gb-section-link" href="{{ route('user.orders.index') }}">{{ translate('View all') }}</a>
    </div>
    @if (($data['recent_orders'] ?? collect())->isEmpty())
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-bag"></i></span>
            <h5>{{ translate('No orders in this period') }}</h5>
            <p>{{ translate('Share your store to start getting orders.') }}</p>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.store.index') }}">{{ translate('Open Store') }}</a>
        </div>
    @else
        <div class="gb-list">
            @foreach ($data['recent_orders'] as $order)
                <a class="gb-order-card" href="{{ route('user.orders.show', $order->id) }}">
                    <span class="gb-order-top">
                        <span class="gb-order-no">#{{ $order->order_number }}</span>
                        <span class="gb-order-amount">{{ \App\Services\Mobile\MobileDashboardService::formatMoney((float) $order->total_amount) }}</span>
                    </span>
                    <span class="gb-order-items">
                        @foreach ($order->items->take(2) as $item)
                            <span class="gb-badge gb-badge-gray">{{ \Illuminate\Support\Str::limit($item->product?->name ?? translate('Item'), 22) }}</span>
                        @endforeach
                        @if ($order->items->count() > 2)
                            <span class="gb-badge gb-badge-gray">+{{ $order->items->count() - 2 }}</span>
                        @endif
                    </span>
                    <span class="gb-order-foot">
                        <span class="gb-badge {{ $order->status === 'delivered' ? 'gb-badge-green' : ($order->status === 'cancelled' ? 'gb-badge-red' : 'gb-badge-blue') }}">{{ ucfirst($order->status) }}</span>
                        <span class="gb-hint-text">{{ $order->created_at->diffForHumans() }}</span>
                    </span>
                </a>
            @endforeach
        </div>
    @endif
</div>


{{-- Store summary --}}
@php $store = $data['store'] ?? null; @endphp
@if ($store)
    <a class="gb-card gb-store-summary" href="{{ route('user.store.index') }}">
        <span class="gb-ss-icon"><i class="bi bi-shop"></i></span>
        <span class="gb-row-body">
            <span class="gb-ss-name">{{ $store['name'] }}</span>
            <span class="gb-ss-sub">{{ $store['url'] }}</span>
            <span class="gb-ss-stats">
                <span class="gb-badge {{ $store['status'] === 'connected' ? 'gb-badge-green' : ($store['status'] === 'error' ? 'gb-badge-red' : 'gb-badge-amber') }}">{{ ucfirst($store['status']) }}</span>
                <span class="gb-hint-text">{{ $store['product_count'] }} {{ translate('products') }} · {{ $store['order_count'] }} {{ translate('orders') }}</span>
            </span>
        </span>
        <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
    </a>
@else
    <a class="gb-card gb-store-summary" href="{{ route('user.store.index') }}">
        <span class="gb-ss-icon"><i class="bi bi-shop-window"></i></span>
        <span class="gb-row-body">
            <span class="gb-ss-name">{{ translate('Connect your store') }}</span>
            <span class="gb-ss-sub">{{ translate('Sync products and orders from your commerce platform.') }}</span>
        </span>
        <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
    </a>
@endif

{{-- Top products --}}
<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title">{{ translate('Top Products') }}</div>
        <a class="gb-section-link" href="{{ route('user.store.index') }}">{{ translate('View all') }}</a>
    </div>
    @if (($data['top_products'] ?? collect())->isEmpty())
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-box-seam"></i></span>
            <h5>{{ translate('No products yet') }}</h5>
            <p>{{ translate('Add your first product to start selling.') }}</p>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.store.product.create') }}">{{ translate('Add Product') }}</a>
        </div>
    @else
        <div class="gb-product-grid">
            @foreach ($data['top_products'] as $product)
                <a class="gb-product-card" href="{{ route('user.store.product.show', $product->id) }}">
                    <img src="{{ $product->image_url ?? get_default_img() }}" alt="{{ $product->name }}"
                         data-fallback="{{ get_default_img() }}" />
                    <div class="gb-pc-body">
                        <div class="gb-product-name">{{ $product->name }}</div>
                        <div class="gb-product-price">{{ \App\Services\Mobile\MobileDashboardService::formatMoney((float) $product->price) }}</div>
                        <div class="gb-product-stock">{{ $product->total_sold }} {{ translate('sold') }} · {{ $product->stock }} {{ translate('in stock') }}</div>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</div>


{{-- Top-performing content --}}
<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title">{{ translate('Top Content') }}</div>
        <a class="gb-section-link" href="{{ route('user.analytics.index') }}">{{ translate('Analytics') }}</a>
    </div>
    @if (($data['top_content'] ?? collect())->isEmpty())
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-megaphone"></i></span>
            <h5>{{ translate('No published posts yet') }}</h5>
            <p>{{ translate('Create and publish content to see performance here.') }}</p>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.create.post') }}">{{ translate('Create Post') }}</a>
        </div>
    @else
        <div class="gb-list">
            @foreach ($data['top_content'] as $post)
                <a class="gb-row" href="{{ route('user.social.post.show', $post->uid) }}">
                    <span class="gb-row-icon gb-kpi-purple"><i class="bi bi-send"></i></span>
                    <span class="gb-row-body">
                        <span class="gb-row-title">{{ \Illuminate\Support\Str::limit($post->content ?: translate('Media post'), 60) }}</span>
                        <span class="gb-row-sub">
                            {{ ucfirst($post->account?->platform?->name ?? translate('Social')) }}
                            · {{ $post->created_at->diffForHumans() }}
                        </span>
                    </span>
                    @if ($post->postAnalytic)
                        <span class="gb-row-end">
                            <span class="gb-badge gb-badge-green">{{ (int) ($post->postAnalytic->likes + $post->postAnalytic->shares) }} {{ translate('eng.') }}</span>
                        </span>
                    @endif
                </a>
            @endforeach
        </div>
    @endif
</div>

{{-- Quick actions --}}
<div class="gb-quick-actions-row">
    <a class="gb-btn gb-btn-outline" href="{{ route('user.create.post') }}"><i class="bi bi-send"></i> {{ translate('Post') }}</a>
    <a class="gb-btn gb-btn-outline" href="{{ route('user.store.product.create') }}"><i class="bi bi-plus-box"></i> {{ translate('Product') }}</a>
    <a class="gb-btn gb-btn-outline" href="{{ route('user.copilot.index') }}"><i class="bi bi-robot"></i> {{ translate('Ask AI') }}</a>
</div>

@endsection

