@extends('layouts.master')
@section('content')

    <div class="i-card-md">
        <div class="card-header flex-wrap gap-2">
            <h4 class="card-title">{{ translate('Review Product Draft') }}</h4>

            <a href="{{ route('user.social-import.index') }}" class="i-btn outline-secondary btn--md capsuled">
                <i class="bi bi-arrow-left"></i> {{ translate('Back to Library') }}
            </a>
        </div>

        <div class="card-body">

            {{-- "Needs confirmation" flags for every missing field --}}
            @if(!empty($missingFields))
                <div class="alert alert-warning d-flex align-items-start gap-2">
                    <i class="bi bi-exclamation-triangle fs-5"></i>
                    <div>
                        <strong>{{ translate('Needs confirmation') }}:</strong>
                        {{ implode(', ', array_map(fn ($f) => translate(ucfirst(str_replace('_', ' ', $f))), $missingFields)) }}
                        <div class="small">{{ translate('AI only extracted what was present in the post. Fill the flagged fields before publishing.') }}</div>
                    </div>
                </div>
            @endif

            {{-- AI explanation (never implies AI verified facts that were absent) --}}
            @if($draft->ai_explanation)
                <div class="alert alert-info d-flex align-items-start gap-2">
                    <i class="bi bi-stars fs-5"></i>
                    <div>{{ $draft->ai_explanation }}</div>
                </div>
            @endif

            {{-- Source post reference --}}
            @if($draft->socialContent)
                <div class="i-card-sm mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="fs-5">
                            @if($draft->socialContent->platform === 'instagram')<i class="bi bi-instagram"></i>
                            @elseif($draft->socialContent->platform === 'facebook')<i class="bi bi-facebook"></i>
                            @else<i class="bi bi-tiktok"></i>@endif
                        </span>
                        <strong>{{ translate('Imported from') }} {{ ucfirst($draft->socialContent->platform) }}</strong>
                        @if($draft->socialContent->permalink)
                            <a href="{{ $draft->socialContent->permalink }}" target="_blank" class="ms-auto small">
                                {{ translate('View original post') }} <i class="bi bi-box-arrow-up-right"></i>
                            </a>
                        @endif
                    </div>
                    @if($draft->socialContent->caption)
                        <p class="small text-muted mt-2 mb-0">{{ \Illuminate\Support\Str::limit($draft->socialContent->caption, 220) }}</p>
                    @endif
                </div>
            @endif

            <form action="{{ route('user.social-import.draft.update', $draft->id) }}" method="post" id="reviewForm">
                @csrf
                <input type="hidden" name="_method" value="POST">

                <div class="row g-3">
                    {{-- Media --}}
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ translate('Product Image') }}</label>
                        <div class="text-center bg-light rounded p-3 mb-2">
                            @if(($draft->images[0] ?? null) || $draft->socialContent?->thumbnail_url)
                                <img src="{{ $draft->images[0] ?? $draft->socialContent?->thumbnail_url }}"
                                     alt="{{ $draft->alt_text ?? translate('Product image') }}"
                                     class="img-fluid rounded" style="max-height:220px; object-fit:cover;"
                                     onerror="this.style.display='none'">
                            @else
                                <span class="text-muted"><i class="bi bi-image fs-1"></i></span>
                                <p class="small text-muted mt-2 mb-0">{{ translate('No image detected — please upload one.') }}</p>
                            @endif
                        </div>

                        @if($draft->media_source === 'needs_upload')
                            <div class="alert alert-warning py-2 small">
                                <i class="bi bi-exclamation-triangle"></i>
                                {{ translate('The platform only provides a temporary media link. Please upload your own product image before publishing.') }}
                            </div>
                        @elseif($draft->media_source === 'reference')
                            <p class="small text-muted"><i class="bi bi-info-circle"></i> {{ translate('Image shown as platform reference.') }}</p>
                        @endif

                        {{-- Confidence overview --}}
                        <div class="mt-3">
                            <h6 class="fw-semibold">{{ translate('AI Confidence') }}</h6>
                            @foreach(['name' => 'Name', 'price' => 'Price', 'category' => 'Category', 'brand' => 'Brand'] as $key => $label)
                                @php
                                    $score = (int) ($fieldStates[$key]['confidence'] ?? 0);
                                    $state = $fieldStates[$key]['state'] ?? 'missing';
                                    $barClass = $state === 'detected' ? 'bg-success' : ($state === 'inferred' ? 'bg-warning' : 'bg-danger');
                                @endphp
                                <div class="mb-2">
                                    <div class="d-flex justify-content-between small">
                                        <span>{{ translate($label) }}
                                            @if($state === 'missing')<i class="bi bi-exclamation-triangle text-danger"></i>@endif
                                        </span>
                                        <span>{{ $score }}%</span>
                                    </div>
                                    <div class="progress" style="height:6px;">
                                        <div class="progress-bar {{ $barClass }}" style="width:{{ $score }}%;"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- Editable fields — merchant can modify every AI-generated field --}}
                    <div class="col-md-8">
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label">{{ translate('Product Name') }} <span class="text-danger">*</span></label>
                                <input type="text" name="name" value="{{ old('name', $draft->name) }}" class="form-control" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ translate('Brand') }}</label>
                                <input type="text" name="brand" value="{{ old('brand', $draft->brand) }}" class="form-control">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">{{ translate('Price') }} <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0" name="price" value="{{ old('price', $draft->price) }}" class="form-control" required>
                                @if(empty($draft->price))
                                    <small class="text-danger"><i class="bi bi-exclamation-triangle"></i> {{ translate('Needs confirmation — AI never invents price.') }}</small>
                                @endif
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ translate('Currency') }}</label>
                                <select name="currency" class="form-select">
                                    <option value="" {{ empty($draft->currency) ? 'selected' : '' }}>{{ translate('Needs confirmation') }}</option>
                                    @foreach(['USD','NGN','EUR','GBP','JPY','CAD'] as $cur)
                                        <option value="{{ $cur }}" {{ ($draft->currency ?? '') === $cur ? 'selected' : '' }}>{{ $cur }}</option>
                                    @endforeach
                                </select>
                                @if(empty($draft->currency))
                                    <small class="text-danger"><i class="bi bi-exclamation-triangle"></i> {{ translate('Needs confirmation — currency was not detected.') }}</small>
                                @endif
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ translate('Category') }} <span class="text-danger">*</span></label>
                                <input type="text" name="category" value="{{ old('category', $draft->category) }}" class="form-control" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">{{ translate('Subcategory') }}</label>
                                <input type="text" name="subcategory" value="{{ old('subcategory', $draft->subcategory) }}" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ translate('SKU') }}</label>
                                <input type="text" name="sku" value="{{ old('sku', $draft->sku) }}" class="form-control"
                                       placeholder="{{ translate('Needs confirmation') }}">
                                @if(empty($draft->sku))
                                    <small class="text-danger"><i class="bi bi-exclamation-triangle"></i> {{ translate('Needs confirmation — AI never invents SKU.') }}</small>
                                @endif
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ translate('Stock') }}</label>
                                <input type="number" name="stock" value="{{ old('stock', $draft->stock) }}" class="form-control" min="0" placeholder="{{ translate('Not detected') }}">
                                @if($draft->stock === null)
                                    <small class="text-danger"><i class="bi bi-exclamation-triangle"></i> {{ translate('Needs confirmation — AI never invents stock.') }}</small>
                                @endif
                            </div>

                            <div class="col-12">
                                <label class="form-label">{{ translate('Product Video') }}</label>
                                @if($draft->video)
                                    <div class="mb-2">
                                        <video src="{{ $draft->video }}" controls preload="metadata" class="img-fluid rounded" style="max-height:220px;"></video>
                                    </div>
                                @endif
                                <input type="url" name="video" value="{{ old('video', $draft->video) }}" class="form-control" placeholder="{{ translate('Video URL from the post (auto-filled for video posts)') }}">
                                @if(empty($draft->video))
                                    <small class="text-muted">{{ translate('Only video posts carry a video URL — never invented.') }}</small>
                                @endif
                            </div>

                            <div class="col-12">
                                <label class="form-label">{{ translate('Description') }}</label>
                                <textarea name="description" rows="4" class="form-control">{{ old('description', $draft->description) }}</textarea>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">{{ translate('Detected Colours') }}</label>
                                <input type="text" name="colors_display" class="form-control"
                                       value="{{ !empty($draft->colors) ? implode(', ', (array) $draft->colors) : translate('Needs confirmation') }}" disabled>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">{{ translate('Detected Sizes') }}</label>
                                <input type="text" name="sizes_display" class="form-control"
                                       value="{{ ((array) $draft->sizes) ? implode(', ', (array) $draft->sizes) : translate('Needs confirmation') }}" disabled>
                            </div>

                            @if(!empty($draft->variants))
                                <div class="col-12">
                                    <label class="form-label">{{ translate('Inferred Variants') }} <span class="badge bg-warning text-dark">{{ translate('Inferred — confirm') }}</span></label>
                                    <ul class="list-group">
                                        @foreach(array_slice((array) $draft->variants, 0, 12) as $variant)
                                            <li class="list-group-item small">
                                                {{ implode(' / ', array_filter([$variant['size'] ?? null, $variant['color'] ?? null])) ?: translate('Variant') }}
                                                <span class="text-muted">— {{ translate('SKU/stock/price not set') }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div class="col-12">
                                <label class="form-label">{{ translate('Keywords') }}</label>
                                <input type="text" class="form-control" disabled
                                       value="{{ implode(', ', array_slice((array) $draft->keywords, 0, 12)) }}">
                            </div>

                            {{-- SEO section --}}
                            <div class="col-12">
                                <hr>
                                <h6 class="fw-semibold"><i class="bi bi-search"></i> {{ translate('SEO Optimization') }}</h6>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">{{ translate('SEO Title') }}</label>
                                <input type="text" name="seo_title" value="{{ old('seo_title', $draft->seo_title) }}" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">{{ translate('Image ALT Text') }}</label>
                                <input type="text" name="alt_text" value="{{ old('alt_text', $draft->alt_text) }}" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label">{{ translate('Meta Description') }}</label>
                                <textarea name="seo_description" rows="2" class="form-control">{{ old('seo_description', $draft->seo_description) }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Merchant actions: [Save Draft] [Create Product] [Cancel] --}}
                <div class="d-flex gap-2 justify-content-end mt-4 flex-wrap">
                    <a href="{{ route('user.social-import.draft.reject', $draft->id) }}"
                       onclick="return confirm('{{ translate('Cancel this draft?') }}')"
                       class="i-btn danger btn--md capsuled">
                        {{ translate('Cancel') }}
                    </a>
                    <button type="submit" class="i-btn outline-primary btn--md capsuled">
                        <i class="bi bi-save"></i> {{ translate('Save Draft') }}
                    </button>
                    <button type="button" id="publishBtn" class="i-btn primary btn--md capsuled">
                        <i class="bi bi-check-circle"></i> {{ translate('Create Product') }}
                    </button>
                </div>
            </form>

            {{-- Publish posts the same form to the publish endpoint --}}
            <form action="{{ route('user.social-import.draft.publish', $draft->id) }}" method="post" id="publishForm" class="d-none">
                @csrf
            </form>
        </div>
    </div>

@endsection

@push('script-push')
<script nonce="{{ csp_nonce() }}">
(function ($) {
    "use strict";

    $('#publishBtn').on('click', function () {
        // Copy current form values into hidden inputs so unsaved edits are published.
        var data = $('#reviewForm').serializeArray();
        var form = $('#publishForm');

        $.each(data, function (_, field) {
            if (field.name === '_token' || field.name === '_method') { return; }
            $('<input>').attr({ type: 'hidden', name: field.name, value: field.value }).appendTo(form);
        });

        form.submit();
    });
})(jQuery);
</script>
@endpush