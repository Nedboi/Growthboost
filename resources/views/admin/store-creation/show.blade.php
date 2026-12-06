@extends('admin.layouts.master')
@section('content')
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0">{{ translate('Store Creation Request') }}</h5>
        <a href="{{ route('admin.store-creation.list') }}" class="i-btn btn--outline-secondary btn--sm">
            <i class="bi bi-arrow-left"></i> {{ translate('Back') }}
        </a>
    </div>
    <div class="card-body">
        <div class="row mb-4">
            <div class="col-md-6">
                <h6>{{ translate('Store Details') }}</h6>
                <table class="table table-borderless">
                    <tr><th>{{ translate('Store Name') }}</th><td><strong>{{ $request->store_name }}</strong></td></tr>
                    <tr><th>{{ translate('Requested Subdomain') }}</th><td>{{ $request->requested_subdomain ?? translate('Not specified') }}</td></tr>
                    <tr><th>{{ translate('Theme') }}</th><td>{{ $request->theme ?? translate('Default') }}</td></tr>
                    <tr><th>{{ translate('Status') }}</th>
                        <td><span class="badge {{ $request->status === 'pending' ? 'bg-warning text-dark' : ($request->status === 'approved' ? 'bg-success' : ($request->status === 'rejected' ? 'bg-danger' : 'bg-info')) }}">
                            {{ ucfirst(str_replace('_', ' ', $request->status)) }}
                        </span></td>
                    </tr>
                    <tr><th>{{ translate('Payment Trx Code') }}</th><td>{{ $request->payment_trx_code ?? '-' }}</td></tr>
                    <tr><th>{{ translate('Requested At') }}</th><td>{{ $request->created_at->toFormattedDateString() }}</td></tr>
                </table>
            </div>
            <div class="col-md-6">
                <h6>{{ translate('User & Tenant') }}</h6>
                <table class="table table-borderless">
                    <tr><th>{{ translate('User') }}</th><td>
                        <a href="{{ route('admin.user.show', $request->user_id) }}">{{ $request->user->name ?? $request->user->email }}</a><br>
                        <small class="text-muted">{{ $request->user->email }}</small>
                    </td></tr>
                    <tr><th>{{ translate('Tenant') }}</th><td>
                        {{ $request->tenant->company_name ?? translate('Unknown') }}<br>
                        <small class="text-muted">{{ $request->tenant->domain ?? '-' }}</small>
                    </td></tr>
                    <tr><th>{{ translate('Reviewed By') }}</th><td>
                        @if($request->reviewer)
                            {{ $request->reviewer->name ?? 'Admin' }}
                        @else
                            <span class="text-muted">{{ translate('Not reviewed yet') }}</span>
                        @endif
                    </td></tr>
                    <tr><th>{{ translate('Reviewed At') }}</th><td>
                        @if($request->reviewed_at)
                            {{ $request->reviewed_at->toFormattedDateString() }}
                        @else
                            <span class="text-muted">{{ translate('Not reviewed yet') }}</span>
                        @endif
                    </td></tr>
                </table>
            </div>
        </div>

        @if($request->admin_notes)
            <div class="card mb-3">
                <div class="card-header">{{ translate('Admin Notes') }}</div>
                <div class="card-body">
                    <p>{{ $request->admin_notes }}</p>
                </div>
            </div>
        @endif

        @if($request->storeLink)
            <div class="card mb-3">
                <div class="card-header">{{ translate('Provisioned Store Link') }}</div>
                <div class="card-body">
                    <table class="table table-borderless">
                        <tr><th>{{ translate('Store Name') }}</th><td>{{ $request->storeLink->store_name }}</td></tr>
                        <tr><th>{{ translate('Status') }}</th><td><span class="badge {{ $request->storeLink->status === 'active' ? 'bg-success' : 'bg-secondary' }}">{{ ucfirst($request->storeLink->status) }}</span></td></tr>
                        <tr><th>{{ translate('Storefront URL') }}</th><td>
                            @if($request->storeLink->storefront_url)
                                <a href="{{ $request->storeLink->storefront_url }}" target="_blank">{{ $request->storeLink->storefront_url }}</a>
                            @else
                                <span class="text-muted">{{ translate('Not available yet') }}</span>
                            @endif
                        </td></tr>
                        <tr><th>{{ translate('Subdomain') }}</th><td>{{ $request->storeLink->requested_subdomain }}</td></tr>
                    </table>
                </div>
            </div>
        @endif

        @if($request->status === 'pending')
            <div class="card">
                <div class="card-header">{{ translate('Review Request') }}</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.store-creation.approve', $request->uid) }}" class="d-inline me-2">
                        @csrf
                        <textarea name="admin_notes" class="form-control mb-2" rows="2" placeholder="{{ translate('Approval notes (optional)...') }}"></textarea>
                        <button type="submit" class="i-btn btn--success">{{ translate('Approve') }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.store-creation.reject', $request->uid) }}" class="d-inline">
                        @csrf
                        <input type="hidden" name="admin_notes" value="{{ old('admin_notes', 'Rejected by admin') }}" />
                        <button type="submit" class="i-btn btn--danger">{{ translate('Reject') }}</button>
                    </form>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
