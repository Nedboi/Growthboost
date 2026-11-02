<!DOCTYPE html>
<html lang="{{ App::getLocale() }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="theme-color" content="#7f56d9" />

    <title>{{ site_settings('user_site_name', site_settings('site_name')) }} {{ site_settings('title_separator') }} {{ Arr::get($meta_data, 'title', 'Dashboard') }}</title>
    @include('partials.meta_content')

    <link nonce="{{ csp_nonce() }}" rel="shortcut icon" href="{{ imageURL(@site_logo('favicon')->file, 'favicon', true) }}">
    @include('partials.pwa')
    <link nonce="{{ csp_nonce() }}" href="{{ asset('assets/global/css/bootstrap.min.css') }}" rel="stylesheet" type="text/css" />
    <link nonce="{{ csp_nonce() }}" href="{{ asset('assets/global/css/bootstrap-icons.min.css') }}" rel="stylesheet" type="text/css" />
    <link nonce="{{ csp_nonce() }}" href="{{ asset('assets/frontend/css/root.css') }}" rel="stylesheet" type="text/css" />
    <link nonce="{{ csp_nonce() }}" href="{{ asset('assets/frontend/css/common.css') }}" rel="stylesheet" type="text/css" />
    <link nonce="{{ csp_nonce() }}" href="{{ asset('assets/frontend/css/custom.css') }}" rel="stylesheet" type="text/css" />
    <link nonce="{{ csp_nonce() }}" href="{{ asset('assets/frontend/css/dashboard.css') }}" rel="stylesheet" type="text/css" />
    <link nonce="{{ csp_nonce() }}" href="{{ asset('assets/frontend/css/gbapp.css') }}" rel="stylesheet" type="text/css" />
    @stack('styles')
    @stack('style-include')
</head>
<body class="gb-shell">
@php
    $gbUser = auth_user('web');
    $gbNotiCount = 0;
    try {
        $gbNotiCount = \App\Models\Notification::where('notificationable_type', 'App\Models\User')
            ->where('notificationable_id', $gbUser?->id)
            ->unread()
            ->count();
    } catch (\Throwable $e) {
        $gbNotiCount = 0;
    }
    $gbFlashes = [
        'success' => session('success'),
        'error' => session('error'),
        'message' => session('message'),
        'info' => session('info'),
        'warning' => session('warning'),
    ];
@endphp

<div id="gbOffline" class="gb-offline"><i class="bi bi-wifi-off"></i> {{ translate('You are offline. Some actions may fail until you reconnect.') }}</div>

{{-- Flash messages rendered as toasts --}}
@foreach ($gbFlashes as $gbKey => $gbMsg)
    @if($gbMsg)
        <div class="gb-hidden" data-gb-flash="{{ $gbMsg }}" data-gb-flash-type="{{ $gbKey === 'success' ? 'success' : ($gbKey === 'error' || $gbKey === 'warning' ? 'error' : 'info') }}"></div>
    @endif
@endforeach
@if ($errors->any())
    <div class="gb-hidden" data-gb-flash="{{ $errors->first() }}" data-gb-flash-type="error"></div>
@endif

{{-- Off-canvas navigation (mobile) / rail (desktop) --}}
<aside class="gb-sidebar" id="gbSidebar">
    <div class="gb-sidebar-head">
        <a href="{{ route('user.home') }}" class="gb-appbar-logo">Growth<span class="gb-logo-boost">Boost</span><span class="gb-logo-ai">AI</span></a>
        <button class="gb-appbar-btn" data-gb-menu-close type="button" aria-label="{{ translate('Close menu') }}"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="gb-sidebar-user">
        <img src="{{ imageURL(@$gbUser->file, 'profile,user', true) }}" alt="{{ $gbUser->name ?? '' }}"
             data-fallback="{{ get_default_img() }}" />
        <div>
            <div class="gb-su-name">{{ $gbUser->name ?? translate('Merchant') }}</div>
            <div class="gb-su-sub">{{ $gbUser->email ?? '' }}</div>
        </div>
    </div>

    <a class="gb-side-link {{ request()->routeIs('user.home') ? 'is-active' : '' }}" href="{{ route('user.home') }}"><i class="bi bi-house-door"></i> {{ translate('Home') }}</a>
    <a class="gb-side-link {{ request()->routeIs('user.content.*', 'user.social.post.*', 'user.ai.content.*') ? 'is-active' : '' }}" href="{{ route('user.content.index') }}"><i class="bi bi-file-earmark-text"></i> {{ translate('Content') }}</a>
    <a class="gb-side-link {{ request()->routeIs('user.create.*') ? 'is-active' : '' }}" href="{{ route('user.create.index') }}"><i class="bi bi-plus-circle"></i> {{ translate('Create') }}</a>
    <a class="gb-side-link {{ request()->routeIs('user.pod.*', 'user.communities.*', 'user.pods.*') ? 'is-active' : '' }}" href="{{ route('user.pod.index') }}"><i class="bi bi-people"></i> {{ translate('POD Community') }}</a>
    <a class="gb-side-link {{ request()->routeIs('user.store.*', 'user.orders.*') ? 'is-active' : '' }}" href="{{ route('user.store.index') }}"><i class="bi bi-shop"></i> {{ translate('Store') }}</a>

    <div class="gb-nav-group-label">{{ translate('Insights') }}</div>
    <a class="gb-side-link {{ request()->routeIs('user.analytics.*') ? 'is-active' : '' }}" href="{{ route('user.analytics.index') }}"><i class="bi bi-graph-up-arrow"></i> {{ translate('Analytics') }}</a>
    <a class="gb-side-link {{ request()->routeIs('user.copilot.*') ? 'is-active' : '' }}" href="{{ route('user.copilot.index') }}"><i class="bi bi-robot"></i> {{ translate('AI Growth Copilot') }}</a>
    <a class="gb-side-link {{ request()->routeIs('user.orders.*') ? 'is-active' : '' }}" href="{{ route('user.orders.index') }}"><i class="bi bi-receipt"></i> {{ translate('Orders') }}</a>

    <div class="gb-nav-group-label">{{ translate('Account') }}</div>
    <a class="gb-side-link {{ request()->routeIs('user.notification') ? 'is-active' : '' }}" href="{{ route('user.notification') }}">
        <i class="bi bi-bell"></i> {{ translate('Notifications') }}
        @if($gbNotiCount > 0)<span class="gb-side-count">{{ $gbNotiCount }}</span>@endif
    </a>
    <a class="gb-side-link {{ request()->routeIs('user.social.account.*') ? 'is-active' : '' }}" href="{{ route('user.social.account.list') }}"><i class="bi bi-plug"></i> {{ translate('Integrations') }}</a>
    <a class="gb-side-link {{ request()->routeIs('user.plan') ? 'is-active' : '' }}" href="{{ route('user.plan') }}"><i class="bi bi-credit-card"></i> {{ translate('Subscription') }}</a>
    <a class="gb-side-link {{ request()->routeIs('user.ticket.*') ? 'is-active' : '' }}" href="{{ route('user.ticket.list') }}"><i class="bi bi-life-preserver"></i> {{ translate('Help & Support') }}</a>
    <a class="gb-side-link {{ request()->routeIs('user.profile', 'user.settings.*') ? 'is-active' : '' }}" href="{{ route('user.profile') }}"><i class="bi bi-person-gear"></i> {{ translate('Profile & Settings') }}</a>
    <a class="gb-side-link" href="{{ route('user.logout') }}" data-confirm="{{ translate('Are you sure you want to log out?') }}"><i class="bi bi-box-arrow-right"></i> {{ translate('Logout') }}</a>
</aside>
<div class="gb-sidebar-overlay" id="gbSidebarOverlay"></div>

<div class="gb-main">
    <header class="gb-appbar">
        <button class="gb-appbar-btn gb-menu-btn" data-gb-menu type="button" aria-label="{{ translate('Open menu') }}"><i class="bi bi-list"></i></button>
        <a href="{{ route('user.home') }}" class="gb-appbar-logo">Growth<span class="gb-logo-boost">Boost</span><span class="gb-logo-ai">AI</span></a>
        <span class="gb-appbar-spacer"></span>
        <a class="gb-appbar-btn" href="{{ route('user.notification') }}" aria-label="{{ translate('Notifications') }}">
            <i class="bi bi-bell"></i>
            @if($gbNotiCount > 0)<span class="gb-dot-badge">{{ $gbNotiCount > 99 ? '99+' : $gbNotiCount }}</span>@endif
        </a>
        <a href="{{ route('user.profile') }}" aria-label="{{ translate('Profile') }}">
            <img class="gb-appbar-avatar" src="{{ imageURL(@$gbUser->file, 'profile,user', true) }}" alt="{{ $gbUser->name ?? '' }}" data-fallback="{{ get_default_img() }}" />
        </a>
    </header>

    <main class="gb-content">
        @yield('content')
    </main>
</div>

{{-- Five-destination mobile bottom navigation --}}
<nav class="gb-bnav" aria-label="{{ translate('Primary') }}">
    <a class="gb-bnav-item {{ request()->routeIs('user.home') ? 'is-active' : '' }}" href="{{ route('user.home') }}">
        <i class="bi bi-house-door-fill"></i><span>{{ translate('Home') }}</span>
    </a>
    <a class="gb-bnav-item {{ request()->routeIs('user.content.*', 'user.social.post.*', 'user.ai.content.*') ? 'is-active' : '' }}" href="{{ route('user.content.index') }}">
        <i class="bi bi-file-earmark-text-fill"></i><span>{{ translate('Content') }}</span>
    </a>
    <div class="gb-bnav-create">
        <button class="gb-create-fab" type="button" data-gb-sheet-open="gbCreateSheet" aria-label="{{ translate('Create') }}">
            <i class="bi bi-plus-lg"></i>
        </button>
        <a class="gb-bnav-item {{ request()->routeIs('user.create.*') ? 'is-active' : '' }}" href="{{ route('user.create.index') }}">
            <span>{{ translate('Create') }}</span>
        </a>
    </div>
    <a class="gb-bnav-item {{ request()->routeIs('user.pod.*', 'user.communities.*', 'user.pods.*') ? 'is-active' : '' }}" href="{{ route('user.pod.index') }}">
        <i class="bi bi-people-fill"></i><span>{{ translate('Community') }}</span>
    </a>
    <a class="gb-bnav-item {{ request()->routeIs('user.store.*', 'user.orders.*') ? 'is-active' : '' }}" href="{{ route('user.store.index') }}">
        <i class="bi bi-shop-window"></i><span>{{ translate('Store') }}</span>
    </a>
</nav>

{{-- Create bottom sheet --}}
<div class="gb-sheet-overlay" id="gbCreateSheet">
    <div class="gb-sheet" role="dialog" aria-label="{{ translate('Create') }}">
        <div class="gb-sheet-handle"></div>
        <h5 class="gb-sheet-title">{{ translate('What do you want to create?') }}</h5>
        <div class="gb-sheet-grid">
            <a class="gb-quick-tile" href="{{ route('user.create.post') }}">
                <i class="bi bi-send-fill" style="background:var(--gb-tint-purple);color:var(--gb-purple)"></i>{{ translate('Social Post') }}
            </a>
            <a class="gb-quick-tile" href="{{ route('user.create.campaign') }}">
                <i class="bi bi-megaphone-fill" style="background:var(--gb-tint-amber);color:#b54708"></i>{{ translate('Campaign') }}
            </a>
            <a class="gb-quick-tile" href="{{ route('user.create.product') }}">
                <i class="bi bi-box-seam-fill" style="background:var(--gb-tint-green);color:#039874"></i>{{ translate('Product') }}
            </a>
            <a class="gb-quick-tile" href="{{ route('user.create.plan') }}">
                <i class="bi bi-calendar2-week-fill" style="background:var(--gb-tint-blue);color:#1570ef"></i>{{ translate('Content Plan') }}
            </a>
            <a class="gb-quick-tile" href="{{ route('user.create.ai') }}">
                <i class="bi bi-stars" style="background:var(--gb-tint-pink);color:#dd2f6e"></i>{{ translate('AI Content') }}
            </a>
            <a class="gb-quick-tile" href="{{ route('user.store.index') }}">
                <i class="bi bi-shop" style="background:var(--gb-tint-red);color:#b42318"></i>{{ translate('Store') }}
            </a>
        </div>
        <button class="gb-btn btn-block gb-btn-outline" style="margin-top:16px" type="button" data-gb-sheet-close>
            {{ translate('Cancel') }}
        </button>
    </div>
</div>

{{-- Image lightbox --}}
<div class="gb-lightbox" id="gbLightbox" role="dialog" aria-label="{{ translate('Image preview') }}">
    <button class="gb-lightbox-close" type="button" aria-label="{{ translate('Close') }}"><i class="bi bi-x-lg"></i></button>
    <img src="" alt="{{ translate('Preview') }}" />
</div>

<div class="gb-toasts" aria-live="polite"></div>

<script nonce="{{ csp_nonce() }}" src="{{ asset('assets/frontend/js/gbapp.js') }}"></script>
<script nonce="{{ csp_nonce() }}" src="{{ asset('assets/frontend/js/pwa.js') }}"></script>
@stack('scripts')
@stack('script-include')
</body>
</html>



