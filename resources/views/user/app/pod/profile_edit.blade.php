@extends('layouts.gbapp')

@section('content')
@php
    $profile = $user->communityProfile;
    $niches  = is_array($profile?->niches) ? implode(', ', array_filter($profile->niches)) : '';
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('Edit Profile') }}</h1>
        <p class="gb-page-sub">{{ translate('How other sellers see you') }}</p>
    </div>
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.pod.member', $user->id) }}">
        <i class="bi bi-arrow-left"></i> {{ translate('Back') }}
    </a>
</div>

<form method="post" action="{{ route('user.pod.profile.update') }}" data-gb-loading>
    @csrf
    <div class="gb-card">
        <div class="gb-field">
            <label class="gb-label" for="headline">{{ translate('Headline') }}</label>
            <input class="gb-input" type="text" id="headline" name="headline" maxlength="150"
                   value="{{ old('headline', $profile?->headline) }}"
                   placeholder="{{ translate('e.g. Custom apparel seller, Lagos') }}" />
            <span class="gb-hint-text">{{ translate('Shown under your name everywhere in the community.') }}</span>
            @error('headline')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div class="gb-field">
            <label class="gb-label" for="bio">{{ translate('Bio') }}</label>
            <textarea class="gb-textarea" id="bio" name="bio" data-autogrow maxlength="1000"
                      placeholder="{{ translate('Tell sellers what you make and what you are looking for…') }}">{{ old('bio', $profile?->bio) }}</textarea>
            @error('bio')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div class="gb-field">
            <label class="gb-label" for="niches">{{ translate('POD niches / interests') }}</label>
            <input class="gb-input" type="text" id="niches" name="niches" maxlength="300"
                   value="{{ old('niches', $niches) }}"
                   placeholder="{{ translate('T-shirts, Ankara prints, Home decor') }}" />
            <span class="gb-hint-text">{{ translate('Comma separated — e.g. T-shirts, Ankara prints.') }}</span>
            @error('niches')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:11px">
            <div class="gb-field">
                <label class="gb-label" for="location">{{ translate('Location') }}</label>
                <input class="gb-input" type="text" id="location" name="location" maxlength="120"
                       value="{{ old('location', $profile?->location) }}" placeholder="{{ translate('Lagos, Nigeria') }}" />
                @error('location')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>
            <div class="gb-field">
                <label class="gb-label" for="website">{{ translate('Website') }}</label>
                <input class="gb-input" type="url" id="website" name="website" maxlength="255"
                       value="{{ old('website', $profile?->website) }}" placeholder="https://…" />
                @error('website')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>
        </div>

        <button class="gb-btn gb-btn-block" type="submit" data-loading-text="{{ translate('Saving…') }}">
            <i class="bi bi-check2"></i> {{ translate('Save profile') }}
        </button>
        <p class="gb-hint-text">{{ translate('Email, credentials and private account data are never shown publicly.') }}</p>
    </div>
</form>

@endsection
