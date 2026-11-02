@extends('admin.layouts.master')
@section('content')
    <div class="i-card-md">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title">{{ translate("POD Management") }}</h4>
            <a href="{{ route("admin.pods.create") }}" class="i-btn btn--sm success"><i class="las la-plus"></i> {{ translate("Add POD") }}</a>
        </div>
        <div class="card-body">
            <form method="get" class="row g-2 mb-3">
                <div class="col-md-5"><input name="search" value="{{ request()->search }}" class="form-control" placeholder="{{ translate("Search name/description") }}"></div>
                <div class="col-md-3"><select name="status" class="form-control"><option value="">{{ translate("All statuses") }}</option>@foreach(["active","suspended","archived"] as $s)<option value="{{ $s }}" {{ request()->status==$s?"selected":"" }}>{{ ucfirst($s) }}</option>@endforeach</select></div>
                <div class="col-md-2"><button class="i-btn btn--sm info">{{ translate("Filter") }}</button></div>
            </form>
            <div class="table-responsive"><table class="table">
                <thead><tr><th>{{ translate("Name") }}</th><th>{{ translate("Visibility") }}</th><th>{{ translate("Join") }}</th><th>{{ translate("Status") }}</th><th>{{ translate("Members") }}</th><th>{{ translate("Posts") }}</th><th>{{ translate("Action") }}</th></tr></thead>
                <tbody>@forelse($pods as $pod)<tr><td><a href="{{ route("admin.pods.show", $pod->id) }}">{{ $pod->name }}</a><br><small class="text-muted">{{ $pod->slug }}</small></td><td>{{ $pod->visibility ?? "public" }}</td><td>{{ $pod->join_policy ?? "open" }}</td><td>{{ $pod->status ?? "active" }}</td><td>{{ $pod->members_count }}</td><td>{{ $pod->posts_count }}</td><td class="d-flex gap-1"><a href="{{ route("admin.pods.show", $pod->id) }}" class="i-btn btn--sm info">View</a><a href="{{ route("admin.pods.edit", $pod->id) }}" class="i-btn btn--sm success">Edit</a></td></tr>@empty<tr><td colspan="7" class="text-center">{{ translate("No PODs yet.") }}</td></tr>@endforelse</tbody>
            </table></div>
            <div class="mt-3">{{ $pods->links() }}</div>
        </div>
    </div>
@endsection
