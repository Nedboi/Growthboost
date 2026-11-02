@extends('layouts.master')
@section('content')
    <div class="i-card-md">
        <div class="card-header d-flex justify-content-between align-items-center"><h4 class="card-title">{{ translate("POD Notifications") }} ({{ $unread }} {{ translate("unread") }})</h4><a href="{{ route("user.communities.index") }}" class="i-btn btn--sm">{{ translate("All PODs") }}</a></div>
        <div class="card-body">
            @forelse($notifications as $n)<div class="border rounded p-3 mb-2 {{ $n->is_read ? "" : "bg-light" }}"><strong>{{ $n->title }}</strong><br><small class="text-muted">{{ optional($n->community)->name }} &middot; {{ $n->created_at->diffForHumans() }}</small><p class="mb-2">{{ $n->message }}</p><div class="d-flex gap-2">@if($n->community)<a href="{{ route("user.communities.show", $n->community->slug) }}" class="i-btn btn--sm info">{{ translate("Open feed") }}</a>@endif<form method="post" action="{{ route("user.pods.notifications.read", $n->id) }}">@csrf<button class="i-btn btn--sm">{{ translate("Mark read") }}</button></form></div></div>@empty<p class="text-center text-muted">{{ translate("No notifications yet.") }}</p>@endforelse
            <div class="mt-3">{{ $notifications->links() }}</div>
        </div>
    </div>
@endsection
