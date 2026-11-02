@php
    $fbApiKey      = site_settings('firebase_api_key');
    $fbAuthDomain  = site_settings('firebase_auth_domain');
    $fbProjectId   = site_settings('firebase_project_id');
    $firebaseReady = $fbApiKey && $fbAuthDomain && $fbProjectId;
@endphp

<div class="google-auth-wrapper mb-3">
    @if($firebaseReady)
        {{-- Firebase popup sign-in (works even when OAuth redirect creds are not set) --}}
        <button type="button" id="firebase-google-btn" class="i-btn btn--auth btn--lg capsuled w-100 google-btn">
            <i class="bi bi-google me-2"></i> {{ translate('Continue with Google') }}
        </button>
    @else
        {{-- Fallback: standard OAuth redirect (requires Google OAuth credentials in admin settings) --}}
        <a href="{{ route('auth.google.signup') }}" class="i-btn btn--auth btn--lg capsuled w-100 google-btn">
            <i class="bi bi-google me-2"></i> {{ translate('Continue with Google') }}
        </a>
    @endif
</div>

@if($firebaseReady)
    @push('script-include')
        <script nonce="{{ csp_nonce() }}" src="https://www.gstatic.com/firebasejs/10.12.2/firebase-app-compat.js"></script>
        <script nonce="{{ csp_nonce() }}" src="https://www.gstatic.com/firebasejs/10.12.2/firebase-auth-compat.js"></script>
    @endpush

    @push('script-push')
        <script nonce="{{ csp_nonce() }}">
            'use strict';

            (function () {
                var firebaseConfig = {
                    apiKey:            @json($fbApiKey),
                    authDomain:        @json($fbAuthDomain),
                    projectId:         @json($fbProjectId),
                    storageBucket:     @json(site_settings('firebase_storage_bucket') ?: ''),
                    messagingSenderId: @json(site_settings('firebase_messaging_sender_id') ?: ''),
                    appId:             @json(site_settings('firebase_app_id') ?: '')
                };

                firebase.initializeApp(firebaseConfig);

                var btn = document.getElementById('firebase-google-btn');
                if (!btn) return;

                btn.addEventListener('click', function () {
                    var provider = new firebase.auth.GoogleAuthProvider();
                    provider.setCustomParameters({ prompt: 'select_account' });

                    firebase.auth().signInWithPopup(provider).then(function (result) {
                        return result.user.getIdToken(true);
                    }).then(function (idToken) {
                        return fetch("{{ route('auth.firebase.google') }}", {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({ id_token: idToken })
                        });
                    }).then(function (response) {
                        return response.json();
                    }).then(function (data) {
                        if (data.status && data.redirect) {
                            window.location.href = data.redirect;
                        } else {
                            alert(data.message || 'Google sign-in failed. Please try again.');
                        }
                    }).catch(function (error) {
                        console.error(error);
                        alert(error.message || 'Google sign-in failed. Please try again.');
                    });
                });
            })();
        </script>
    @endpush
@endif