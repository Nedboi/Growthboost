@extends('admin.layouts.master')
@section('content')
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0">{{ translate('Store Creation Requests') }}</h5>
        <span class="badge bg-{{ $stats['pending'] > 0 ? 'warning' : 'success' }}">
            {{ translate('Pending: ') . $stats['pending'] }}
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
                <div class="text-center p-2 bg-warning/10 rounded">
                    <h6 class="mb-1 text-warning">{{ $stats['pending'] }}</h6>
                    <small class="text-warning">{{ translate('Pending') }}</small>
                </div>
            </div>
            <div class="col-md-2">
                <div class="text-center p-2 bg-success/10 rounded">
                    <h6 class="mb-1 text-success">{{ $stats['approved'] }}</h6>
                    <small class="text-success">{{ translate('Approved') }}</small>
                </div>
            </div>
            <div class="col-md-2">
                <div class="text-center p-2 bg-danger/10 rounded">
                    <h6 class="mb-1 text-danger">{{ $stats['rejected'] }}</h6>
                    <small class="text-danger">{{ translate('Rejected') }}</small>
                </div>
            </div>
            <div class="col-md-2">
                <div class="text-center p-2 bg-info/10 rounded">
                    <h6 class="mb-1 text-info">{{ $stats['completed'] }}</h6>
                    <small class="text-info">{{ translate('Completed') }}</small>
                </div>
            </div>
        </div>

        <form method="GET" class="row g-3 mb-4">
            <div class="col-md-4">
                <select name="status" class="form-select" onchange="this.form.submit()">
                    <option value="" {{ request('status') === '' ? 'selected' : '' }}>{{ translate('All Status') }}</option>
                    <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>{{ translate('Pending') }}</option>
                    <option value="approved" {{ request('status') === 'approved' ? 'selected' : '' }}>{{ translate('Approved') }}</option>
                    <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>{{ translate('Rejected') }}</option>
                    <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>{{ translate('Completed') }}</option>
                </select>
            </div>
            <div class="col-md-6">
                <input type="text" name="search" class="form-control" placeholder="{{ translate('Search store name, user, or email...') }}" value="{{ request('search') }}" />
            </div>
            <div class="col-md-2">
                <button type="submit" class="i-btn btn--primary w-100">{{ translate('Search') }}</button>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>{{ translate('Store Name') }}</th>
                        <th>{{ translate('User') }}</th>
                        <th>{{ translate('Tenant') }}</th>
                        <th>{{ translate('Subdomain') }}</th>
                        <th>{{ translate('Status') }}</th>
                        <th>{{ translate('Requested') }}</th>
                        <th>{{ translate('Reviewed') }}</th>
                        <th>{{ translate('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($requests as $req)
                    <tr>
                        <td>
                            <strong>{{ $req->store_name }}</strong>
                            @if($req->payment_trx_code)
                                <br><small class="text-muted">{{ translate('Trx:') }} {{ $req->payment_trx_code }}</small>
                            @endif
                        </td>
                        <td>
                            <a href="{{ route('admin.user.show', $req->user_id) }}">{{ $req->user->name ?? $req->user->email }}</a><br>
                            <small class="text-muted">{{ $req->user->email }}</small>
                        </td>
                        <td>
                            {{ $req->tenant->company_name ?? translate('Unknown') }}<br>
                            <small class="text-muted">{{ $req->tenant->domain ?? '-' }}</small>
                        </td>
                        <td>
                            {{ $req->requested_subdomain ?? translate('N/A') }}
                        </td>
                        <td>
                            <span class="badge {{ $req->status === 'pending' ? 'bg-warning text-dark' : ($req->status === 'approved' ? 'bg-success' : ($req->status === 'rejected' ? 'bg-danger' : 'bg-info')) }}">
                                {{ ucfirst(str_replace('_', ' ', $req->status)) }}
                            </span>
                        </td>
                        <td>{{ $req->created_at->diffForHumans() }}</td>
                        <td>
                            @if($req->reviewed_at)
                                {{ $req->reviewed_at->diffForHumans() }}<br>
                                <small class="text-muted">{{ $req->reviewer->name ?? 'Admin' }}</small>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td>
                            <div class="btn-group" role="group">
                                @if($req->status === 'pending')
                                    <a href="{{ route('admin.store-creation.approve', $req->uid) }}" class="i-btn btn--success btn--sm" onclick="return confirm('{{ translate('Approve this store creation request?') }}')">
                                        <i class="bi bi-check"></i>
                                    </a>
                                    <a href="{{ route('admin.store-creation.reject', $req->uid) }}" class="i-btn btn--danger btn--sm" onclick="return confirm('{{ translate('Reject this store creation request?') }}')">
                                        <i class="bi bi-x"></i>
                                    </a>
                                @else
                                    <a href="{{ route('admin.store-creation.show', $req->uid) }}" class="i-btn btn--info btn--sm">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">{{ translate('No store creation requests found.') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            {{ $requests->links() }}
        </div>
    </div>
</div>
@endsection
