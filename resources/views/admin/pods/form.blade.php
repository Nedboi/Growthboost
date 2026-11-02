@extends('admin.layouts.master')
@section('content')
    <div class="i-card-md">
        <div class="card-header"><h4 class="card-title">{{ $pod->exists ? translate("Edit POD") : translate("Create POD") }}</h4></div>
        <div class="card-body">
            <form method="post" action="{{ $pod->exists ? route("admin.pods.update", $pod->id) : route("admin.pods.store") }}">@csrf
                <div class="row">
                    <div class="col-md-6 mb-3"><label class="form-label">{{ translate("Name") }} *</label><input name="name" value="{{ old("name", $pod->name) }}" class="form-control" required></div>
                    <div class="col-md-6 mb-3"><label class="form-label">{{ translate("Slug") }}</label><input name="slug" value="{{ old("slug", $pod->slug) }}" class="form-control" placeholder="auto-generated"></div>
                </div>
                <div class="mb-3"><label class="form-label">{{ translate("Description") }}</label><textarea name="description" rows="3" class="form-control">{{ old("description", $pod->description) }}</textarea></div>
                <div class="row">
                    <div class="col-md-3 mb-3"><label class="form-label">{{ translate("Status") }}</label><select name="status" class="form-control">@foreach(["active","suspended","archived"] as $s)<option value="{{ $s }}" {{ old("status", $pod->status ?? "active")==$s?"selected":"" }}>{{ ucfirst($s) }}</option>@endforeach</select><small class="text-muted">Suspended/archived PODs create no new notifications.</small></div>
                    <div class="col-md-3 mb-3"><label class="form-label">{{ translate("Visibility") }}</label><select name="visibility" class="form-control">@foreach(["public","private","invite_only"] as $v)<option value="{{ $v }}" {{ old("visibility", $pod->visibility ?? "public")==$v?"selected":"" }}>{{ $v }}</option>@endforeach</select></div>
                    <div class="col-md-3 mb-3"><label class="form-label">{{ translate("Join policy") }}</label><select name="join_policy" class="form-control">@foreach(["open","approval","invitation"] as $j)<option value="{{ $j }}" {{ old("join_policy", $pod->join_policy ?? "open")==$j?"selected":"" }}>{{ $j }}</option>@endforeach</select></div>
                    <div class="col-md-3 mb-3"><label class="form-label">{{ translate("Member limit") }}</label><input type="number" min="1" name="member_limit" value="{{ old("member_limit", $pod->member_limit) }}" class="form-control"></div>
                </div>
                <button class="i-btn btn--md btn--primary">{{ translate("Save POD") }}</button> <a href="{{ route("admin.pods.index") }}" class="i-btn btn--md">{{ translate("Cancel") }}</a>
            </form>
        </div>
    </div>
@endsection
