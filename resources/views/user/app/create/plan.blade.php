@extends('layouts.gbapp')

@section('content')
<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('Content Plan') }}</h1>
        <p class="gb-page-sub">{{ translate('Plan themes, dates and platforms') }}</p>
    </div>
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.create.index') }}"><i class="bi bi-arrow-left"></i> {{ translate('Back') }}</a>
</div>

<form method="post" action="{{ route('user.create.plan.store') }}" data-gb-loading>
    @csrf
    <div class="gb-card">
        <div class="gb-section-head"><div class="gb-section-title">{{ translate('New plan') }}</div></div>

        <div class="gb-field">
            <label class="gb-label" for="title">{{ translate('Plan title') }} <span class="gb-required">*</span></label>
            <input class="gb-input" type="text" id="title" name="title" maxlength="255" required
                   value="{{ old('title') }}" placeholder="{{ translate('e.g. November posting week') }}" />
            @error('title')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div class="gb-field">
            <label class="gb-label" for="frequency">{{ translate('Posting frequency') }} <span class="gb-required">*</span></label>
            <select class="gb-select" id="frequency" name="frequency" required>
                @foreach ($frequencies as $key => $freq)
                    <option value="{{ $key }}" {{ old('frequency', 'daily') === $key ? 'selected' : '' }}>{{ $freq['label'] }}</option>
                @endforeach
            </select>
            @error('frequency')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div class="gb-field">
            <label class="gb-label">{{ translate('Platforms') }} <span class="gb-required">*</span></label>
            <div style="display:flex;gap:7px;flex-wrap:wrap">
                @foreach ($platforms as $pl)
                    <label class="gb-tab {{ in_array($pl, (array) old('platforms', ['instagram'])) ? 'is-active' : '' }}" style="cursor:pointer">
                        <input type="checkbox" name="platforms[]" value="{{ $pl }}" style="display:none"
                               {{ in_array($pl, (array) old('platforms', ['instagram'])) ? 'checked' : '' }}
                               onchange="this.closest('.gb-tab').classList.toggle('is-active', this.checked)" />
                        {{ ucfirst($pl) }}
                    </label>
                @endforeach
            </div>
            @error('platforms')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:11px">
            <div class="gb-field">
                <label class="gb-label" for="start_date">{{ translate('Start date') }} <span class="gb-required">*</span></label>
                <input class="gb-input" type="date" id="start_date" name="start_date" required
                       value="{{ old('start_date', date('Y-m-d')) }}" />
                @error('start_date')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>
            <div class="gb-field">
                <label class="gb-label" for="generate_count">{{ translate('Items to generate') }}</label>
                <input class="gb-input" type="number" id="generate_count" name="generate_count"
                       min="0" max="31" value="{{ old('generate_count', 7) }}" />
                <span class="gb-hint-text">{{ translate('0–31 dated items') }}</span>
                @error('generate_count')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>
        </div>

        <div class="gb-field">
            <label class="gb-label" for="themes">{{ translate('Themes (one per line)') }}</label>
            <textarea class="gb-textarea" id="themes" name="themes" data-autogrow maxlength="4000"
                      placeholder="{{ translate('Product showcase / Customer review / Behind the scenes') }}">{{ old('themes') }}</textarea>
            <span class="gb-hint-text">{{ translate('Themes rotate across the generated items.') }}</span>
            @error('themes')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <button class="gb-btn gb-btn-block" type="submit" data-loading-text="{{ translate('Saving…') }}">
            <i class="bi bi-calendar-check"></i> {{ translate('Save plan') }}
        </button>
    </div>
</form>

{{-- Existing plans --}}
@if ($plans->isEmpty())
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-calendar2-week"></i></span>
            <h5>{{ translate('No content plans yet') }}</h5>
            <p>{{ translate('Create your first plan above to organise your posting calendar.') }}</p>
        </div>
    </div>
@else
    @foreach ($plans as $plan)
        <div class="gb-card">
            <div class="gb-section-head">
                <div>
                    <div class="gb-section-title">{{ $plan->title }}</div>
                    <span class="gb-hint-text">
                        {{ ucfirst(str_replace('_', ' ', $plan->frequency)) }}
                        · {{ collect($plan->platforms)->map(fn ($p) => ucfirst($p))->implode(', ') ?: translate('no platforms') }}
                        · {{ $plan->start_date?->format('d M Y') }}
                    </span>
                </div>
                <span class="gb-badge gb-badge-purple">{{ $plan->items->count() }} {{ translate('items') }}</span>
            </div>

            @if ($plan->items->isEmpty())
                <p class="gb-hint-text">{{ translate('No items yet — increase the number of items to generate above.') }}</p>
            @else
                @foreach ($plan->items as $item)
                    <div class="gb-row">
                        <span class="gb-row-icon {{ $item->status === 'published' ? 'gb-kpi-green' : 'gb-kpi-blue' }}">
                            <i class="bi bi-calendar3"></i>
                        </span>
                        <span class="gb-row-body">
                            <span class="gb-row-title">{{ $item->theme ?: translate('Untitled item') }}</span>
                            <span class="gb-row-sub">
                                {{ \Illuminate\Support\Carbon::parse($item->scheduled_date)->format('d M Y') }}
                                · {{ ucfirst($item->platform ?? '') }}
                                · <span class="gb-badge {{ $item->status === 'published' ? 'gb-badge-green' : 'gb-badge-gray' }}">{{ ucfirst($item->status) }}</span>
                            </span>
                        </span>
                    </div>

                    {{-- Inline edit + remove --}}
                    <form method="post" action="{{ route('user.create.plan.item.update') }}"
                          style="display:flex;gap:7px;padding:9px 14px;border-bottom:1px solid var(--gb-border);flex-wrap:wrap;align-items:center"
                          data-gb-loading>
                        @csrf
                        <input type="hidden" name="item_id" value="{{ $item->id }}" />
                        <input class="gb-input" style="flex:1;min-width:125px" type="date" name="scheduled_date"
                               value="{{ \Illuminate\Support\Carbon::parse($item->scheduled_date)->format('Y-m-d') }}" required />
                        <input class="gb-input" style="flex:2;min-width:130px" type="text" name="theme"
                               maxlength="500" value="{{ $item->theme }}" placeholder="{{ translate('Theme') }}" />
                        <select class="gb-select" style="flex:1;min-width:105px" name="platform">
                            @foreach ($platforms as $pl)
                                <option value="{{ $pl }}" {{ ($item->platform ?? '') === $pl ? 'selected' : '' }}>{{ ucfirst($pl) }}</option>
                            @endforeach
                        </select>
                        <button class="gb-btn gb-btn-sm" type="submit" aria-label="{{ translate('Save') }}"><i class="bi bi-check2"></i></button>
                    </form>
                    <form method="post" action="{{ route('user.create.plan.item.destroy') }}"
                          style="padding:7px 14px;border-bottom:1px solid var(--gb-border);text-align:right"
                          data-confirm="{{ translate('Remove this plan item?') }}">
                        @csrf
                        <input type="hidden" name="item_id" value="{{ $item->id }}" />
                        <button class="gb-icon-btn" type="submit" aria-label="{{ translate('Remove') }}"><i class="bi bi-trash"></i></button>
                    </form>
                @endforeach
            @endif
        </div>
    @endforeach
@endif

@endsection

