@extends('layouts.master')
@section('content')
    <div class="i-card-md">
        <div class="card-header">
            <h4 class="card-title">{{ translate('Connect WhatsApp via Embedded Signup') }}</h4>
        </div>
        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif
            @foreach($errors->all() as $error)
                <div class="alert alert-danger">{{ $error }}</div>
            @endforeach

            @if($connection && $connection['onboarding_state'] !== 'ready')
                <div class="alert alert-info">
                    <i class="bi bi-info-circle"></i>
                    {{ translate('Current status') }}:
                    {{ \App\Models\TenantWhatsappSettings::ONBOARDING_STATES[$connection['onboarding_state']] ?? $connection['onboarding_state'] }}
                </div>
            @endif

            @if($connection && $connection['onboarding_state'] === 'ready')
                <div class="alert alert-success">
                    <i class="bi bi-check-circle"></i>
                    {{ translate('WhatsApp is connected and ready to send messages!') }}
                </div>
                <a href="{{ route('user.whatsapp.index') }}" class="i-btn btn--primary">
                    <i class="bi bi-arrow-right"></i> {{ translate('Go to WhatsApp Settings') }}
                </a>
            @else
                @if($connection && in_array($connection['onboarding_state'], ['authorization_received','validating_assets','registration_pending','webhook_subscription_pending','health_check_pending']))
                    <div class="alert alert-warning">
                        <i class="bi bi-clock-history"></i>
                        {{ translate('Onboarding in progress. Please check back later.') }}
                    </div>
                @endif

                <div id="onboarding-status" class="mb-3" style="display:none;">
                    <div class="d-flex align-items-center">
                        <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                        <span>{{ translate('Completing WhatsApp setup...') }}</span>
                    </div>
                </div>

                <button id="whatsapp-embedded-signup"
                        class="i-btn btn--primary btn--lg"
                        data-config-id="{{ $embeddedSignupConfigId }}"
                        data-app-id="{{ $metaAppId }}"
                        data-redirect-uri="{{ $redirectUri }}">
                    <i class="bi bi-whatsapp"></i> {{ translate('Connect WhatsApp Business') }}
                </button>

                <div class="mt-4 small text-muted">
                    <p>
                        <i class="bi bi-shield-check"></i>
                        {{ translate('You will be redirected to Meta to authorize GrowthBoost.') }}
                    </p>
                    <p class="mb-0">
                        <i class="bi bi-info-circle"></i>
                        {{ translate('No credentials beyond what Meta requires are stored by GrowthBoost.') }}
                    </p>
                </div>
            @endif
        </div>
    </div>
    {{-- Meta JavaScript SDK for Embedded Signup v4 --}}
    <script>
        window.GrowthBoost = window.GrowthBoost || {};
        window.GrowthBoost.onboardingConfigId = "{{ $embeddedSignupConfigId }}";
        window.GrowthBoost.redirectUri = "{{ $redirectUri }}";
        window.GrowthBoost.statusUrl = "{{ route('user.whatsapp.onboarding.status') }}";
        window.GrowthBoost.checkIntervalMs = 15000;

        window.fbAsyncInit = function () {
            FB.init({
                xfbml: true,
                version: 'v18.0',
                appId: "{{ $metaAppId }}",
                autoLogAppEvents: false,
                cookie: false,
            });
        };

        (function (d, s, id) {
            var js, fjs = d.getElementsByTagName(s)[0];
            if (d.getElementById(id)) return;
            js = d.createElement(s); js.id = id;
            js.src = "https://connect.facebook.net/en_US/sdk.js";
            fjs.parentNode.insertBefore(js, fjs);
        }(document, 'script', 'facebook-jssdk'));

        document.addEventListener('DOMContentLoaded', function () {
            var btn = document.getElementById('whatsapp-embedded-signup');
            if (!btn) return;

            btn.addEventListener('click', function () {
                if (typeof FB === 'undefined' || !FB.ui) {
                    alert("{{ translate('Meta SDK not loaded yet. Please try again.') }}");
                    return;
                }

                var statusEl = document.getElementById('onboarding-status');
                if (statusEl) statusEl.style.display = 'block';
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + "{{ translate('Setting up...') }}";

                FB.ui({
                    method: 'whatsapp_embedded_signup',
                    config_id: "{{ $embeddedSignupConfigId }}",
                    redirect_uri: "{{ $redirectUri }}",
                    size: 'small',
                }, function (response) {
                    statusEl.style.display = 'none';
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-whatsapp"></i> {{ translate("Connect WhatsApp Business") }}';

                    if (response && !response.error) {
                        setTimeout(function () {
                            window.location.reload();
                        }, 1000);
                    }
                });
            });

            var state = "{{ $connection?->onboarding_state ?? '' }}";
            if (state && state !== 'ready' && state !== 'not_connected' && state !== 'failed' && state !== 'action_required') {
                setInterval(function () {
                    fetch(window.GrowthBoost.statusUrl)
                        .then(r => r.json())
                        .then(function (data) {
                            if (data.onboarding_state === 'ready') {
                                window.location.reload();
                            }
                        })
                        .catch(function () {});
                }, window.GrowthBoost.checkIntervalMs);
            }
        });
    </script>
@endsection
