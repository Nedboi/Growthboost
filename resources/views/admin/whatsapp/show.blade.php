@extends('admin.layouts.master')
@section('content')
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0">{{ translate('Integration Details') }}</h5>
        <a href="{{ route('admin.whatsapp.provisioning') }}" class="i-btn btn--outline-secondary btn--sm">
            <i class="bi bi-arrow-left"></i> {{ translate('Back') }}
        </a>
    </div>
    <div class="card-body">
        <div class="row mb-4">
            <div class="col-md-6">
                <h6>{{ translate('Tenant') }}</h6>
                <p class="mb-1">{{ $integration->tenant->company_name ?? translate('Unknown') }}</p>
                <p class="text-muted small">{{ $integration->tenant->domain ?? '-' }}</p>
            </div>
            <div class="col-md-6">
                <h6>{{ translate('Integration ID') }}</h6>
                <p class="mb-1">#{{ $integration->id }}</p>
                <p class="text-muted small">{{ translate('Provider: ') }}whatjet</p>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="card mb-3">
                    <div class="card-header">{{ translate('Connection Details') }}</div>
                    <div class="card-body">
                        <table class="table table-borderless">
                            <tr><th>{{ translate('Phone Number ID') }}</th><td>{{ $integration->phone_number_id }}</td></tr>
                            <tr><th>{{ translate('Display Number') }}</th><td>{{ $integration->display_phone_number }}</td></tr>
                            <tr><th>{{ translate('WABA ID') }}</th><td>{{ $integration->waba_id }}</td></tr>
                            <tr><th>{{ translate('Provider Account ID') }}</th><td>{{ $integration->provider_account_id }}</td></tr>
                            <tr><th>{{ translate('Provider User ID') }}</th><td>{{ $integration->provider_user_id }}</td></tr>
                            <tr><th>{{ translate('Business Email') }}</th><td>{{ $integration->business_email }}</td></tr>
                            <tr><th>{{ translate('Connection Status') }}</th>
                                <td><span class="badge {{ $integration->connection_status === 'active' ? 'bg-success' : 'bg-danger' }}">{{ ucfirst($integration->connection_status) }}</span></td>
                            </tr>
                            <tr><th>{{ translate('Provisioning Status') }}</th>
                                <td><span class="badge {{ $integration->provisioning_status === 'ACTIVE' ? 'bg-success' : 'bg-secondary' }}">{{ $integration->provisioning_status }}</span></td>
                            </tr>
                            <tr><th>{{ translate('Meta Onboarding') }}</th><td>{{ $integration->meta_onboarding_status }}</td></tr>
                            <tr><th>{{ translate('AI Enabled') }}</th><td>{{ $integration->ai_enabled ? translate('Yes') : translate('No') }}</td></tr>
                            <tr><th>{{ translate('Webhook Sync') }}</th><td>{{ $integration->webhook_sync_status }}</td></tr>
                            <tr><th>{{ translate('Last Synced') }}</th><td>{{ $integration->last_synced_at?->toIso8601String() ?: translate('Never') }}</td></tr>
                            <tr><th>{{ translate('Last Webhook Received') }}</th><td>{{ $integration->last_webhook_received_at?->toIso8601String() ?: translate('Never') }}</td></tr>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card mb-3">
                    <div class="card-header">{{ translate('Admin Actions') }}</div>
                    <div class="card-body d-grid gap-2">
                        @if($integration->connection_status === 'active')
                            <a href="{{ route('admin.whatsapp.suspend', $integration->id) }}" class="i-btn btn--warning" onclick="return confirm('{{ translate('Suspend this WhatsApp account?') }}')">
                                <i class="bi bi-pause"></i> {{ translate('Suspend Account') }}
                            </a>
                            <a href="{{ route('admin.whatsapp.disconnect', $integration->id) }}" class="i-btn btn--danger" onclick="return confirm('{{ translate('Disconnect this WhatsApp account? Meta assets and message history will be preserved.') }}')">
                                <i class="bi bi-unplugged"></i> {{ translate('Disconnect Integration') }}
                            </a>
                        @elseif($integration->connection_status === 'suspended')
                            <a href="{{ route('admin.whatsapp.activate', $integration->id) }}" class="i-btn btn--success">
                                <i class="bi bi-play"></i> {{ translate('Activate Account') }}
                            </a>
                        @elseif(in_array($integration->connection_status, ['failed', 'disconnected']))
                            <a href="{{ route('admin.whatsapp.retry', $integration->id) }}" class="i-btn btn--primary">
                                <i class="bi bi-arrow-repeat"></i> {{ translate('Retry Provisioning') }}
                            </a>
                        @endif

                        <a href="{{ route('admin.whatsapp.resync', $integration->id) }}" class="i-btn btn--outline-secondary" onclick="return confirm('{{ translate('Resynchronize history?') }}')">
                            <i class="bi bi-arrows-collapse"></i> {{ translate('Resynchronize History') }}
                        </a>

                        <a href="{{ route('admin.whatsapp.health', $integration->id) }}" class="i-btn btn--info" target="_blank">
                            <i class="bi bi-heart-pulse"></i> {{ translate('Check Health') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection