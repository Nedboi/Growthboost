@extends('layouts.gbapp')

@section('content')
@php
    $images = is_array($product->images) ? array_values(array_filter($product->images)) : [];
    $mainImage = $images[0] ?? $product->image_url ?? null;
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ $product->name }}</h1>
        <p class="gb-page-sub">{{ $product->sku ? 'SKU '.$product->sku : ($product->category ?: translate('Product')) }}</p>
    </div>
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.store.index') }}"><i class="bi bi-arrow-left"></i> {{ translate('Back') }}</a>
</div>

<div class="gb-card">
    @if ($mainImage)
        <img src="{{ $mainImage }}" alt="{{ $product->name }}" data-fallback="{{ get_default_img() }}"
             data-gb-lightbox="{{ $mainImage }}"
             style="width:100%;border-radius:13px;aspect-ratio:4/3;object-fit:cover;margin-bottom:13px" />
    @else
        <div class="gb-media-thumb gb-avatar-placeholder" style="width:100%;height:190px;border-radius:13px;display:flex;align-items:center;justify-content:center;margin-bottom:13px;font-size:38px;color:var(--text-light)">
            <i class="bi bi-box-seam"></i>
        </div>
    @endif

    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <div class="gb-product-price" style="font-size:21px">{{ $money($product->price) }}
            @if ($product->regular_price && $product->regular_price > $product->price)
                <span class="gb-text-sm gb-text-muted" style="text-decoration:line-through">{{ $money($product->regular_price) }}</span>
            @endif
        </div>
        <span class="gb-badge {{ $product->status === 'active' ? 'gb-badge-green' : 'gb-badge-gray' }}">{{ ucfirst($product->status) }}</span>
    </div>

    <div class="gb-stat-grid" style="margin-top:13px">
        <div class="gb-stat-box">
            <div class="gb-sb-value">{{ number_format($product->stock) }}</div>
            <div class="gb-sb-label">{{ translate('In stock') }}</div>
        </div>
        <div class="gb-stat-box">
            <div class="gb-sb-value">{{ number_format($product->total_sold) }}</div>
            <div class="gb-sb-label">{{ translate('Sold') }}</div>
        </div>
        <div class="gb-stat-box">
            <div class="gb-sb-value">{{ number_format($product->views) }}</div>
            <div class="gb-sb-label">{{ translate('Views') }}</div>
        </div>
    </div>

    @if ($product->stock <= 10)
        <div class="gb-alert gb-alert-warning" style="margin-bottom:13px">
            <i class="bi bi-exclamation-triangle"></i>
            {{ translate('Stock is running low — update inventory or restock.') }}
        </div>
    @endif

    @if ($product->description)
        <p class="gb-rec-text">{!! nl2br(e($product->description)) !!}</p>
    @endif

    <div class="gb-rec-actions">
        <a class="gb-btn" href="{{ route('user.store.product.edit', $product->id) }}">
            <i class="bi bi-pencil"></i> {{ translate('Edit Product') }}
        </a>
        @if ($product->slug)
            <button class="gb-btn gb-btn-outline" type="button"
                    data-share-url="{{ $product->getRouteToSite() }}"
                    data-share-title="{{ $product->name }}">
                <i class="bi bi-share"></i> {{ translate('Share') }}
            </button>
        @endif
    </div>
</div>

{{-- Inventory update --}}
<div class="gb-card">
    <div class="gb-section-head"><div class="gb-section-title">{{ translate('Inventory') }}</div></div>
    <form method="post" action="{{ route('user.store.product.inventory', $product->id) }}" data-gb-loading
          style="display:flex;gap:9px;align-items:flex-end;flex-wrap:wrap">
        @csrf
        <div class="gb-field" style="flex:1;min-width:140px;margin-bottom:0">
            <label class="gb-label" for="stock">{{ translate('Stock quantity') }}</label>
            <input class="gb-input" type="number" id="stock" name="stock" min="0" max="10000000" required
                   value="{{ old('stock', $product->stock) }}" />
        </div>
        <button class="gb-btn" type="submit" data-loading-text="{{ translate('Saving…') }}">
            <i class="bi bi-check2"></i> {{ translate('Update') }}
        </button>
    </form>
    @error('stock')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
    <p class="gb-hint-text">{{ translate('Changes persist immediately in your store catalogue.') }}</p>
</div>

@endsection