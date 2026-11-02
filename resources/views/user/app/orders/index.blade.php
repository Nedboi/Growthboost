@extends('layouts.gbapp')

@section('content')
@php
    $tabs = ['all' => translate('All')] + array_combine($statuses, array_map('ucfirst', $statuses));
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('Orders') }}</h1>
        <p class="gb-page-sub">{{ translate('Fulfillment status and order history') }}</p>
    </div>
</div>

{{-- Status tabs --}}
<div class="gb-tabs">
    @foreach ($tabs as $key => $label)
        <a class="gb-tab {{ $status === $key ? 'is-active' : '' }}"
           href="{{ route('user.orders.index', array_filter(['status' => $key === 'all' ? null : $key, 'q' => $search ?: null])) }}">
            {{ $label }} <span class="gb-tab-count">{{ $key === 'all' ? $statusCounts->sum() : (int) ($statusCounts[$key] ?? 0) }}</span>
        </a>
    @endforeach
</div>

<form class="gb-search-wrap" method="get" action="{{ route('user.orders.index') }}">
    @if ($status !== 'all')<input type="hidden" name="status" value="{{ $status }}">@endif
    <i class="bi bi-search"></i>
    <input class="gb-input" type="search" name="q" value="{{ $search }}" placeholder="{{ translate('Search order number…') }}" />
</form>

@if ($orders->isEmpty())
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-receipt"></i></span>
            <h5>{{ ($search || $status !== 'all') ? translate('No matching orders') : translate('No orders yet') }}</h5>
            <p>{{ ($search || $status !== 'all')
                ? translate('Try a different search or filter.')
                : translate('Orders from your store will appear here once customers start buying.') }}</p>
            @if ($search || $status !== 'all')
                <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.orders.index') }}">{{ translate('Clear filters') }}</a>
            @else
                <a class="gb-btn gb-btn-sm" href="{{ route('user.store.index') }}">{{ translate('Go to Store') }}</a>
            @endif
        </div>
    </div>
@else
    @foreach ($orders as $order)
        @php
            $statusBadge = match ($order->status) {
                'delivered' => 'gb-badge-green',
                'shipped'   => 'gb-badge-blue',
                'processing'=> 'gb-badge-purple',
                'cancelled' => 'gb-badge-red',
                default     => 'gb-badge-amber',
            };
            $payment = $order->metadata['payment_status'] ?? ($order->metadata['payment'] ?? null);
            $itemNames = $order->items->map(fn ($i) => ($i->product?->name ?: translate('Item')).' ×'.$i->quantity)->take(2)->implode(', ');
            $moreCount = max(0, $order->items->count() - 2);
        @endphp
        <a class="gb-card gb-order-card" href="{{ route('user.orders.show', $order->id) }}" style="display:block">
            <div class="gb-order-top">
                <div style="min-width:0">
                    <div class="gb-order-no">{{ $order->order_number }}</div>
                    <span class="gb-text-sm gb-text-muted">{{ $order->created_at->format('d M Y, H:i') }}</span>
                </div>
                <div class="gb-order-amount">{{ $money($order->total_amount) }}</div>
            </div>
            <div class="gb-order-items gb-text-sm gb-text-muted">
                {{ $itemNames ?: translate('No line items') }}{{ $moreCount ? ' +'.$moreCount.' …' : '' }}
            </div>
            <div class="gb-order-foot">
                <span class="gb-badge {{ $statusBadge }}">{{ ucfirst($order->status) }}</span>
                @if ($payment)
                    <span class="gb-badge {{ in_array(strtolower((string) $payment), ['paid', 'complete', 'completed'], true) ? 'gb-badge-green' : 'gb-badge-gray' }}">
                        {{ translate('Payment') }}: {{ ucfirst($payment) }}
                    </span>
                @endif
                <span class="gb-text-sm gb-text-muted" style="margin-left:auto"><i class="bi bi-chevron-right"></i></span>
            </div>
        </a>
    @endforeach

    @if ($orders->hasPages())
        <div class="gb-pagination">
            @if ($orders->hasPrevPage())
                <a class="gb-page-link" href="{{ $orders->previousPageUrl() }}"><i class="bi bi-chevron-left"></i></a>
            @endif
            @for ($i = 1; $i <= $orders->lastPage(); $i++)
                @if ($i === $orders->currentPage())
                    <span class="gb-page-link is-active">{{ $i }}</span>
                @elseif (abs($i - $orders->currentPage()) <= 3 || $i === 1 || $i === $orders->lastPage())
                    <a class="gb-page-link" href="{{ $orders->url($i) }}">{{ $i }}</a>
                @endif
            @endfor
            @if ($orders->hasNextPage())
                <a class="gb-page-link" href="{{ $orders->nextPageUrl() }}"><i class="bi bi-chevron-right"></i></a>
            @endif
        </div>
    @endif
@endif

@endsection
