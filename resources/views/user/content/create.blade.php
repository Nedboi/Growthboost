@extends('layouts.master')
@push('style-include')
    <link nonce="{{ csp_nonce() }}" href="{{ asset('assets/global/css/select2/select2.min.css') }}" rel="stylesheet" type="text/css" />
    <link nonce="{{ csp_nonce() }}" href="{{ asset('assets/global/css/datepicker/daterangepicker.css') }}" rel="stylesheet" type="text/css" />
@endpush
@section('content')
    <div class="i-card-md">
        <div class="card-header">
            <h4 class="card-title">{{ isset($content) ? translate('Edit Content') : translate('Create Content') }}</h4>
        </div>
        <div class="card-body">
            <form action="{{ isset($content) ? route('user.content.update', $content->uid) : route('user.content.store') }}" method="POST" id="contentForm" enctype="multipart/form-data">
                @csrf
                @if(isset($content))
                    @method('PUT')
                @endif

                <div class="row">
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="type" class="form-label">{{ translate('Content Type') }} <small class="text-danger">*</small></label>
                            <select class="select2" id="type" name="type" required>
                                <option value="product" {{ old('type', $content->type ?? '') === 'product' ? 'selected' : '' }}>
                                    {{ translate('Product') }}
                                </option>
                                <option value="blog" {{ old('type', $content->type ?? '') === 'blog' ? 'selected' : '' }}>
                                    {{ translate('Blog') }}
                                </option>
                                <option value="promotion" {{ old('type', $content->type ?? '') === 'promotion' ? 'selected' : '' }}>
                                    {{ translate('Promotion') }}
                                </option>
                                <option value="event" {{ old('type', $content->type ?? '') === 'event' ? 'selected' : '' }}>
                                    {{ translate('Event') }}
                                </option>
                                <option value="news" {{ old('type', $content->type ?? '') === 'news' ? 'selected' : '' }}>
                                    {{ translate('News') }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="title" class="form-label">{{ translate('Title') }} <small class="text-danger">*</small></label>
                            <input type="text" class="form-control" id="title" name="title" value="{{ old('title', $content->title ?? '') }}" required>
                        </div>
                    </div>
                </div>

                <div class="form-inner mb-3">
                    <label for="excerpt" class="form-label">{{ translate('Excerpt / Short Description') }}</label>
                    <textarea class="form-control" id="excerpt" name="excerpt" rows="2">{{ old('excerpt', $content->excerpt ?? '') }}</textarea>
                </div>

                <div class="form-inner mb-3">
                    <label for="content" class="form-label">{{ translate('Content') }} <small class="text-danger">*</small></label>
                    <textarea class="form-control" id="content" name="content" rows="6" required>{{ old('content', $content->content ?? '') }}</textarea>
                </div>

                <div class="row">
                    <div class="col-lg-4">
                        <div class="form-inner mb-3">
                            <label for="price" class="form-label">{{ translate('Price') }}</label>
                            <input type="number" class="form-control" id="price" name="price" value="{{ old('price', $content->price ?? '') }}" step="0.01">
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="form-inner mb-3">
                            <label for="sku" class="form-label">{{ translate('SKU') }}</label>
                            <input type="text" class="form-control" id="sku" name="sku" value="{{ old('sku', $content->sku ?? '') }}">
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="form-inner mb-3">
                            <label for="url" class="form-label">{{ translate('External URL') }}</label>
                            <input type="url" class="form-control" id="url" name="url" value="{{ old('url', $content->url ?? '') }}">
                        </div>
                    </div>
                </div>

                <div class="form-inner mb-3">
                    <label for="tags" class="form-label">{{ translate('Tags (comma separated)') }}</label>
                    <input type="text" class="form-control" id="tags" name="tags" value="{{ old('tags', $content->tags ? implode(', ', $content->tags) : '') }}">
                </div>

                <hr>

                <h5 class="mb-3">{{ translate('Publish To Platforms') }}</h5>
                <p class="text-muted small mb-3">{{ translate('Select which platforms you want to publish this content to.') }}</p>

                @foreach(['facebook', 'instagram', 'linkedin', 'twitter', 'tiktok', 'youtube'] as $platform)
                    <div class="form-check mb-2">
                        <input class="form-check-input platform-checkbox" type="checkbox" name="platforms[]" value="{{ $platform }}" id="platform_{{ $platform }}" {{ in_array($platform, old('platforms', [])) ? 'checked' : '' }}>
                        <label class="form-check-label" for="platform_{{ $platform }}">
                            <strong>{{ ucfirst($platform) }}</strong>
                            @if(in_array($platform, ['facebook', 'instagram', 'linkedin', 'twitter', 'tiktok', 'youtube']))
                                <span class="text-muted small">({{ ucfirst($platform) }} {{ $platform === 'tiktok' ? ' (video)' : '' }})</span>
                            @endif
                        </label>
                    </div>
                @endforeach

                @foreach(['website_blog', 'website_product', 'website_news'] as $websitePlatform)
                    <div class="form-check mb-2">
                        <input class="form-check-input platform-checkbox" type="checkbox" name="platforms[]" value="{{ $websitePlatform }}" id="platform_{{ $websitePlatform }}" {{ in_array($websitePlatform, old('platforms', [])) ? 'checked' : '' }}>
                        <label class="form-check-label" for="platform_{{ $websitePlatform }}">
                            <strong>{{ ucfirst(str_replace('website_', 'Website ', $websitePlatform)) }}</strong>
                        </label>
                    </div>
                @endforeach

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="auto_publish" id="auto_publish" value="1" checked>
                    <label class="form-check-label" for="auto_publish">
                        <strong>{{ translate('Auto Publish') }}</strong>
                    </label>
                </div>

                <p class="text-muted small">{{ translate('If unchecked, content will be saved as draft for later review.') }}</p>

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('user.content.index') }}" class="i-btn btn--md capsuled">
                        {{ translate('Cancel') }}
                    </a>
                    @if(isset($content))
                        <button type="submit" class="i-btn btn--md btn--primary">
                            {{ translate('Update') }}
                        </button>
                    @else
                        <button type="submit" class="i-btn btn--md btn--primary">
                            <i class="bi bi-send"></i> {{ translate('Publish') }}
                        </button>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endsection

@push('script-include')
    <script nonce="{{ csp_nonce() }}" src="{{ asset('assets/global/js/select2/select2.full.min.js') }}"></script>
    <script nonce="{{ csp_nonce() }}" src="{{ asset('assets/global/js/ckeditor/ckeditor.min.js') }}"></script>
@endpush

@push('script-push')
<script nonce="{{ csp_nonce() }}">
(function($){
    "use strict";

    $('.select2').select2({
        placeholder: "{{ translate('Select Option') }}",
        allowClear: true
    });

    CKEDITOR.replace('content', {
        height: 300,
        toolbar: [
            ['Bold', 'Italic', 'Underline'],
            ['NumberedList', 'BulletedList', 'BlockQuote'],
            ['Link', 'Unlink'],
            ['Image', 'HorizontalRule'],
            ['RemoveFormat']
        ]
    });

    $('#type').on('change', function() {
        var type = $(this).val();
        if (type === 'product') {
            $('#price, #sku').prop('required', true);
        } else {
            $('#price, #sku').prop('required', false);
        }
    });

    $('#contentForm').on('submit', function(e) {
        if (CKEDITOR.instances.content) {
            CKEDITOR.instances.content.updateElement();
        }
    });
})(jQuery);
</script>
@endpush