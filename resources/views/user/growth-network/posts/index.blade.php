@extends('layouts.master')
@section('content')

<div class="gb-main-content">
    <div class="gb-section-title">
        <h3>{{translate('Growth Feed') ?? 'Growth Feed'}}</h3>
    </div>

    <div class="row">
        @foreach($posts as $post)
        <div class="col-lg-6 col-md-6 mb-4">
            <div class="card gb-post-card">
                <div class="card-body">
                    <div class="gb-post-header d-flex">
                        <img src="{{ $post->tenant->logo_path ?? asset('assets/images/default/default.jpg') }}" alt="Avatar" class="gb-post-avatar">
                        <div class="gb-post-author">
                            <strong>{{$post->tenant->company_name}}</strong>
                            <span class="gb-post-date">{{ $post->created_at->diffForHumans() }}</span>
                        </div>
                    </div>
                    <h5 class="gb-post-title mt-2">{{$post->title}}</h5>
                    @if($post->hashtags)
                    <div class="gb-post-hashtags mb-2">
                        @foreach($post->hashtags as $hashtag)
                            <span class="badge bg-light text-dark">{{ $hashtag }}</span>
                        @endforeach
                    </div>
                    @endif
                    <p class="gb-post-caption">{{ Str::limit($post->caption, 150) }}</p>
                    <div class="gb-post-actions d-flex justify-content-between align-items-center">
                        <div class="gb-post-stats">
                            <span class="gb-like-count">❤️ {{$post->likes}}</span>
                            <span class="gb-comment-count ms-3">💬 {{$post->comments}}</span>
                            <span class="gb-share-count ms-3">🔄 {{$post->shares}}</span>
                        </div>
                        <button class="btn btn-sm btn-outline-light">
                            <i class="bi bi-share"></i> {{translate('Share') ?? 'Share'}}
                        </button>
                    </div>
                </div>
            </div>
        </div>
        @endforeach
    </div>

    {{$posts->links()}}
</div>

@endsection