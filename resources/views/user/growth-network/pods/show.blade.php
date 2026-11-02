@extends('layouts.master')
@section('content')

<div class="gb-main-content">
    <div class="gb-pod-detail">
        <div class="gb-pod-header">
            <h2 class="gb-pod-name">{{$pod->name}}</h2>
            <div class="gb-pod-actions">
                <span class="badge bg-info">{{$pod->industry}}</span>
                <span class="badge bg-secondary">{{$pod->visibility}}</span>
                @if($pod->isMemberOf(auth()->id()))
                <a href="{{route('user.growth-network.pods.leave', $pod->id)}}" class="btn btn-sm btn-outline-danger" 
                   onclick="event.preventDefault(); document.getElementById('leave-form').submit()">
                    {{translate('Leave Pod') ?? 'Leave'}}
                </a>
                <form id="leave-form" action="{{route('user.growth-network.pods.leave', $pod->id)}}" method="POST" class="d-none">
                    @csrf
                </form>
                @endif
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-body">
                <p class="gb-pod-description">{{$pod->description}}</p>
                <div class="gb-pod-meta">
                    <span><i class="bi bi-geo-alt"></i> {{$pod->city ?? $pod->country}}</span>
                    <span class="ms-3"><i class="bi bi-people"></i> {{$pod->member_count}} {{translate('Members') ?? 'Members'}}</span>
                </div>
            </div>
        </div>

        <ul class="nav nav-tabs" id="podTab" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="posts-tab" data-bs-toggle="tab" data-bs-target="#posts" type="button" role="tab">
                    {{translate('Posts') ?? 'Posts'}}
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="members-tab" data-bs-toggle="tab" data-bs-target="#members" type="button" role="tab">
                    {{translate('Members') ?? 'Members'}}
                </button>
            </li>
        </ul>

        <div class="tab-content" id="podTabContent">
            <div class="tab-pane fade show active" id="posts" role="tabpanel">
                <div class="card mt-4">
                    <div class="card-header">
                        <h4 class="card-title">{{translate('Pod Posts') ?? 'Pod Posts'}}</h4>
                        <a href="{{route('user.growth-network.posts.create')}}" class="btn btn-sm btn-primary">
                            <i class="bi bi-plus"></i> {{translate('New Post') ?? 'New Post'}}
                        </a>
                    </div>
                    <div class="card-body">
                        @foreach($posts as $post)
                        <div class="gb-post-card mb-3">
                            <h5 class="gb-post-title">{{$post->title}}</h5>
                            <p class="gb-post-caption">{{Str::limit($post->caption, 100)}}</p>
                            <div class="gb-post-meta">
                                <span class="gb-likes"><i class="bi bi-hand-thumbs-up"></i> {{$post->likes}}</span>
                                <span class="gb-comments ms-2"><i class="bi bi-chat"></i> {{$post->comments}}</span>
                                <span class="gb-shares ms-2"><i class="bi bi-share"></i> {{$post->shares}}</span>
                            </div>
                        </div>
                        @endforeach
                        {{$posts->links()}}
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="members" role="tabpanel">
                <div class="card mt-4">
                    <div class="card-header">
                        <h4 class="card-title">{{translate('Pod Members') ?? 'Pod Members'}}</h4>
                    </div>
                    <div class="card-body">
                        @foreach($members as $member)
                        <div class="gb-member-card d-flex align-items-center mb-2">
                            <div class="gb-member-avatar">
                                <img src="{{ $member->user->avatar ?? asset('assets/images/default/user.jpg') }}" alt="Avatar" class="rounded-circle">
                            </div>
                            <div class="gb-member-info">
                                <strong>{{$member->user->name}}</strong>
                                <span class="gb-member-role text-muted">{{$member->role}}</span>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@endsection