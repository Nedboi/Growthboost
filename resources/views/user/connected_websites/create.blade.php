@extends('layouts.master')
@push('style-include')
    <link nonce="{{ csp_nonce() }}" href="{{ asset('assets/global/css/select2/select2.min.css') }}" rel="stylesheet" type="text/css" />
@endpush
@section('content')
    <div class="i-card-md">
        <div class="card-header">
            <h4 class="card-title">{{ isset($connectedWebsite) ? translate('Edit Website') : translate('Connect New Website') }}</h4>
        </div>
        <div class="card-body">
            <form action="{{ isset($connectedWebsite) ? route('user.connected-websites.update', $connectedWebsite->uid) : route('user.connected-websites.store') }}" method="POST" id="websiteForm">
                @csrf
                @if(isset($connectedWebsite))
                    @method('PUT')
                @endif

                <div class="row">
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="name" class="form-label">{{ translate('Website Name') }} <small class="text-danger">*</small></label>
                            <input type="text" class="form-control" id="name" name="name" value="{{ old('name', $connectedWebsite->name ?? '') }}" required>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="connector_type" class="form-label">{{ translate('Connector Type') }} <small class="text-danger">*</small></label>
                            <select class="select2" id="connector_type" name="connector_type" required>
                                <option value="">{{ translate('Select Connector') }}</option>
                                <option value="woocommerce" {{ old('connector_type', $connectedWebsite->connector_type ?? '') === 'woocommerce' ? 'selected' : '' }}>WooCommerce</option>
                                <option value="wordpress" {{ old('connector_type', $connectedWebsite->connector_type ?? '') === 'wordpress' ? 'selected' : '' }}>WordPress</option>
                                <option value="shopify" {{ old('connector_type', $connectedWebsite->connector_type ?? '') === 'shopify' ? 'selected' : '' }}>Shopify</option>
                                <option value="nazmart" {{ old('connector_type', $connectedWebsite->connector_type ?? '') === 'nazmart' ? 'selected' : '' }}>Nazmart</option>
                                <option value="vendora" {{ old('connector_type', $connectedWebsite->connector_type ?? '') === 'vendora' ? 'selected' : '' }}>Vendora</option>
                                <option value="hexacom" {{ old('connector_type', $connectedWebsite->connector_type ?? '') === 'hexacom' ? 'selected' : '' }}>HexaCom</option>
                                <option value="rest_api" {{ old('connector_type', $connectedWebsite->connector_type ?? '') === 'rest_api' ? 'selected' : '' }}>REST API</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="website_url" class="form-label">{{ translate('Website URL') }} <small class="text-danger">*</small></label>
                            <input type="url" class="form-control" id="website_url" name="website_url" value="{{ old('website_url', $connectedWebsite->website_url ?? '') }}" placeholder="https://example.com" required>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="api_url" class="form-label">{{ translate('API URL') }}</label>
                            <input type="url" class="form-control" id="api_url" name="api_credentials[api_url]" value="{{ old('api_credentials.api_url', $connectedWebsite->api_credentials['api_url'] ?? '') }}" placeholder="https://example.com/wp-json">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="consumer_key" class="form-label">{{ translate('Consumer Key / Client ID') }}</label>
                            <input type="text" class="form-control" id="consumer_key" name="api_credentials[consumer_key]" value="{{ old('api_credentials.consumer_key', $connectedWebsite->api_credentials['consumer_key'] ?? '') }}">
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="consumer_secret" class="form-label">{{ translate('Consumer Secret / Client Secret') }}</label>
                            <input type="password" class="form-control" id="consumer_secret" name="api_credentials[consumer_secret]" value="{{ old('api_credentials.consumer_secret', $connectedWebsite->api_credentials['consumer_secret'] ?? '') }}">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="access_token" class="form-label">{{ translate('Access Token / API Token') }}</label>
                            <input type="password" class="form-control" id="access_token" name="api_credentials[access_token]" value="{{ old('api_credentials.access_token', $connectedWebsite->api_credentials['access_token'] ?? '') }}">
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="username" class="form-label">{{ translate('Username') }}</label>
                            <input type="text" class="form-control" id="username" name="api_credentials[username]" value="{{ old('api_credentials.username', $connectedWebsite->api_credentials['username'] ?? '') }}">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="application_password" class="form-label">{{ translate('Application Password') }}</label>
                            <input type="password" class="form-control" id="application_password" name="api_credentials[application_password]" value="{{ old('api_credentials.application_password', $connectedWebsite->api_credentials['application_password'] ?? '') }}">
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="token" class="form-label">{{ translate('Bearer Token') }}</label>
                            <input type="password" class="form-control" id="token" name="api_credentials[token]" value="{{ old('api_credentials.token', $connectedWebsite->api_credentials['token'] ?? '') }}">
                        </div>
                    </div>
                </div>

                <div class="form-inner mb-3">
                    <label for="settings" class="form-label">{{ translate('Additional Settings (JSON)') }}</label>
                    <textarea class="form-control" id="settings" name="settings" rows="3" placeholder='{"sync_products": true, "sync_categories": true}'>{{ old('settings', $connectedWebsite->settings ? json_encode($connectedWebsite->settings) : '') }}</textarea>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('user.connected-websites.index') }}" class="i-btn btn--md capsuled">
                        {{ translate('Cancel') }}
                    </a>
                    <button type="submit" class="i-btn btn--md btn--primary">
                        {{ isset($connectedWebsite) ? translate('Update') : translate('Connect') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('script-include')
    <script nonce="{{ csp_nonce() }}" src="{{ asset('assets/global/js/select2/select2.full.min.js') }}"></script>
@endpush

@push('script-push')
<script nonce="{{ csp_nonce() }}">
(function($){
    "use strict";

    $('.select2').select2({
        placeholder: "{{ translate('Select Option') }}",
        allowClear: true
    });

    $('#websiteForm').on('submit', function(e) {
        var submitBtn = $(this).find('button[type="submit"]');
        submitBtn.prop('disabled', true).html('<i class="bi bi-hourglass"></i> ' + submitBtn.text());
    });
})(jQuery);
</script>
@endpush