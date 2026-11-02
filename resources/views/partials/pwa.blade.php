{{--
    PWA bootstrap partial.
    Included by both layouts (marketing master + mobile app shell).
    Renders manifest/apple meta, SW config globals, and loads pwa.css/pwa.js.
--}}
@php
    // Service worker lives at the app root (project docroot) so its default
    // scope covers the whole app, including sub-path deploys like /GrowthBoost.
    $gbSwUrl = url('sw.js');
    $gbPwaScope = url('/') . '/';
    $gbPwaIconUrl = asset('public/pwa/icons/icon-192.png');
@endphp
<link nonce="{{ csp_nonce() }}" rel="manifest" href="{{ route('pwa.manifest') }}">
<link nonce="{{ csp_nonce() }}" rel="apple-touch-icon" sizes="180x180" href="{{ asset('public/pwa/icons/apple-touch-icon.png') }}">
<link nonce="{{ csp_nonce() }}" rel="icon" type="image/png" sizes="192x192" href="{{ asset('public/pwa/icons/icon-192.png') }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ site_settings('user_site_name', site_settings('site_name')) }}">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="format-detection" content="telephone=no">
<link nonce="{{ csp_nonce() }}" rel="stylesheet" href="{{ asset('assets/frontend/css/pwa.css') }}">
<script nonce="{{ csp_nonce() }}">
    window.gbPwaWorkerUrl = @json($gbSwUrl);
    window.gbPwaScope = @json($gbPwaScope);
    window.gbPwaIcon = @json($gbPwaIconUrl);
</script>
