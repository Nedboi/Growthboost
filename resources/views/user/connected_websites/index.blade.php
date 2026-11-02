@extends('layouts.master')
@push('style-include')
    <link nonce="{{ csp_nonce() }}" href="{{asset('assets/global/css/datepicker/daterangepicker.css')}}" rel="stylesheet" type="text/css" />
@endpush
@section('content')
    <div class="i-card-md">
        <div class="card-header">
            <h4 class="card-title">{{translate('Connected Websites')}}</h4>
            <a href="{{ route('user.connected-websites.create') }}" class="i-btn btn--primary btn--lg">
                <i class="bi bi-plus"></i> {{translate('Connect New Website')}}
            </a>
        </div>
        <div class="card-body">
            @if($connectedWebsites->count() > 0)
                <div class="row">
                    @foreach($connectedWebsites as $website)
                        <div class="col-lg-4 col-md-6 mb-4">
                            <div class="i-card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <h5 class="card-title">{{ $website->name }}</h5>
                                        <span class="badge {{ $website->status === 'connected' ? 'bg-success' : ($website->status === 'error' ? 'bg-danger' : 'bg-warning') }}">
                                            {{ ucfirst($website->status) }}
                                        </span>
                                    </div>
                                    <p class="card-text text-muted">
                                        <i class="bi bi-link"></i> {{ $website->website_url }}
                                    </p>
                                    <p class="card-text text-muted small">
                                        <i class="bi bi-connector"></i> {{ ucfirst(str_replace('_', ' ', $website->connector_type)) }}
                                    </p>
                                    @if($website->last_sync_at)
                                        <p class="card-text text-muted small">
                                            <i class="bi bi-clock"></i> {{ translate('Last sync') }}: {{ $website->last_sync_at->diffForHumans() }}
                                        </p>
                                    @endif
                                    @if($website->last_error_message)
                                        <div class="mt-2 p-2 bg-light rounded">
                                            <small class="text-danger">{{ $website->last_error_message }}</small>
                                        </div>
                                    @endif
                                </div>
                                <div class="card-footer">
                                    <div class="d-flex gap-2">
                                        <a href="{{ route('user.connected-websites.edit', $website->uid) }}" class="i-btn btn--sm info circle">
                                            <i class="bi bi-pen"></i>
                                        </a>
                                        @if($website->status === 'connected')
                                            <button onclick="syncWebsite({{ $website->id }})" class="i-btn btn--sm primary circle">
                                                <i class="bi bi-arrow-clockwise"></i>
                                            </button>
                                        @endif
                                        @if($website->status === 'error')
                                            <button onclick="testConnection({{ $website->id }})" class="i-btn btn--sm warning circle">
                                                <i class="bi bi-check-circle"></i>
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="text-center py-5">
                    <i class="bi bi-link-2 display-4 text-muted"></i>
                    <h5 class="mt-3">{{ translate('No connected websites yet') }}</h5>
                    <p class="text-muted">{{ translate('Connect your website to sync products, categories, and media automatically.') }}</p>
                    <a href="{{ route('user.connected-websites.create') }}" class="i-btn btn--primary">
                        <i class="bi bi-plus"></i> {{ translate('Connect First Website') }}
                    </a>
                </div>
            @endif
        </div>
    </div>
@endsection

@push('script-push')
<script nonce="{{ csp_nonce() }}">
(function($){
    "use strict";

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
})(jQuery);
</script>
@endpush