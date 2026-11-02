@extends('layouts.master')
@section('content')
    <div class="i-card-md">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h4 class="card-title">{{ $community->name }}</h4>
            <div class="d-flex gap-2"><a href="{{ route("user.communities.index") }}" class="i-btn btn--sm">{{ translate("All PODs") }}</a><a href="{{ route("user.pods.notifications") }}" class="i-btn btn--sm info">{{ translate("Notifications") }}</a></div>
        </div>
        <div class="card-body">
            @if(session("success"))<div class="alert alert-success">{{ session("success") }}</div>@endif
            @if(session("error"))<div class="alert alert-danger">{{ session("error") }}</div>@endif
            <p class="text-muted">{{ $community->description }}</p>
            <div class="d-flex gap-2 flex-wrap mb-3"><span class="badge bg-light text-dark">{{ $community->members()->count() }} {{ translate("Members") }}</span><span class="badge bg-info">{{ $community->visibility ?? "public" }}</span><span class="badge bg-secondary">{{ $community->join_policy ?? "open" }}</span></div>
            @if(!$isMember && !$hasRequested)<form method="post" action="{{ route("user.communities.join", $community->id) }}">@csrf<button class="i-btn btn--md btn--primary w-100">{{ translate("Join POD") }}</button></form>@elseif($hasRequested)<button class="i-btn btn--md secondary w-100" disabled>{{ translate("Request pending approval") }}</button>@endif
            <form method="get" class="row g-2 my-3"><div class="col-8"><select name="platform" class="form-control"><option value="">{{ translate("All platforms") }}</option>@foreach(["instagram","facebook","tiktok"] as $pl)<option value="{{ $pl }}" {{ request()->platform==$pl?"selected":"" }}>{{ ucfirst($pl) }}</option>@endforeach</select></div><div class="col-4"><button class="i-btn btn--sm info w-100">{{ translate("Filter") }}</button></div></form>
            <h5 class="mb-3">{{ translate("POD Feed") }}</h5>
            @forelse($posts as $item)
                @php $sp = $item->socialPost; $author = $item->user; $url = $item->permalink ?: ($sp->link ?? null); @endphp
                <article class="border rounded p-3 mb-3" aria-label="POD post">
                    <div class="d-flex align-items-center gap-2 mb-2"><div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center" style="width:36px;height:36px">{{ mb_substr($author->name ?? "?", 0, 1) }}</div><div><strong>{{ $author->name ?? translate("Member") }}</strong><br><small class="text-muted">{{ $community->name }} &middot; {{ ucfirst($item->platform ?? "post") }} &middot; {{ $item->published_at?->diffForHumans() ?? $item->created_at->diffForHumans() }}</small></div></div>
                    @if($item->feed_status !== "visible")<div class="alert alert-warning mb-2">{{ translate("This post is no longer available on the original platform.") }}</div>@endif
                    <p class="mb-2">{{ \Illuminate\Support\Str::limit($item->preview_text ?? $item->content ?? $sp->content ?? "", 280) }}</p>
                    @if($url)<a href="{{ $url }}" target="_blank" rel="noopener" class="i-btn btn--sm btn--primary" aria-label="View original {{ $item->platform }} post">View original {{ ucfirst($item->platform ?? "post") }} post &rarr;</a>@else<span class="badge bg-warning">{{ translate("Original link unavailable") }}</span>@endif
                </article>
            @empty
                <div class="text-center py-4"><p class="text-muted">{{ translate("No posts yet. When a member publishes to Instagram, Facebook or TikTok, it will appear here.") }}</p></div>
            @endforelse
            <div class="mt-3">{{ $posts->links() }}</div>
            @if($isMember)<form method="post" action="{{ route("user.communities.leave", $community->id) }}" onsubmit="return confirm("Leave this POD? You will stop receiving new notifications.")">@csrf<button class="i-btn btn--md danger w-100 mt-3">{{ translate("Leave POD") }}</button></form>@endif
        </div>
    </div>
@endsection
