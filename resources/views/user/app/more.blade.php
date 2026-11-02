@extends('layouts.gbapp')

@section('content')
@php
    $tenant = $user->tenant ?? null;
    $subscription = $user->runningSubscription ?? null;
    $package = $subscription->package ?? null;
    $unreadOnly = 0;
    try {
        $unreadOnly = (int) \Illuminate\Support\Facades\DB::table('notifications')
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->id)
            ->whereNull('read_at')
            ->count();
    } catch (\Throwable $e) {
        $unreadOnly = (int) ($gbNotiCount ?? 0);
    }

    $platformTint = [
        'instagram' => 'gb-kpi-pink',
        'facebook'  => 'gb-kpi-blue',
        'tiktok'    => 'gb-kpi-purple',
        'youtube'   => 'gb-kpi-red',
        'x'         => 'gb-kpi-blue',
        'twitter'   => 'gb-kpi-blue',
        'linkedin'  => 'gb-kpi-blue',
        'whatsapp'  => 'gb-kpi-green',
    ];
    $accountBadge = [
        'active'     => ['gb-badge-green', translate('Connected')],
        'connected'  => ['gb-badge-green', translate('Connected')],
        'inactive'   => ['gb-badge-gray', translate('Inactive')],
        'expired'    => ['gb-badge-amber', translate('Reconnect')],
        'error'      => ['gb-badge-red', translate('Error')],
    ];
    $storeBadge = [
        'connected'    => ['gb-badge-green', translate('Connected')],
        'pending'      => ['gb-badge-amber', translate('Pending')],
        'error'        => ['gb-badge-red', translate('Error')],
        'disconnected' => ['gb-badge-gray', translate('Disconnected')],
    ];
@endphp

{{-- Profile hero --}}
<div class="gb-profile-hero">
    <img class="gb-greet-avatar" style="width:74px;height:74px"
         src="{{ imageURL(@$user->file, 'profile,user', true) }}"
         alt="{{ $user->name ?? '' }}" data-fallback="{{ get_default_img() }}" />
    <h2 style="margin:11px 0 3px">{{ $user->name ?? translate('Merchant') }}</h2>
    <p class="gb-text-muted gb-text-sm">
        @if ($tenant && !empty($tenant->name))
            {{ $tenant->name }}
            @if ($user->email) · {{ $user->email }} @endif
        @else
            {{ $user->email ?? '' }}
        @endif
    </p>
    <div class="gb-media-meta" style="justify-content:center;margin-top:9px">
        @if ($package)
            <span class="gb-badge gb-badge-purple"><i class="bi bi-lightning-charge-fill"></i> {{ $package->name ?? translate('Active plan') }}</span>
        @else
            <a class="gb-badge gb-badge-amber" href="{{ route('user.plan') }}"><i class="bi bi-lightning-charge"></i> {{ translate('Choose a plan') }}</a>
        @endif
        @if ($user->communityProfile)
            <span class="gb-badge gb-badge-blue"><i class="bi bi-person-badge"></i> {{ translate('POD creator') }}</span>
        @endif
    </div>
    <div class="gb-rec-actions" style="justify-content:center;margin-top:12px">
        <a class="gb-btn gb-btn-sm gb-btn-outline" href="#gbSettings"><i class="bi bi-pencil-square"></i> {{ translate('Edit profile') }}</a>
        <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.pod.profile.edit') }}"><i class="bi bi-person-lines-fill"></i> {{ translate('POD profile') }}</a>
    </div>
</div>

{{-- Quick actions --}}
<div class="gb-section-head"><div class="gb-section-title">{{ translate('Quick actions') }}</div></div>
<div class="gb-quick-grid">
    <a class="gb-quick-tile" href="{{ route('user.create.post') }}">
        <span class="gb-kpi-purple"><i class="bi bi-megaphone"></i></span>
        {{ translate('Create Post') }}
    </a>
    <a class="gb-quick-tile" href="{{ route('user.create.plan') }}">
        <span class="gb-kpi-blue"><i class="bi bi-calendar2-week"></i></span>
        {{ translate('Plan Content') }}
    </a>
    <a class="gb-quick-tile" href="{{ route('user.store.product.create') }}">
        <span class="gb-kpi-green"><i class="bi bi-box-seam"></i></span>
        {{ translate('Add Product') }}
    </a>
    <a class="gb-quick-tile" href="{{ route('user.create.campaign') }}">
        <span class="gb-kpi-amber"><i class="bi bi-rocket-takeoff"></i></span>
        {{ translate('Create Campaign') }}
    </a>
</div>

{{-- Business menu --}}
<div class="gb-card">
    <div class="gb-section-head"><div class="gb-section-title">{{ translate('Orders & Sales') }}</div></div>
    <div class="gb-list">
        <a class="gb-row" href="{{ route('user.orders.index') }}">
            <span class="gb-row-icon gb-kpi-blue"><i class="bi bi-receipt"></i></span>
            <span class="gb-row-body">
                <span class="gb-row-title">{{ translate('Orders') }}</span>
                <span class="gb-row-sub">{{ translate('Track, fulfil and manage customer orders') }}</span>
            </span>
            <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
        </a>
        <a class="gb-row" href="{{ route('user.store.index') }}">
            <span class="gb-row-icon gb-kpi-green"><i class="bi bi-shop"></i></span>
            <span class="gb-row-body">
                <span class="gb-row-title">{{ translate('Store') }}</span>
                <span class="gb-row-sub">{{ translate('Products, inventory and store connection') }}</span>
            </span>
            <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
        </a>
        <a class="gb-row" href="{{ route('user.analytics.index') }}">
            <span class="gb-row-icon gb-kpi-purple"><i class="bi bi-graph-up-arrow"></i></span>
            <span class="gb-row-body">
                <span class="gb-row-title">{{ translate('Analytics') }}</span>
                <span class="gb-row-sub">{{ translate('Revenue, channels and content performance') }}</span>
            </span>
            <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
        </a>
        <a class="gb-row" href="{{ route('user.copilot.index') }}">
            <span class="gb-row-icon gb-kpi-amber"><i class="bi bi-robot"></i></span>
            <span class="gb-row-body">
                <span class="gb-row-title">{{ translate('AI Growth Copilot') }}</span>
                <span class="gb-row-sub">{{ translate('Recommendations and answers from your data') }}</span>
            </span>
            <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
        </a>
    </div>
</div>

{{-- Account menu --}}
<div class="gb-card">
    <div class="gb-section-head"><div class="gb-section-title">{{ translate('Account') }}</div></div>
    <div class="gb-list">
        <a class="gb-row" href="{{ route('user.notification') }}">
            <span class="gb-row-icon gb-kpi-pink"><i class="bi bi-bell"></i></span>
            <span class="gb-row-body">
                <span class="gb-row-title">{{ translate('Notifications') }}</span>
                <span class="gb-row-sub">{{ translate('Publication results, alerts and updates') }}</span>
            </span>
            <span class="gb-row-end">
                @if ($unreadOnly > 0)<span class="gb-badge gb-badge-red">{{ $unreadOnly > 99 ? '99+' : $unreadOnly }}</span>@endif
                <i class="bi bi-chevron-right"></i>
            </span>
        </a>
        <a class="gb-row" href="{{ route('user.plan') }}">
            <span class="gb-row-icon gb-kpi-purple"><i class="bi bi-credit-card"></i></span>
            <span class="gb-row-body">
                <span class="gb-row-title">{{ translate('Subscription & Billing') }}</span>
                <span class="gb-row-sub">
                    @if ($package)
                        {{ $package->name }} · {{ translate('Manage plan, credits and invoices') }}
                    @else
                        {{ translate('No active subscription — view available plans') }}
                    @endif
                </span>
            </span>
            <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
        </a>
        <a class="gb-row" href="{{ route('user.ticket.list') }}">
            <span class="gb-row-icon gb-kpi-blue"><i class="bi bi-life-preserver"></i></span>
            <span class="gb-row-body">
                <span class="gb-row-title">{{ translate('Help & Support') }}</span>
                <span class="gb-row-sub">{{ translate('Open or reply to a support ticket') }}</span>
            </span>
            <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
        </a>
    </div>
</div>

{{-- Integrations --}}
<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title">{{ translate('Integrations') }}</div>
        <a class="gb-section-link" href="{{ route('user.social.account.list') }}">{{ translate('Manage') }}</a>
    </div>

    @if ($connectedAccounts->isEmpty())
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-plug"></i></span>
            <h5>{{ translate('No social accounts connected') }}</h5>
            <p>{{ translate('Connect Instagram, Facebook, TikTok and more to publish and track content.') }}</p>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.social.account.list') }}">{{ translate('Connect account') }}</a>
        </div>
    @else
        <div class="gb-list">
            @foreach ($connectedAccounts->take(6) as $account)
                @php
                    $key = strtolower((string) ($account->platform->slug ?? $account->platform->name ?? ''));
                    $badge = $accountBadge[$account->status ?? ''] ?? ['gb-badge-gray', ucfirst($account->status ?? translate('Unknown'))];
                    $icon = match (true) {
                        str_contains($key, 'insta')  => 'bi-instagram',
                        str_contains($key, 'face')   => 'bi-facebook',
                        str_contains($key, 'tik')    => 'bi-tiktok',
                        str_contains($key, 'you')    => 'bi-youtube',
                        str_contains($key, 'x') || str_contains($key, 'twit') => 'bi-twitter-x',
                        str_contains($key, 'linked') => 'bi-linkedin',
                        str_contains($key, 'whats')  => 'bi-whatsapp',
                        default                      => 'bi-share',
                    };
                @endphp
                <a class="gb-row" href="{{ route('user.social.account.show', $account->uid) }}">
                    <span class="gb-row-icon {{ $platformTint[$key] ?? 'gb-kpi-blue' }}"><i class="bi {{ $icon }}"></i></span>
                    <span class="gb-row-body">
                        <span class="gb-row-title">{{ $account->platform->name ?? $account->name ?? translate('Social account') }}</span>
                        <span class="gb-row-sub">{{ $account->username ?? $account->name ?? '' }}</span>
                    </span>
                    <span class="gb-row-end"><span class="gb-badge {{ $badge[0] }}">{{ $badge[1] }}</span><i class="bi bi-chevron-right"></i></span>
                </a>
            @endforeach
        </div>
    @endif

    <div class="gb-section-head" style="margin-top:6px">
        <div class="gb-section-title">{{ translate('Commerce') }}</div>
        <a class="gb-section-link" href="{{ route('user.connected-websites.index') }}">{{ translate('Manage') }}</a>
    </div>
    @if ($stores->isEmpty())
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-shop-window"></i></span>
            <h5>{{ translate('No store connected') }}</h5>
            <p>{{ translate('Connect your store to sync products, inventory and orders.') }}</p>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.connected-websites.create') }}">{{ translate('Connect store') }}</a>
        </div>
    @else
        <div class="gb-list">
            @foreach ($stores as $store)
                @php $badge = $storeBadge[$store->status ?? ''] ?? ['gb-badge-gray', ucfirst($store->status ?? translate('Unknown'))]; @endphp
                <a class="gb-row" href="{{ route('user.store.index') }}">
                    <span class="gb-row-icon gb-kpi-green"><i class="bi bi-shop"></i></span>
                    <span class="gb-row-body">
                        <span class="gb-row-title">{{ $store->name }}</span>
                        <span class="gb-row-sub" style="word-break:break-all">{{ $store->website_url }}</span>
                    </span>
                    <span class="gb-row-end"><span class="gb-badge {{ $badge[0] }}">{{ $badge[1] }}</span></span>
                </a>
            @endforeach
        </div>
    @endif
</div>

{{-- Settings --}}
<div class="gb-card" id="gbSettings">
    <div class="gb-section-head">
        <div class="gb-section-title">{{ translate('Account settings') }}</div>
    </div>
    <p class="gb-hint-text">{{ translate('Changes are saved only after the server confirms them.') }}</p>

    <form action="{{ route('user.profile.update') }}" method="post" enctype="multipart/form-data"
          class="gb-js-loading-form" data-gb-loading data-unsaved-guard>
        @csrf
        <div class="gb-field">
            <label class="gb-label" for="gbName">{{ translate('Full name') }}</label>
            <input class="gb-input" id="gbName" type="text" name="name" maxlength="100" required
                   value="{{ old('name', $user->name) }}" />
            @error('name')<span class="gb-error-text">{{ $message }}</span>@enderror
        </div>
        <div class="gb-field">
            <label class="gb-label" for="gbUsername">{{ translate('Username') }}</label>
            <input class="gb-input" id="gbUsername" type="text" name="username" maxlength="155" required
                   pattern="[A-Za-z0-9_\-]+" value="{{ old('username', $user->username) }}" />
            <span class="gb-hint-text">{{ translate('Letters, numbers, dashes and underscores only.') }}</span>
            @error('username')<span class="gb-error-text">{{ $message }}</span>@enderror
        </div>
        <div class="gb-field">
            <label class="gb-label" for="gbEmail">{{ translate('Email') }}</label>
            <input class="gb-input" id="gbEmail" type="email" name="email" maxlength="191" required
                   value="{{ old('email', $user->email) }}" />
            @error('email')<span class="gb-error-text">{{ $message }}</span>@enderror
        </div>
        <div class="gb-field">
            <label class="gb-label" for="gbPhone">{{ translate('Phone') }}</label>
            <input class="gb-input" id="gbPhone" type="tel" name="phone" maxlength="191"
                   value="{{ old('phone', $user->phone) }}" />
            @error('phone')<span class="gb-error-text">{{ $message }}</span>@enderror
        </div>
        <div class="gb-field">
            <label class="gb-label" for="gbAvatar">{{ translate('Profile photo') }}</label>
            <input class="gb-input" id="gbAvatar" type="file" name="image" accept="image/*" />
            @error('image')<span class="gb-error-text">{{ $message }}</span>@enderror
        </div>
        <button class="gb-btn gb-btn-block" type="submit"><i class="bi bi-check2-circle"></i> {{ translate('Save profile') }}</button>
    </form>
</div>

<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title">{{ translate('Change password') }}</div>
    </div>
    <form action="{{ route('user.password.update') }}" method="post" class="gb-js-loading-form" data-gb-loading data-unsaved-guard>
        @csrf
        <div class="gb-field">
            <label class="gb-label" for="gbCurrentPw">{{ translate('Current password') }}</label>
            <input class="gb-input" id="gbCurrentPw" type="password" name="current_password" required
                   autocomplete="current-password" maxlength="100" />
            @error('current_password')<span class="gb-error-text">{{ $message }}</span>@enderror
        </div>
        <div class="gb-field">
            <label class="gb-label" for="gbNewPw">{{ translate('New password') }}</label>
            <input class="gb-input" id="gbNewPw" type="password" name="password" required
                   autocomplete="new-password" minlength="6" />
            @error('password')<span class="gb-error-text">{{ $message }}</span>@enderror
        </div>
        <div class="gb-field">
            <label class="gb-label" for="gbNewPw2">{{ translate('Confirm new password') }}</label>
            <input class="gb-input" id="gbNewPw2" type="password" name="password_confirmation" required
                   autocomplete="new-password" minlength="6" />
        </div>
        <button class="gb-btn gb-btn-block gb-btn-outline" type="submit"><i class="bi bi-shield-lock"></i> {{ translate('Update password') }}</button>
    </form>
</div>

{{-- Install as PWA --}}
<div class="gb-card">
    <button class="gb-install-row" type="button" data-gb-pwa-install data-gb-pwa-cta>
        <i class="bi bi-phone"></i>
        <span>
            {{ translate('Install app') }}
            <small>{{ translate('Add GrowthBoost to your home screen') }}</small>
        </span>
    </button>
</div>

{{-- Logout --}}
<div class="gb-card">
    <a class="gb-btn gb-btn-danger gb-btn-block" href="{{ route('user.logout') }}"
       data-confirm="{{ translate('Are you sure you want to log out?') }}">
        <i class="bi bi-box-arrow-right"></i> {{ translate('Logout') }}
    </a>
</div>
@endsection
