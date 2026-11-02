@extends('layouts.gbapp')

@section('content')
<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('New Social Post') }}</h1>
        <p class="gb-page-sub">{{ translate('Publish now or schedule for later') }}</p>
    </div>
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.content.index') }}"><i class="bi bi-arrow-left"></i> {{ translate('Back') }}</a>
</div>

@if ($platforms->isEmpty())
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-plug"></i></span>
            <h5>{{ translate('No connected accounts') }}</h5>
            <p>{{ translate('Connect a social account (and activate it on your plan) before creating posts.') }}</p>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.social.account.list') }}">{{ translate('Connect account') }}</a>
        </div>
    </div>
@else
    <form method="post" action="{{ route('user.create.post.store') }}" enctype="multipart/form-data" data-gb-loading>
        @csrf

        {{-- Accounts --}}
        <div class="gb-card">
            <div class="gb-section-head"><div class="gb-section-title">{{ translate('Accounts') }}</div></div>
            @foreach ($platforms as $platform)
                <p class="gb-label" style="margin-bottom:7px">{{ $platform->name }}</p>
                <div style="display:flex;flex-direction:column;gap:7px;margin-bottom:12px">
                    @foreach ($platform->accounts as $acct)
                        <label class="gb-row" style="border:1px solid var(--gb-border);border-radius:11px;cursor:pointer">
                            <input type="checkbox" name="account_id[]" value="{{ $acct->id }}"
                                   style="width:18px;height:18px;accent-color:var(--gb-purple)"
                                   {{ in_array($acct->id, old('account_id', [])) ? 'checked' : '' }} />
                            <img class="gb-row-thumb" style="width:34px;height:34px;border-radius:50%"
                                 src="{{ @$acct->account_information->avatar ?: get_default_img() }}"
                                 alt="" data-fallback="{{ get_default_img() }}" />
                            <span class="gb-row-body">
                                <span class="gb-row-title">{{ @$acct->account_information->name ?: $acct->name }}</span>
                                <span class="gb-row-sub">{{ $platform->name }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            @endforeach
            @error('account_id')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        {{-- Post type --}}
        <div class="gb-card">
            <div class="gb-section-head"><div class="gb-section-title">{{ translate('Post type') }}</div></div>
            <div class="gb-tabs">
                @foreach ($postTypes as $value => $label)
                    <label class="gb-tab {{ (string) old('post_type.'.$platforms->first()->slug, '0') === (string) $value ? 'is-active' : '' }}" style="cursor:pointer">
                        <input type="radio" name="post_type[{{ $platforms->first()->slug }}]" value="{{ $value }}"
                               style="display:none"
                               {{ (string) old('post_type.'.$platforms->first()->slug, '0') === (string) $value ? 'checked' : '' }} />
                        {{ $label }}
                    </label>
                @endforeach
            </div>
        {{-- Content --}}
        <div class="gb-card">
            <div class="gb-field">
                <label class="gb-label" for="text">{{ translate('Caption') }}</label>
                <textarea class="gb-textarea" id="text" name="text" data-autogrow maxlength="5000"
                          placeholder="{{ translate('What do you want to say?') }}">{{ old('text') }}</textarea>
                <span class="gb-hint-text">{{ translate('Add a caption, a link, or media — at least one is required.') }}</span>
                @error('text')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>

            <div class="gb-field">
                <label class="gb-label" for="link">{{ translate('Link') }}</label>
                <input class="gb-input" type="url" id="link" name="link" value="{{ old('link') }}" placeholder="https://…" />
                @error('link')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>

            <div class="gb-field">
                <label class="gb-label" for="files">{{ translate('Media') }}</label>
                <input class="gb-input" type="file" id="files" name="files[]" multiple accept="image/*,video/*" />
                <span class="gb-hint-text">{{ translate('Images or videos allowed by your site settings. Multiple files supported.') }}</span>
                @error('files')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>

            @if ($canSchedule)
                <div class="gb-field">
                    <label class="gb-label" for="schedule_date">{{ translate('Schedule for later') }}</label>
                    <input class="gb-input" type="datetime-local" id="schedule_date" name="schedule_date"
                           value="{{ old('schedule_date') }}" min="{{ date('Y-m-d\\TH:i') }}" />
                    <span class="gb-hint-text">{{ translate('Leave empty to queue immediately.') }}</span>
                    @error('schedule_date')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
                </div>
            @else
                <div class="gb-alert gb-alert-info" style="margin-bottom:12px">
                    <i class="bi bi-info-circle"></i>
                    {{ translate('Your plan does not include scheduled publishing — posts are queued immediately.') }}
                </div>
            @endif

            @if ($contents->isNotEmpty())
                <div class="gb-field">
                    <label class="gb-label" for="saved_content">{{ translate('Start from a saved draft') }}</label>
                    <select class="gb-select" id="saved_content" onchange="
                        var ta = document.getElementById('text');
                        if (this.value && this.options[this.selectedIndex].dataset.text) {
                            ta.value = this.options[this.selectedIndex].dataset.text;
                        }
                    ">
                        <option value="">{{ translate('Do not use a draft') }}</option>
                        @foreach ($contents as $saved)
                            <option value="{{ $saved->id }}" data-text="{{ e(\Illuminate\Support\Str::limit($saved->content ?? '', 4000)) }}">
                                {{ \Illuminate\Support\Str::limit($saved->title ?: $saved->content, 50) }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <button class="gb-btn gb-btn-block" type="submit" data-loading-text="{{ translate('Publishing…') }}">
                <i class="bi bi-send"></i> {{ translate('Create post') }}
            </button>
            <p class="gb-hint-text">{{ translate('Queued posts are published by the provider — status updates after they confirm.') }}</p>
        </div>
    </form>
@endif

@endsection
