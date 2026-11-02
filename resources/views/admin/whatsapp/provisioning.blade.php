@extends('admin.layouts.master')
@section('content')
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0">{{ translate('WhatsApp Provisioning Centre') }}</h5>
        <span class="badge bg-{{ $stats['active'] > 0 ? 'success' : 'secondary' }}">
            {{ translate('Active: ') . $stats['active'] }}
        </span>
    </div>
    <div class="card-body">
        <div class="row mb-3">
            <div class="col-md-2">
                <div class="text-center p-2 bg-light rounded">
                    <h6 class="mb-1 text-muted">{{ $stats['total'] }}</h6>
                    <small class="text-muted">{{ translate('Total') }}</small>
                </div>
            </div>
            <div class="col-md-2">
                <div class="text-center p-2 bg-success/10 rounded">
                    <h6 class="mb-1 text-success">{{ $stats['active'] }}</h6>
                    <small class="text-success">{{ translate('Active') }}</small>
                </div>
            </div>
            <div class="col-md-2">
                <div class="text-center p-2 bg-warning/10 rounded">
                    <h6 class="mb-1 text-warning">{{ $stats['suspended'] }}</h6>
                    <small class="text-warning">{{ translate('Suspended') }}</small>
                </div>
            </div>
            <div class="col-md-2">
                <div class="text-center p-2 bg-danger/10 rounded">
                    <h6 class="mb-1 text-danger">{{ $stats['failed'] }}</h6>
                    <small class="text-danger">{{ translate('Failed') }}</small>
                </div>
            </div>
            <div class="col-md-2">
                <div class="text-center p-2 bg-secondary/10 rounded">
                    <h6 class="mb-1 text-secondary">{{ $stats['disconnected'] }}</h6>
                    <small class="text-secondary">{{ translate('Disconnected') }}</small>
                </div>
            </div>
            <div class="col-md-2">
                <div class="text-center p-2 bg-info/10 rounded">
                    <h6 class="mb-1 text-info">{{ $stats['pending'] }}</h6>
                    <small class="text-info">{{ translate('Pending') }}</small>
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>{{ translate('Tenant') }}</th>
                        <th>{{ translate('Phone Number') }}</th>
                        <th>{{ translate('WABA ID') }}</th>
                        <th>{{ translate('Provider Account') }}</th>
                        <th>{{ translate('Connection') }}</th>
                        <th>{{ translate('Provisioning') }}</th>
                        <th>{{ translate('AI') }}</th>
                        <th>{{ translate('Last Sync') }}</th>
                        <th>{{ translate('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($integrations as $integration)
                    <tr>
                        <td>
                            <a href="{{ route('admin.whatsapp.show', $integration->id) }}">
                                {{ $integration->tenant->company_name ?? translate('Unknown') }}
                            </a><br>
                            <small class="text-muted">{{ $integration->tenant->domain ?? '-' }}</small>
                        </td>
                        <td>{{ $integration->display_phone_number ?: $integration->phone_number_id }}</td>
                        <td>{{ $integration->waba_id }}</td>
                        <td>{{ $integration->provider_account_id }}</td>
                        <td>
                            <span class="badge {{ $integration->connection_status === 'active' ? 'bg-success' : ($integration->connection_status === 'suspended' ? 'bg-warning text-dark' : ($integration->connection_status === 'disconnected' ? 'bg-secondary' : 'bg-danger')) }}">
                                {{ ucfirst($integration->connection_status) }}
                            </span>
                        </td>
                        <td>
                            <span class="badge {{ $integration->provisioning_status === 'ACTIVE' ? 'bg-success' : ($integration->provisioning_status === 'FAILED' ? 'bg-danger' : 'bg-secondary') }}">
                                {{ $integration->provisioning_status }}
                            </span>
                        </td>
                        <td>
                            <span class="badge {{ $integration->ai_enabled ? 'bg-success' : 'bg-secondary' }}">
                                {{ $integration->ai_enabled ? translate('On') : translate('Off') }}
                            </span>
                        </td>
                        <td>
                            {{ $integration->last_synced_at?->diffForHumans() ?: translate('Never') }}
                        </td>
                        <td>
                            <div class="btn-group" role="group">
                                @if($integration->connection_status === 'active')
                                    <a href="{{ route('admin.whatsapp.suspend', $integration->id) }}" class="i-btn btn--warning btn--sm" onclick="return confirm('{{ translate('Suspend this WhatsApp account?') }}')">
                                        <i class="bi bi-pause"></i>
                                    </a>
                                    <a href="{{ route('admin.whatsapp.disconnect', $integration->id) }}" class="i-btn btn--danger btn--sm" onclick="return confirm('{{ translate('Disconnect this WhatsApp account? Meta assets and message history will be preserved.') }}')">
                                        <i class="bi bi-unplugged"></i>
                                    </a>
                                @elseif($integration->connection_status === 'suspended')
                                    <a href="{{ route('admin.whatsapp.activate', $integration->id) }}" class="i-btn btn--success btn--sm">
                                        <i class="bi bi-play"></i>
                                    </a>
                                @elseif(in_array($integration->connection_status, ['failed', 'disconnected']))
                                    <a href="{{ route('admin.whatsapp.retry', $integration->id) }}" class="i-btn btn--primary btn--sm">
                                        <i class="bi bi-arrow-repeat"></i>
                                    </a>
                                @endif
                                <a href="{{ route('admin.whatsapp.resync', $integration->id) }}" class="i-btn btn--outline-secondary btn--sm" onclick="return confirm('{{ translate('Resynchronize history?') }}')">
                                    <i class="bi bi-arrows-collapse"></i>
                                </a>
                                <a href="{{ route('admin.whatsapp.health', $integration->id) }}" class="i-btn btn--info btn--sm">
                                    <i class="bi bi-heart-pulse"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">{{ translate('No WhatsApp integrations found.') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            {{ $integrations->links() }}
        </div>
    </div>
</div>
@endsection