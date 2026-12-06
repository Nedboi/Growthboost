@extends('admin.layouts.master')
@section('content')
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0">{{ translate('WhatsApp Connection Requests') }}</h5>
        <span class="badge bg-{{ $requests->count() > 0 ? 'warning' : 'success' }}">
            {{ translate('Pending: ') . $requests->count() }}
        </span>
    </div>
    <div class="card-body">
        <form method="GET" class="row g-3 mb-4">
            <div class="col-md-6">
                <input type="text" name="search" class="form-control" placeholder="{{ translate('Search phone ID, business number, or tenant...') }}" value="{{ request('search') }}" />
            </div>
            <div class="col-md-2">
                <button type="submit" class="i-btn btn--primary w-100">{{ translate('Search') }}</button>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>{{ translate('Tenant') }}</th>
                        <th>{{ translate('Display Name') }}</th>
                        <th>{{ translate('Phone ID') }}</th>
                        <th>{{ translate('Business Number') }}</th>
                        <th>{{ translate('Submitted') }}</th>
                        <th>{{ translate('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($requests as $req)
                    <tr>
                        <td>
                            <a href="{{ route('admin.user.show', $req->tenant_id ?? 0) }}">{{ $req->tenant->company_name ?? translate('Unknown') }}</a><br>
                            <small class="text-muted">{{ $req->tenant->domain ?? '-' }}</small>
                        </td>
                        <td>{{ $req->display_name }}</td>
                        <td>{{ $req->phone_id }}</td>
                        <td>{{ $req->business_number ?? '-' }}</td>
                        <td>{{ $req->created_at->diffForHumans() }}</td>
                        <td>
                            <a href="{{ route('admin.whatsapp-requests.show', $req->id) }}" class="i-btn btn--info btn--sm">
                                <i class="bi bi-eye"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">{{ translate('No pending WhatsApp connection requests.') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            {{ $requests->links() }}
        </div>
    </div>
</div>
@endsection
