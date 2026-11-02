@extends('layouts.gbapp')

@section('content')
<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('Groups') }}</h1>
        <p class="gb-page-sub">{{ translate('Communities of POD sellers') }}</p>
    </div>
    <a class="gb-btn gb-btn-sm" href="{{ route('user.communities.create') }}"><i class="bi bi-plus-lg"></i> {{ translate('New') }}</a>
</div>

<form class="gb-search-wrap" method="get" action="{{ route('user.pod.groups') }}">
    <i class="bi bi-search"></i>
    <input class="gb-input" type="search" name="q" value="{{ $search }}" placeholder="{{ translate('Search groups…') }}" />
</form>

{{-- My groups --}}
<div class="gb-section-head" style="margin-top:2px">
    <div class="gb-section-title">{{ translate('My groups') }}</div>
    <span class="gb-hint-text">{{ $mine->count() }}</span>
</div>

@if ($mine->isEmpty())
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-people"></i></span>
            <h5>{{ translate('You have not joined any groups yet') }}</h5>
            <p>{{ translate('Join a group below to post and collaborate.') }}</p>
        </div>
    </div>
@else
    <div class="gb-grid-2">
        @foreach ($mine as $group)
            <a class="gb-card gb-group-card" href="{{ route('user.pod.group', $group->slug) }}" style="display:block">
                @if ($group->image || $group->logo)
                    <img class="gb-group-cover" src="{{ $group->image ?: $group->logo }}" alt=""
                         data-fallback="{{ get_default_img() }}" style="width:100%;height:86px;object-fit:cover;border-radius:11px;margin-bottom:9px" />
                @else
                    <div class="gb-group-cover" style="width:100%;height:86px;border-radius:11px;margin-bottom:9px;background:var(--gb-tint-purple);display:flex;align-items:center;justify-content:center;color:var(--gb-purple);font-size:27px">
                        <i class="bi bi-people-fill"></i>
                    </div>
                @endif
                <div class="gb-row-title">{{ $group->name }}</div>
                <div class="gb-row-sub">{{ $group->members_count }} {{ translate('members') }} · {{ $group->posts_count }} {{ translate('posts') }}</div>
            </a>
        @endforeach
    </div>
@endif

{{-- Recommended --}}
<div class="gb-section-head" style="margin-top:8px">
    <div class="gb-section-title">{{ translate('Recommended groups') }}</div>
</div>

@if ($recommended->isEmpty())
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-search-heart"></i></span>
            <h5>{{ $search ? translate('No groups match your search') : translate('No more groups to discover') }}</h5>
            <p>{{ $search ? translate('Try different keywords.') : translate('Create a group and invite other sellers.') }}</p>
            @if ($search)
                <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.pod.groups') }}">{{ translate('Clear search') }}</a>
            @else
                <a class="gb-btn gb-btn-sm" href="{{ route('user.communities.create') }}">{{ translate('Create group') }}</a>
            @endif
        </div>
    </div>
@else
    @foreach ($recommended as $group)
        <div class="gb-card gb-group-card">
            <div style="display:flex;gap:11px;align-items:flex-start">
                @if ($group->image || $group->logo)
                    <img src="{{ $group->image ?: $group->logo }}" alt="" data-fallback="{{ get_default_img() }}"
                         style="width:58px;height:58px;border-radius:12px;object-fit:cover" />
                @else
                    <span class="gb-row-icon gb-kpi-purple" style="width:58px;height:58px;border-radius:12px;font-size:22px"><i class="bi bi-people"></i></span>
                @endif
                <div style="flex:1;min-width:0">
                    <a class="gb-row-title" href="{{ route('user.pod.group', $group->slug) }}" style="text-decoration:none;display:block">{{ $group->name }}</a>
                    <div class="gb-row-sub">{{ $group->members_count }} {{ translate('members') }} · {{ $group->posts_count }} {{ translate('posts') }}</div>
                    @if ($group->description)
                        <p class="gb-text-sm gb-text-muted" style="margin:5px 0 0">{{ \Illuminate\Support\Str::limit($group->description, 110) }}</p>
                    @endif
                </div>
            </div>
            <div class="gb-rec-actions" style="margin-top:10px">
                <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.pod.group', $group->slug) }}">{{ translate('View') }}</a>
                <form method="post" action="{{ route('user.communities.join', $group->id) }}" data-gb-loading>
                    @csrf
                    <button class="gb-btn gb-btn-sm" type="submit"><i class="bi bi-person-plus"></i> {{ translate('Join') }}</button>
                </form>
            </div>
        </div>
    @endforeach
@endif

@endsection
