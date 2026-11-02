@extends('layouts.gbapp')

@section('content')
@php
    $statusBadge = [
        '0' => ['gb-badge-gray', translate('Queued')],
        '1' => ['gb-badge-green', translate('Published')],
        '2' => ['gb-badge-red', translate('Failed')],
        '3' => ['gb-badge-blue', translate('Scheduled')],
    ];
    $badge = $statusBadge[$post->status] ?? ['gb-badge-gray', translate('Queued')];
    $files = $post->file;
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('Edit Content') }}</h1>
        <p class="gb-page-sub">{{ translate('Update the caption, link or schedule') }}</p>
    </div>
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.content.index') }}"><i class="bi bi-arrow-left"></i> {{ translate('Back') }}</a>
</div>

<div class="gb-card">
    <div class="gb-media-meta" style="margin-bottom:12px">
        <span class="gb-badge {{ $badge[0] }}">{{ $badge[1] }}</span>
        <span class="gb-badge gb-badge-gray">{{ ucfirst($post->account?->platform?->name ?? translate('Social')) }}</span>
        <span>{{ $post->created_at->format('d M Y, H:i') }}</span>
    </div>

    @if ($files->isNotEmpty())
        <div class="gb-post-media {{ $files->count() > 1 ? 'is-multi' : 'is-single' }}" style="margin-bottom:13px">
            @foreach ($files as $file)
                @php $fileURL = imageURL($file, 'post', true); @endphp
                @if (!isValidVideoUrl($fileURL))
                    <img src="{{ $fileURL }}" alt="" data-fallback="{{ get_default_img() }}" data-gb-lightbox="{{ $fileURL }}" />
                @else
                    <video src="{{ $fileURL }}" controls playsinline style="width:100%;border-radius:11px"></video>
                @endif
            @endforeach
        </div>
        <p class="gb-hint-text" style="margin-bottom:12px">{{ translate('Media attached to this post cannot be replaced here — create a new post to change media.') }}</p>
    @endif

    <form method="post" action="{{ route('user.content.mobile.update', $post->id) }}" data-gb-loading>
        @csrf
        <div class="gb-field">
            <label class="gb-label" for="content">{{ translate('Caption') }}</label>
            <textarea class="gb-textarea" id="content" name="content" data-autogrow maxlength="5000"
                      placeholder="{{ translate('Write your caption…') }}">{{ old('content', $post->content) }}</textarea>
            @error('content')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div class="gb-field">
            <label class="gb-label" for="link">{{ translate('Link (optional)') }}</label>
            <input class="gb-input" type="url" id="link" name="link" maxlength="2000"
                   value="{{ old('link', $post->link) }}" placeholder="https://…" />
            <span class="gb-hint-text">{{ translate('A URL attached to this post.') }}</span>
            @error('link')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        @if ($canSchedule)
            <div class="gb-field">
                <label class="gb-label" for="schedule_date">{{ translate('Schedule date & time') }}</label>
                <input class="gb-input" type="datetime-local" id="schedule_date" name="schedule_date"
                       value="{{ old('schedule_date', $post->schedule_time && $post->status === '3' ? \Illuminate\Support\Carbon::parse($post->schedule_time)->format('Y-m-d\\TH:i') : '') }}" />
                <span class="gb-hint-text">{{ translate('Leave empty to keep the current schedule.') }}</span>
                @error('schedule_date')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>
        @else
            <div class="gb-alert gb-alert-warning" style="margin-bottom:14px">
                <i class="bi bi-lock"></i>
                {{ translate('Your current plan does not include scheduled publishing.') }}
            </div>
        @endif

        <button class="gb-btn gb-btn-block" type="submit" data-loading-text="{{ translate('Saving…') }}">
            <i class="bi bi-check2"></i> {{ translate('Save changes') }}
        </button>
    </form>
</div>

@if ($post->status !== '1')
    <div class="gb-card">
        <div class="gb-section-head"><div class="gb-section-title">{{ translate('Publishing') }}</div></div>
        <div class="gb-rec-actions">
            @if ($post->status === '2')
                <form method="post" action="{{ route('user.content.retry', $post->id) }}" data-gb-loading
                      data-confirm="{{ translate('Retry publishing now?') }}">
                    @csrf
                    <button class="gb-btn" type="submit"><i class="bi bi-arrow-repeat"></i> {{ translate('Retry publish') }}</button>
                </form>
            @elseif ($post->status !== '3')
                <form method="post" action="{{ route('user.content.publish', $post->id) }}" data-gb-loading
                      data-confirm="{{ translate('Publish this post now?') }}">
                    @csrf
                    <button class="gb-btn" type="submit"><i class="bi bi-send"></i> {{ translate('Publish now') }}</button>
                </form>
            @endif
            <form method="post" action="{{ route('user.content.duplicate', $post->id) }}" data-gb-loading>
                @csrf
                <button class="gb-btn gb-btn-outline" type="submit"><i class="bi bi-files"></i> {{ translate('Duplicate') }}</button>
            </form>
        </div>
        <p class="gb-hint-text">{{ translate('Publishing goes through the connected provider — status changes only after they confirm.') }}</p>
    </div>
@endif

@endsection
