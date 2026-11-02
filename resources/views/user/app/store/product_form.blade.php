@extends('layouts.gbapp')

@section('content')
@php
    $isEdit = $product->exists;
    $images = $isEdit && is_array($product->images) ? array_values(array_filter($product->images)) : [];
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ $isEdit ? translate('Edit Product') : translate('Add Product') }}</h1>
        <p class="gb-page-sub">{{ $isEdit ? translate('Update the product details') : translate('Create a product in your store') }}</p>
    </div>
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ $isEdit ? route('user.store.product.show', $product->id) : route('user.store.index') }}">
        <i class="bi bi-arrow-left"></i> {{ translate('Back') }}
    </a>
</div>

@if ($isEdit && $images)
    <div class="gb-post-media is-multi" style="margin-bottom:14px">
        @foreach ($images as $image)
            <img src="{{ $image }}" alt="" data-fallback="{{ get_default_img() }}" data-gb-lightbox="{{ $image }}" />
        @endforeach
    </div>
@endif

<form method="post"
      action="{{ $isEdit ? route('user.store.product.update', $product->id) : route('user.store.product.store') }}"
      enctype="multipart/form-data" data-gb-loading>
    @csrf

    <div class="gb-card">
        <div class="gb-field">
            <label class="gb-label" for="name">{{ translate('Product name') }} <span class="gb-required">*</span></label>
            <input class="gb-input" type="text" id="name" name="name" maxlength="255" required
                   value="{{ old('name', $product->name) }}" placeholder="{{ translate('e.g. Ankara Print T-Shirt') }}" />
            @error('name')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div class="gb-field">
            <label class="gb-label" for="description">{{ translate('Description') }}</label>
            <textarea class="gb-textarea" id="description" name="description" data-autogrow maxlength="5000"
                      placeholder="{{ translate('Describe the product…') }}">{{ old('description', $product->description) }}</textarea>
            @error('description')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:11px">
            <div class="gb-field">
                <label class="gb-label" for="price">{{ translate('Price') }} <span class="gb-required">*</span></label>
                <input class="gb-input" type="number" id="price" name="price" min="0" step="0.01" required
                       value="{{ old('price', $product->price) }}" />
                @error('price')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>
            <div class="gb-field">
                <label class="gb-label" for="stock">{{ translate('Stock') }}</label>
                <input class="gb-input" type="number" id="stock" name="stock" min="0"
                       value="{{ old('stock', $product->stock ?? 0) }}" />
                @error('stock')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>
        </div>

        <div class="gb-field">
            <label class="gb-label" for="category">{{ translate('Category') }}</label>
            <input class="gb-input" type="text" id="category" name="category" maxlength="100"
                   value="{{ old('category', $product->category) }}" placeholder="{{ translate('e.g. Apparel') }}" />
            @error('category')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div class="gb-field">
            <label class="gb-label" for="status">{{ translate('Status') }}</label>
            <select class="gb-select" id="status" name="status">
                @foreach (['active', 'inactive', 'draft', 'archived'] as $state)
                    <option value="{{ $state }}" {{ old('status', $product->status ?? 'active') === $state ? 'selected' : '' }}>
                        {{ ucfirst($state) }}
                    </option>
                @endforeach
            </select>
            @error('status')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div class="gb-field">
            <label class="gb-label" for="image">{{ $isEdit ? translate('Replace image') : translate('Product image') }}</label>
            <input class="gb-input" type="file" id="image" name="image" accept="image/*" />
            <span class="gb-hint-text">{{ translate('JPG, PNG, WEBP or GIF up to 4 MB.') }}</span>
            @error('image')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <button class="gb-btn gb-btn-block" type="submit" data-loading-text="{{ translate('Saving…') }}">
            <i class="bi bi-check2"></i> {{ $isEdit ? translate('Save changes') : translate('Add product') }}
        </button>
        <p class="gb-hint-text">{{ translate('Saved directly to your store catalogue.') }}</p>
    </div>
</form>

@endsection
