@extends('layouts.master')
@push('style-include')
    <link nonce="{{ csp_nonce() }}" href="{{ asset('assets/global/css/select2/select2.min.css') }}" rel="stylesheet" type="text/css" />
@endpush
@section('content')
    <div class="i-card-md">
        <div class="card-header">
            <h4 class="card-title">{{ translate('Edit Website') }} - {{ $connectedWebsite->name }}</h4>
        </div>
        <div class="card-body">
            <form action="{{ route('user.connected-websites.update', $connectedWebsite->uid) }}" method="POST" id="websiteForm">
                @csrf
                @method('PUT')

                <div class="alert alert-info">
                    <i class="bi bi-info-circle"></i> {{ translate('You can only edit the name and settings. Changing the connector type requires reconnecting.') }}
                </div>

                <div class="row">
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="name" class="form-label">{{ translate('Website Name') }} <small class="text-danger">*</small></label>
                            <input type="text" class="form-control" id="name" name="name" value="{{ old('name', $connectedWebsite->name) }}" required>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="connector_type" class="form-label">{{ translate('Connector Type') }}</label>
                            <input type="text" class="form-control" value="{{ ucfirst(str_replace('_', ' ', $connectedWebsite->connector_type)) }}" readonly>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="website_url" class="form-label">{{ translate('Website URL') }}</label>
                            <input type="url" class="form-control" id="website_url" name="website_url" value="{{ old('website_url', $connectedWebsite->website_url) }}" readonly>
                        </div>
                    </div>
                </div>

                <div class="form-inner mb-3">
                    <label for="settings" class="form-label">{{ translate('Additional Settings (JSON)') }}</label>
                    <textarea class="form-control" id="settings" name="settings" rows="3">{{ old('settings', $connectedWebsite->settings ? json_encode($connectedWebsite->settings) : '') }}</textarea>
                </div>

                <div class="alert alert-warning">
                    <i class="bi bi-exclamation-triangle"></i> {{ translate('Warning: Changing credentials may break the connection.') }}
                    <a href="{{ route('user.connected-websites.test', $connectedWebsite->uid) }}" class="btn btn-sm btn-warning ms-2">{{ translate('Test Connection') }}</a>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('user.connected-websites.index') }}" class="i-btn btn--md capsuled">
                        {{ translate('Cancel') }}
                    </a>
                    <button type="submit" class="i-btn btn--md btn--primary">
                        {{ translate('Update') }}
                    </button>
                </div>
            </form>

            @if($connectedWebsite->status === 'connected')
                <div class="mt-4">
                    <button class="i-btn btn--md warning" onclick="testConnection({{ $connectedWebsite->id }})">
                        <i class="bi bi-check-circle"></i> {{ translate('Test Connection') }}
                    </button>
                    <button class="i-btn btn--md secondary" onclick="syncWebsite({{ $connectedWebsite->id }})">
                        <i class="bi bi-arrow-clockwise"></i> {{ translate('Sync Now') }}
                    </button>
                </div>
            @endif

            @if($connectedWebsite->status === 'error')
                <div class="mt-4">
                    <button class="i-btn btn--md success" onclick="testConnection({{ $connectedWebsite->id }})">
                        <i class="bi bi-check-circle"></i> {{ translate('Retry Connection') }}
                    </button>
                </div>
            @endif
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

    function syncWebsite(websiteId) {
        $.post('{{ route('user.connected-websites.sync', 0) }}'.replace('0', websiteId), {
            _token: $('meta[name="csrf-token"]').attr('content')
        }, function(response) {
            if (response.success) {
                toastr.success('{{ translate("Sync completed successfully") }}');
                location.reload();
            } else {
                toastr.error(response.message || '{{ translate("Sync failed") }}');
            }
        });
    }

    function testConnection(websiteId) {
        $.post('{{ route('user.connected-websites.test', 0) }}'.replace('0', websiteId), {
            _token: $('meta[name="csrf-token"]').attr('content')
        }, function(response) {
            if (response.success) {
                toastr.success('{{ translate("Connection successful") }}');
                location.reload();
            } else {
                toastr.error(response.message || '{{ translate("Connection failed") }}');
            }
        });
    }

    $('#websiteForm').on('submit', function(e) {
        var submitBtn = $(this).find('button[type="submit"]');
        submitBtn.prop('disabled', true).html('<i class="bi bi-hourglass"></i> ' + submitBtn.text());
    });
})(jQuery);
</script>
@endpush