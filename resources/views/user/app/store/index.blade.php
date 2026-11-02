@extends('layouts.gbapp')

@section('content')
@php
    $statusMap = [
        'connected'    => ['gb-badge-green', translate('Connected')],
        'pending'      => ['gb-badge-amber', translate('Pending')],
        'error'        => ['gb-badge-red', translate('Error')],
        'disconnected' => ['gb-badge-gray', translate('Disconnected')],
    ];
    $storeBadge = $statusMap[$store->status ?? ''] ?? ['gb-badge-gray', translate('Not connected')];
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('Store') }}</h1>
        <p class="gb-page-sub">{{ translate('Products, inventory and store connection') }}</p>
    </div>
    <a class="gb-btn gb-btn-sm" href="{{ route('user.store.product.create') }}"><i class="bi bi-plus-lg"></i> {{ translate('Add') }}</a>
</div>

{{-- Store identity --}}
@if ($store)
    <div class="gb-card gb-store-summary" style="background:linear-gradient(135deg,var(--gb-navy),#233b7d);color:#fff;border:none">
        <div style="display:flex;gap:12px;align-items:flex-start">
            <span class="gb-ss-icon" style="background:rgba(255,255,255,.14);width:46px;height:46px;border-radius:13px;display:flex;align-items:center;justify-content:center;font-size:21px">
                <i class="bi bi-shop"></i>
            </span>
            <div style="flex:1;min-width:0">
                <div class="gb-ss-name">{{ $store->name }}</div>
                <div class="gb-ss-sub" style="word-break:break-all">{{ $store->website_url }}</div>
                <div class="gb-ss-stats">
                    <span class="gb-badge {{ $storeBadge[0] }}">{{ $storeBadge[1] }}</span>
                    <span>{{ $store->connector_type }}</span>
                    <span>{{ $store->last_sync_at ? translate('Synced ').$store->last_sync_at->diffForHumans() : translate('Never synced') }}</span>
                </div>
            </div>
        </div>
        @if ($store->status === 'error' && $store->last_error_message)
            <div class="gb-alert gb-alert-danger" style="margin-top:11px;background:rgba(255,255,255,.14);color:#fff">
                <i class="bi bi-exclamation-triangle"></i> {{ $store->last_error_message }}
            </div>
        @endif
        <div class="gb-rec-actions" style="margin-top:13px">
            <a class="gb-btn gb-btn-sm" style="background:#fff;color:var(--gb-navy)" href="{{ $store->website_url }}" target="_blank" rel="noopener">
                <i class="bi bi-box-arrow-up-right"></i> {{ translate('View Store') }}
            </a>
            <a class="gb-btn gb-btn-sm gb-btn-outline" style="background:rgba(255,255,255,.14);color:#fff;border-color:rgba(255,255,255,.3)" href="{{ route('user.connected-websites.index') }}">
                <i class="bi bi-gear"></i> {{ translate('Manage Store') }}
            </a>
            <form method="post" action="{{ route('user.store.sync', $store->id) }}" data-gb-loading
                  data-confirm="{{ translate('Sync products, categories and media from the store now?') }}">
                @csrf
                <button class="gb-btn gb-btn-sm gb-btn-ghost" type="submit" style="background:rgba(255,255,255,.14);color:#fff">
                    <i class="bi bi-arrow-repeat"></i> {{ translate('Sync now') }}
                </button>
            </form>
            <button class="gb-btn gb-btn-sm gb-btn-outline" style="background:rgba(255,255,255,.14);color:#fff;border-color:rgba(255,255,255,.3)"
                    type="button"
                    data-share-url="{{ $store->website_url }}"
                    data-share-title="{{ $store->name }}">
                <i class="bi bi-share"></i> {{ translate('Share Store') }}
            </button>
        </div>
    </div>
@else
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-shop-window"></i></span>
            <h5>{{ translate('No store connected yet') }}</h5>
            <p>{{ translate('Connect your store (e.g. Nazmart) to sync products and track orders here.') }}</p>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.connected-websites.create') }}">{{ translate('Connect store') }}</a>
        </div>
    </div>
@endif

{{-- Stats --}}
<div class="gb-stat-grid">
    <div class="gb-stat-box">
        <div class="gb-sb-value">{{ $stats['revenue'] ?? '—' }}</div>
        <div class="gb-sb-label">{{ translate('Revenue (30d)') }}</div>
    </div>
    <div class="gb-stat-box">
        <div class="gb-sb-value">{{ number_format($stats['orders'] ?? 0) }}</div>
        <div class="gb-sb-label">{{ translate('Orders (30d)') }}</div>
    </div>
    <div class="gb-stat-box">
        <div class="gb-sb-value">{{ number_format($stats['product_count'] ?? 0) }}</div>
        <div class="gb-sb-label">{{ translate('Products') }}</div>
    </div>
</div>

<div class="gb-rec-actions" style="margin-bottom:14px">
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.orders.index') }}">
        <i class="bi bi-receipt"></i> {{ translate('All orders (').number_format($stats['orders_total'] ?? 0).')' }}
    </a>
    <a class="gb-btn gb-btn-sm" href="{{ route('user.store.product.create') }}">
        <i class="bi bi-plus-box"></i> {{ translate('Add Product') }}
    </a>
</div>

{{-- Search + filters --}}
<form class="gb-search-wrap" method="get" action="{{ route('user.store.index') }}">
    @if ($filter)<input type="hidden" name="filter" value="{{ $filter }}">@endif
    <i class="bi bi-search"></i>
    <input class="gb-input" type="search" name="q" value="{{ $search }}" placeholder="{{ translate('Search products…') }}" />
</form>

<div class="gb-tabs">
    <a class="gb-tab {{ !$filter ? 'is-active' : '' }}" href="{{ route('user.store.index', array_filter(['q' => $search])) }}">
        {{ translate('All') }}
    </a>
    <a class="gb-tab {{ $filter === 'low-stock' ? 'is-active' : '' }}" href="{{ route('user.store.index', array_filter(['filter' => 'low-stock', 'q' => $search])) }}">
        {{ translate('Low stock') }}
    </a>
</div>

{{-- Top products --}}
@if ($topProducts->isNotEmpty())
    <div class="gb-card">
        <div class="gb-section-head"><div class="gb-section-title">{{ translate('Top products') }}</div></div>
        <div class="gb-list">
            @foreach ($topProducts as $product)
                <a class="gb-row" href="{{ route('user.store.product.show', $product->id) }}">
                    <img class="gb-row-thumb" src="{{ $product->image_url ?? get_default_img() }}" alt=""
                         data-fallback="{{ get_default_img() }}" />
                    <span class="gb-row-body">
                        <span class="gb-row-title">{{ $product->name }}</span>
                        <span class="gb-row-sub">
                            {{ $money($product->price) }} · {{ $product->total_sold }} {{ translate('sold') }}
                            · {{ $product->stock }} {{ translate('in stock') }}
                        </span>
                    </span>
                    <span class="gb-row-end">
                        @if ($product->stock <= 10)<span class="gb-badge gb-badge-amber">{{ translate('Low') }}</span>@endif
                        <i class="bi bi-chevron-right"></i>
                    </span>
                </a>
            @endforeach
        </div>
    </div>
@endif

{{-- Product catalogue --}}
<div class="gb-section-head" style="margin-top:6px">
    <div class="gb-section-title">{{ translate('Products') }}</div>
    <span class="gb-hint-text">{{ number_format($products->total()) }} {{ translate('total') }}</span>
</div>

@if ($products->isEmpty())
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-box-seam"></i></span>
            <h5>{{ $search || $filter ? translate('No matching products') : translate('No products yet') }}</h5>
            <p>{{ $search || $filter
                ? translate('Try a different search or clear the filter.')
                : translate('Add your first product or sync your connected store.') }}</p>
            @if ($search || $filter)
                <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.store.index') }}">{{ translate('Clear') }}</a>
            @else
                <a class="gb-btn gb-btn-sm" href="{{ route('user.store.product.create') }}">{{ translate('Add Product') }}</a>
            @endif
        </div>
    </div>
@else
    <div class="gb-product-grid">
        @foreach ($products as $product)
            <a class="gb-product-card" href="{{ route('user.store.product.show', $product->id) }}">
                <img src="{{ $product->image_url ?? get_default_img() }}" alt="{{ $product->name }}"
                     data-fallback="{{ get_default_img() }}" />
                <div class="gb-pc-body">
                    <div class="gb-product-name">{{ $product->name }}</div>
                    <div class="gb-product-price">{{ $money($product->price) }}</div>
                    <div class="gb-product-stock">
                        {{ $product->stock }} {{ translate('in stock') }}
                        @if ($product->status !== 'active') · <span class="gb-badge gb-badge-gray">{{ ucfirst($product->status) }}</span>
                        @elseif ($product->stock <= 10) · <span class="gb-badge gb-badge-amber">{{ translate('Low') }}</span>
                        @endif
                    </div>
                </div>
            </a>
        @endforeach
    </div>

    @if ($products->hasPages())
        <div class="gb-pagination">
            @if ($products->hasPrevPage())
                <a class="gb-page-link" href="{{ $products->previousPageUrl() }}"><i class="bi bi-chevron-left"></i></a>
            @endif
            @for ($i = 1; $i <= $products->lastPage(); $i++)
                @if ($i === $products->currentPage())
                    <span class="gb-page-link is-active">{{ $i }}</span>
                @elseif (abs($i - $products->currentPage()) <= 2 || $i === 1 || $i === $products->lastPage())
                    <a class="gb-page-link" href="{{ $products->url($i) }}">{{ $i }}</a>
                @endif
            @endfor
            @if ($products->hasNextPage())
                <a class="gb-page-link" href="{{ $products->nextPageUrl() }}"><i class="bi bi-chevron-right"></i></a>
            @endif
        </div>
    @endif
@endif

@endsection

