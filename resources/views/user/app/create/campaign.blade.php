@extends('layouts.gbapp')

@section('content')
<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('New Campaign') }}</h1>
        <p class="gb-page-sub">{{ translate('Coordinate promotions with other sellers') }}</p>
    </div>
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.create.index') }}"><i class="bi bi-arrow-left"></i> {{ translate('Back') }}</a>
</div>

<div class="gb-alert gb-alert-info" style="margin-bottom:14px">
    <i class="bi bi-info-circle"></i>
    {{ translate('This creates a campaign in the Growth Network planning module. Paid advertising APIs are not connected, so no ads will be charged or launched.') }}
</div>

<form method="post" action="{{ route('user.create.campaign.store') }}" data-gb-loading>
    @csrf
    <div class="gb-card">
        <div class="gb-field">
            <label class="gb-label" for="title">{{ translate('Campaign title') }} <span class="gb-required">*</span></label>
            <input class="gb-input" type="text" id="title" name="title" maxlength="255" required
                   value="{{ old('title') }}" placeholder="{{ translate('e.g. December bundle push') }}" />
            @error('title')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div class="gb-field">
            <label class="gb-label" for="description">{{ translate('Description') }}</label>
            <textarea class="gb-textarea" id="description" name="description" data-autogrow maxlength="2000"
                      placeholder="{{ translate('What is this campaign about?') }}">{{ old('description') }}</textarea>
            @error('description')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div class="gb-field">
            <label class="gb-label" for="campaign_type">{{ translate('Objective') }} <span class="gb-required">*</span></label>
            <select class="gb-select" id="campaign_type" name="campaign_type" required>
                <option value="">{{ translate('Select an objective') }}</option>
                @foreach ($objectives as $value => $label)
                    <option value="{{ $value }}" {{ old('campaign_type') === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            @error('campaign_type')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div class="gb-field">
            <label class="gb-label" for="industry">{{ translate('Industry / niche') }} <span class="gb-required">*</span></label>
            <input class="gb-input" type="text" id="industry" name="industry" maxlength="100" required
                   value="{{ old('industry') }}" placeholder="{{ translate('e.g. Fashion, Home decor') }}" />
            @error('industry')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>
    </div>

    <div class="gb-card">
        <div class="gb-section-head"><div class="gb-section-title">{{ translate('Participation') }}</div></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:11px">
            <div class="gb-field">
                <label class="gb-label" for="minimum_businesses">{{ translate('Min. businesses') }} <span class="gb-required">*</span></label>
                <input class="gb-input" type="number" id="minimum_businesses" name="minimum_businesses"
                       min="2" max="1000" required value="{{ old('minimum_businesses', 2) }}" />
                @error('minimum_businesses')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>
            <div class="gb-field">
                <label class="gb-label" for="maximum_businesses">{{ translate('Max. businesses') }} <span class="gb-required">*</span></label>
                <input class="gb-input" type="number" id="maximum_businesses" name="maximum_businesses"
                       min="2" max="1000" required value="{{ old('maximum_businesses', 10) }}" />
                @error('maximum_businesses')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>
        </div>

        <div class="gb-field">
            <label class="gb-label" for="budget_per_business">{{ translate('Budget per business') }} <span class="gb-required">*</span></label>
            <div style="display:flex;gap:8px">
                <select class="gb-select" name="currency" style="max-width:110px">
                    @foreach ($currencies as $cur)
                        <option value="{{ $cur }}" {{ old('currency', 'NGN') === $cur ? 'selected' : '' }}>{{ $cur }}</option>
                    @endforeach
                </select>
                <input class="gb-input" type="number" id="budget_per_business" name="budget_per_business"
                       min="0" step="0.01" required value="{{ old('budget_per_business', 0) }}" />
            </div>
            <span class="gb-hint-text">{{ translate('Planning figure shared with participants — no payment is taken here.') }}</span>
            @error('budget_per_business')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            @error('currency')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>
    </div>

    <div class="gb-card">
        <div class="gb-section-head"><div class="gb-section-title">{{ translate('Channels & schedule') }}</div></div>
        <div class="gb-field">
            <label class="gb-label">{{ translate('Platforms') }}</label>
            <div style="display:flex;gap:7px;flex-wrap:wrap">
                @foreach ($platforms as $pl)
                    <label class="gb-tab {{ in_array($pl, (array) old('platforms', [])) ? 'is-active' : '' }}" style="cursor:pointer">
                        <input type="checkbox" name="platforms[]" value="{{ $pl }}"
                               style="display:none"
                               {{ in_array($pl, (array) old('platforms', [])) ? 'checked' : '' }}
                               onchange="this.closest('.gb-tab').classList.toggle('is-active', this.checked)" />
                        {{ ucfirst($pl) }}
                    </label>
                @endforeach
            </div>
            @error('platforms')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:11px">
            <div class="gb-field">
                <label class="gb-label" for="start_date">{{ translate('Start date') }}</label>
                <input class="gb-input" type="date" id="start_date" name="start_date" value="{{ old('start_date') }}" />
                @error('start_date')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>
            <div class="gb-field">
                <label class="gb-label" for="end_date">{{ translate('End date') }}</label>
                <input class="gb-input" type="date" id="end_date" name="end_date" value="{{ old('end_date') }}" />
                @error('end_date')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
            </div>
        </div>

        <div class="gb-field">
            <label class="gb-label" for="success_criteria">{{ translate('Success criteria') }}</label>
            <input class="gb-input" type="text" id="success_criteria" name="success_criteria" maxlength="1000"
                   value="{{ old('success_criteria') }}" placeholder="{{ translate('e.g. 50 shared clicks each') }}" />
        </div>
    </div>

    @if ($products->isNotEmpty())
        <div class="gb-card">
            <div class="gb-section-head"><div class="gb-section-title">{{ translate('Products involved') }}</div></div>
            <div style="display:flex;flex-direction:column;gap:7px">
                @foreach ($products as $product)
                    <label class="gb-row" style="border:1px solid var(--gb-border);border-radius:11px;cursor:pointer">
                        <input type="checkbox" name="product_ids[]" value="{{ $product->id }}"
                               style="width:18px;height:18px;accent-color:var(--gb-purple)"
                               {{ in_array($product->id, (array) old('product_ids', [])) ? 'checked' : '' }} />
                        <span class="gb-row-body">
                            <span class="gb-row-title">{{ $product->name }}</span>
                            <span class="gb-row-sub">{{ \App\Services\Mobile\MobileDashboardService::formatMoney((float) $product->price) }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('product_ids')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>
    @endif

    <button class="gb-btn gb-btn-block" type="submit" data-loading-text="{{ translate('Creating…') }}">
        <i class="bi bi-megaphone"></i> {{ translate('Create campaign plan') }}
    </button>
</form>

@if ($existing->isNotEmpty())
    <div class="gb-card" style="margin-top:14px">
        <div class="gb-section-head">
            <div class="gb-section-title">{{ translate('Your recent campaigns') }}</div>
            <a class="gb-section-link" href="{{ route('user.growth-network.campaigns.index') }}">{{ translate('View all') }}</a>
        </div>
        <div class="gb-list">
            @foreach ($existing as $campaign)
                <a class="gb-row" href="{{ route('user.growth-network.campaigns.show', $campaign) }}">
                    <span class="gb-row-icon gb-kpi-amber"><i class="bi bi-megaphone"></i></span>
                    <span class="gb-row-body">
                        <span class="gb-row-title">{{ $campaign->title }}</span>
                        <span class="gb-row-sub">{{ $campaign->created_at->diffForHumans() }} · {{ $campaign->members_count }} {{ translate('joined') }}</span>
                    </span>
                    <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
                </a>
            @endforeach
        </div>
    </div>
@endif

@endsection

