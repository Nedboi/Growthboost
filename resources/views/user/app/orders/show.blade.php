@extends('layouts.gbapp')

@section('content')
@php
    $statusBadge = match ($order->status) {
        'delivered' => 'gb-badge-green',
        'shipped'   => 'gb-badge-blue',
        'processing'=> 'gb-badge-purple',
        'cancelled' => 'gb-badge-red',
        default     => 'gb-badge-amber',
    };
    $payment = $order->metadata['payment_status'] ?? ($order->metadata['payment'] ?? null);
    $paymentBadge = $payment && in_array(strtolower((string) $payment), ['paid', 'complete', 'completed'], true)
        ? 'gb-badge-green' : 'gb-badge-gray';
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ $order->order_number }}</h1>
        <p class="gb-page-sub">{{ $order->created_at->format('d M Y, H:i') }} · {{ ucfirst($order->source ?? 'store') }}</p>
    </div>
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.orders.index') }}"><i class="bi bi-arrow-left"></i> {{ translate('Back') }}</a>
</div>

<div class="gb-card">
    <div class="gb-media-meta" style="margin-bottom:12px">
        <span class="gb-badge {{ $statusBadge }}">{{ ucfirst($order->status) }}</span>
        <span class="gb-badge {{ $paymentBadge }}">{{ translate('Payment') }}: {{ $payment ? ucfirst($payment) : translate('Not tracked') }}</span>
        @if ($order->customer?->name)
            <span class="gb-badge gb-badge-gray"><i class="bi bi-person"></i> {{ $order->customer->name }}</span>
        @endif
    </div>

    <div class="gb-section-head"><div class="gb-section-title">{{ translate('Items') }}</div></div>
    @if ($order->items->isEmpty())
        <p class="gb-hint-text">{{ translate('No line items recorded for this order.') }}</p>
    @else
        <div class="gb-list">
            @foreach ($order->items as $item)
                <div class="gb-row">
                    @if ($item->product)
                        <img class="gb-row-thumb" src="{{ $item->product->image_url ?? get_default_img() }}" alt=""
                             data-fallback="{{ get_default_img() }}" />
                    @else
                        <span class="gb-row-icon gb-kpi-blue"><i class="bi bi-box"></i></span>
                    @endif
                    <span class="gb-row-body">
                        <span class="gb-row-title">{{ $item->product?->name ?: translate('Deleted product') }}</span>
                        <span class="gb-row-sub">{{ $item->quantity }} × {{ $money($item->unit_price) }}</span>
                    </span>
                    <span class="gb-row-end gb-fw-600" style="color:var(--gb-navy)">{{ $money($item->total_price) }}</span>
                </div>
            @endforeach
        </div>
    @endif

    <div style="margin-top:13px;border-top:1px solid var(--gb-border);padding-top:11px">
        <div class="gb-order-top"><span class="gb-text-sm">{{ translate('Subtotal') }}</span><span class="gb-fw-600">{{ $money($order->subtotal) }}</span></div>
        <div class="gb-order-top"><span class="gb-text-sm">{{ translate('Shipping') }}</span><span class="gb-fw-600">{{ $money($order->shipping) }}</span></div>
        <div class="gb-order-top"><span class="gb-text-sm">{{ translate('Tax') }}</span><span class="gb-fw-600">{{ $money($order->tax) }}</span></div>
        <div class="gb-order-top" style="margin-top:5px">
            <span class="gb-section-title">{{ translate('Total') }}</span>
            <span class="gb-order-amount">{{ $money($order->total_amount) }} <span class="gb-text-sm gb-text-muted">{{ $order->currency }}</span></span>
        </div>
    </div>
</div>

{{-- Fulfillment update --}}
@if ($order->status !== 'cancelled')
    <div class="gb-card">
        <div class="gb-section-head"><div class="gb-section-title">{{ translate('Fulfillment') }}</div></div>
        <form method="post" action="{{ route('user.orders.status', $order->id) }}" data-gb-loading>
            @csrf
            <div class="gb-field">
                <label class="gb-label" for="status">{{ translate('Update status') }}</label>
                <select class="gb-select" id="status" name="status" required>
                    @foreach ($statuses as $state)
                        <option value="{{ $state }}" {{ $order->status === $state ? 'selected' : '' }}>{{ ucfirst($state) }}</option>
                    @endforeach
                </select>
                <span class="gb-hint-text">{{ translate('Payment status is tracked separately and is not changed here.') }}</span>
            </div>
            <button class="gb-btn gb-btn-block" type="submit"
                    data-confirm="{{ translate('Change this order\u2019s fulfillment status? This is visible to the customer.') }}"
                    data-loading-text="{{ translate('Updating…') }}">
                <i class="bi bi-truck"></i> {{ translate('Update status') }}
            </button>
        </form>
        @error('status')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
    </div>
@endif

@endsection
