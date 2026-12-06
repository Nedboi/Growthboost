@extends('admin.layouts.master')
@section('content')
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0">{{ translate('WhatsApp Connection Request') }}</h5>
        <a href="{{ route('admin.whatsapp-requests.list') }}" class="i-btn btn--outline-secondary btn--sm">
            <i class="bi bi-arrow-left"></i> {{ translate('Back') }}
        </a>
    </div>
    <div class="card-body">
        <div class="row mb-4">
            <div class="col-md-6">
                <h6>{{ translate('Connection Details') }}</h6>
                <table class="table table-borderless">
                    <tr><th>{{ translate('Account Type') }}</th><td>{{ ucfirst($request->account_type ?? 'not specified') }}</td></tr>
                    <tr><th>{{ translate('Phone ID') }}</th><td>{{ $request->phone_id }}</td></tr>
                    <tr><th>{{ translate('Phone Number') }}</th><td>{{ $request->phone_number ?? '-' }}</td></tr>
                    <tr><th>{{ translate('WABA ID') }}</th><td>{{ $request->waba_id ?? translate('Not set yet') }}</td></tr>
                    <tr><th>{{ translate('Business Number') }}</th><td>{{ $request->business_number ?? '-' }}</td></tr>
                    <tr><th>{{ translate('Company Registration') }}</th><td>
                        @if($request->company_registration_path)
                            <a href="{{ Storage::url($request->company_registration_path) }}" target="_blank" class="i-btn btn--info btn--sm">
                                <i class="bi bi-file-earmark"></i> {{ translate('View Document') }}
                            </a>
                        @else
                            <span class="text-muted">{{ translate('Not uploaded yet') }}</span>
                        @endif
                    </td></tr>
                    <tr><th>{{ translate('Access Token') }}</th><td>
                        @if($request->access_token)
                            <span class="text-muted">****{{ substr($request->access_token, -4) }}</span>
                        @else
                            <span class="text-muted">{{ translate('Not set yet') }}</span>
                        @endif
                    </td></tr>
                    <tr><th>{{ translate('Status') }}</th>
                        <td><span class="badge bg-warning text-dark">{{ translate('Pending Admin Review') }}</span></td>
                    </tr>
                    <tr><th>{{ translate('Submitted At') }}</th><td>{{ $request->created_at->toFormattedDateString() }}</td></tr>
                </table>
            </div>
            <div class="col-md-6">
                <h6>{{ translate('Tenant') }}</h6>
                <table class="table table-borderless">
                    <tr><th>{{ translate('Company') }}</th><td>{{ $request->tenant->company_name ?? translate('Unknown') }}</td></tr>
                    <tr><th>{{ translate('Domain') }}</th><td>{{ $request->tenant->domain ?? '-' }}</td></tr>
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

        <div class="card">
            <div class="card-header">{{ translate('Approve Connection') }}</div>
            <div class="card-body">
                <p class="text-muted small mb-3">
                    {{ translate('To approve, set up the WABA on Meta first, then enter the confirmed WABA ID and access token below.') }}
                </p>
                <form method="POST" action="{{ route('admin.whatsapp-requests.approve', $request->id) }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">{{ translate('WABA ID') }} <span class="text-danger">*</span></label>
                        <input type="text" name="waba_id" class="form-control" value="{{ old('waba_id', $request->waba_id ?? '') }}" required />
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ translate('Access Token') }} <span class="text-danger">*</span></label>
                        <input type="text" name="access_token" class="form-control" value="{{ old('access_token', $request->access_token ?? '') }}" required />
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ translate('Admin Notes') }}</label>
                        <textarea name="admin_notes" class="form-control" rows="2" placeholder="{{ translate('Notes about this approval...') }}"></textarea>
                    </div>
                    <button type="submit" class="i-btn btn--success">{{ translate('Approve & Activate') }}</button>
                    <form method="POST" action="{{ route('admin.whatsapp-requests.reject', $request->id) }}" class="d-inline">
                        @csrf
                        <button type="submit" class="i-btn btn--danger ms-2" onclick="return confirm('{{ translate('Reject this WhatsApp connection request?') }}')">
                            {{ translate('Reject') }}
                        </button>
                    </form>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
