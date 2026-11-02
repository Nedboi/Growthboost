@extends('layouts.gbapp')

@section('content')
@php
    $isEdit = $post->exists;
    $catLabels = [
        'general' => translate('Discussion'), 'question' => translate('Question'), 'tip' => translate('Tip / Tutorial'),
        'showcase' => translate('Design showcase'), 'success_story' => translate('Success story'),
        'challenge' => translate('Challenge'),
    ];
    $existingMedia = $isEdit && is_array($post->media) ? array_values(array_filter($post->media)) : [];
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ $isEdit ? translate('Edit Post') : translate('New Post') }}</h1>
        <p class="gb-page-sub">{{ $isEdit ? translate('Update your community post') : translate('Share with other POD sellers') }}</p>
    </div>
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ $isEdit ? route('user.pod.post', $post->id) : route('user.pod.index') }}">
        <i class="bi bi-arrow-left"></i> {{ translate('Back') }}
    </a>
</div>

@if (!$isEdit && $groups->isEmpty())
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-people"></i></span>
            <h5>{{ translate('Join a group first') }}</h5>
            <p>{{ translate('You can post once you are an approved member of a group.') }}</p>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.pod.groups') }}">{{ translate('Discover groups') }}</a>
        </div>
    </div>
@else
    <form method="post"
          action="{{ $isEdit ? route('user.pod.update', $post->id) : route('user.pod.store') }}"
          enctype="multipart/form-data" data-gb-loading>
        @csrf

        <div class="gb-card">
            @if ($existingMedia)
                <div class="gb-post-media is-multi" style="margin-bottom:13px">
                    @foreach ($existingMedia as $src)
                        <img src="{{ $src }}" alt="" data-fallback="{{ get_default_img() }}" data-gb-lightbox="{{ $src }}" />
                    @endforeach
                </div>
                <p class="gb-hint-text" style="margin-bottom:12px">{{ translate('Existing media is kept. Create a new post to change images.') }}</p>
            @endif

            <div class="gb-field">
                <label class="gb-label" for="category">{{ translate('Post type') }} <span class="gb-required">*</span></label>
                <select class="gb-select" id="category" name="category" required>
                    @foreach ($catLabels as $key => $label)
                        <option value="{{ $key }}" {{ old('category', $post->category ?? 'general') === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                @error('category')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>

            @if (!$isEdit)
                <div class="gb-field">
                    <label class="gb-label" for="community_id">{{ translate('Group') }} <span class="gb-required">*</span></label>
                    <select class="gb-select" id="community_id" name="community_id" required>
                        <option value="">{{ translate('Choose a group') }}</option>
                        @foreach ($groups as $group)
                            <option value="{{ $group->id }}" {{ (int) old('community_id') === (int) $group->id ? 'selected' : '' }}>
                                {{ $group->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('community_id')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
                </div>
            @endif

            <div class="gb-field">
                <label class="gb-label" for="title">{{ translate('Title (optional)') }}</label>
                <input class="gb-input" type="text" id="title" name="title" maxlength="255"
                       value="{{ old('title', $post->title) }}" placeholder="{{ translate('Give your post a headline') }}" />
                @error('title')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>

            <div class="gb-field">
                <label class="gb-label" for="content">{{ translate('Content') }}</label>
                <textarea class="gb-textarea" id="content" name="content" data-autogrow maxlength="5000"
                          placeholder="{{ translate('Write something useful for other sellers…') }}">{{ old('content', $post->content) }}</textarea>
                <span class="gb-hint-text">{{ translate('Text, media or a product is required.') }}</span>
                @error('content')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>

            @if (!$isEdit)
                <div class="gb-field">
                    <label class="gb-label" for="media">{{ translate('Images / video (max 4)') }}</label>
                    <input class="gb-input" type="file" id="media" name="media[]" multiple accept="image/*,video/*" />
                    <span class="gb-hint-text">{{ translate('JPG, PNG, GIF, WEBP, MP4 or WEBM up to 8 MB each.') }}</span>
                    @error('media')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
                </div>

                @if ($products->isNotEmpty())
                    <div class="gb-field">
                        <label class="gb-label" for="product_id">{{ translate('Showcase a product (optional)') }}</label>
                        <select class="gb-select" id="product_id" name="product_id">
                            <option value="">{{ translate('No product') }}</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" {{ (int) old('product_id') === (int) $product->id ? 'selected' : '' }}>
                                    {{ $product->name }} — {{ \App\Services\Mobile\MobileDashboardService::formatMoney((float) $product->price) }}
                                </option>
                            @endforeach
                        </select>
                        @error('product_id')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
                    </div>
                @endif
            @endif

            <button class="gb-btn gb-btn-block" type="submit" data-loading-text="{{ translate('Publishing…') }}">
                <i class="bi bi-send"></i> {{ $isEdit ? translate('Save changes') : translate('Publish post') }}
            </button>
            <p class="gb-hint-text">{{ translate('Your post is only published once the server confirms it was saved.') }}</p>
        </div>
    </form>
@endif

@endsection

