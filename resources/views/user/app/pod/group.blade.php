@extends('layouts.gbapp')

@section('content')
@php
    $catLabels = ['question' => translate('Question'), 'tip' => translate('Tip'), 'showcase' => translate('Showcase'),
                  'success_story' => translate('Success story'), 'challenge' => translate('Challenge')];
    $isPublic = ($community->visibility ?? 'public') === 'public';
    $pending  = $membership && $membership->status === \App\Models\CommunityMember::STATUS_PENDING;
    $rules    = $community->rules()->get();
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ $community->name }}</h1>
        <p class="gb-page-sub">
            <i class="bi bi-{{ $isPublic ? 'globe' : 'lock' }}"></i>
            {{ $isPublic ? translate('Public group') : translate('Private group') }}
            · {{ $community->members()->where('status', 'approved')->count() }} {{ translate('members') }}
        </p>
    </div>
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.pod.groups') }}"><i class="bi bi-arrow-left"></i> {{ translate('Back') }}</a>
</div>

<div class="gb-card">
    @if ($community->image || $community->logo)
        <img src="{{ $community->image ?: $community->logo }}" alt="" data-fallback="{{ get_default_img() }}"
             style="width:100%;height:130px;object-fit:cover;border-radius:12px;margin-bottom:11px" />
    @endif

    @if ($community->description)
        <p class="gb-rec-text">{{ $community->description }}</p>
    @endif

    <div class="gb-rec-actions">
        @if ($isMember)
            <span class="gb-badge gb-badge-green"><i class="bi bi-check-circle"></i> {{ translate('Member') }}</span>
            <form method="post" action="{{ route('user.communities.leave', $community->id) }}" data-gb-loading
                  data-confirm="{{ translate('Leave this group? You will lose access to its private content.') }}">
                @csrf
                <button class="gb-btn gb-btn-sm gb-btn-outline" type="submit"><i class="bi bi-box-arrow-right"></i> {{ translate('Leave') }}</button>
            </form>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.pod.compose') }}"><i class="bi bi-pencil"></i> {{ translate('New post') }}</a>
        @elseif ($pending)
            <span class="gb-badge gb-badge-amber"><i class="bi bi-hourglass-split"></i> {{ translate('Awaiting approval') }}</span>
        @else
            <form method="post" action="{{ route('user.communities.join', $community->id) }}" data-gb-loading>
                @csrf
                <button class="gb-btn gb-btn-sm" type="submit"><i class="bi bi-person-plus"></i> {{ translate('Join group') }}</button>
            </form>
        @endif

        @if ($canModerate)
            <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.communities.create') }}"><i class="bi bi-gear"></i> {{ translate('Moderation') }}</a>
            <form method="post" action="{{ route('user.communities.destroy', $community->id) }}"
                  data-confirm="{{ translate('Delete this group permanently? All posts and memberships are removed.') }}">
                @csrf
                @method('DELETE')
                <button class="gb-btn gb-btn-sm gb-btn-danger" type="submit"><i class="bi bi-trash"></i> {{ translate('Delete') }}</button>
            </form>
        @endif
    </div>

    @if ($rules->isNotEmpty())
        <div style="margin-top:12px;border-top:1px solid var(--gb-border);padding-top:11px">
            <div class="gb-label">{{ translate('Group rules') }}</div>
            <ol class="gb-text-sm" style="margin:6px 0 0;padding-left:19px;color:var(--text-secondary)">
                @foreach ($rules as $rule)
                    <li style="margin-bottom:4px">{{ $rule->content }}</li>
                @endforeach
            </ol>
        </div>
    @endif
</div>

{{-- Members --}}
@if ($showMembers && $members->isNotEmpty())
    <div class="gb-card">
        <div class="gb-section-head">
            <div class="gb-section-title">{{ translate('Members') }}</div>
            <span class="gb-hint-text">{{ $members->count() }}</span>
        </div>
        <div style="display:flex;gap:9px;overflow-x:auto;padding-bottom:4px">
            @foreach ($members as $member)
                <a href="{{ route('user.pod.member', $member->user_id) }}" style="text-align:center;min-width:64px;text-decoration:none">
                    <img src="{{ imageURL(@$member->user->file, 'profile,user', true) }}" alt=""
                         data-fallback="{{ get_default_img() }}"
                         style="width:52px;height:52px;border-radius:50%;object-fit:cover" />
                    <span class="gb-text-sm gb-fw-600" style="display:block;color:var(--gb-navy);font-size:12px">
                        {{ \Illuminate\Support\Str::limit($member->user?->name ?? translate('Member'), 10) }}
                    </span>
                    @if (in_array($member->role, ['moderator', 'admin'], true))
                        <span class="gb-badge gb-badge-purple" style="font-size:10px">{{ ucfirst($member->role) }}</span>
                    @endif
                </a>
            @endforeach
        </div>
    </div>
@endif

{{-- Group feed --}}
<div class="gb-section-head" style="margin-top:6px">
    <div class="gb-section-title">{{ translate('Group feed') }}</div>
</div>

@if ($posts->isEmpty())
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-chat-square-text"></i></span>
            <h5>{{ translate('No posts in this group yet') }}</h5>
            <p>{{ $isMember ? translate('Start the conversation with your first post.') : translate('Join the group to see and create posts.') }}</p>
            @if ($isMember)
                <a class="gb-btn gb-btn-sm" href="{{ route('user.pod.compose') }}">{{ translate('Create Post') }}</a>
            @endif
        </div>
    </div>
@else
    @foreach ($posts as $post)
        @php $media = is_array($post->media) ? array_values(array_filter($post->media)) : []; @endphp
        <article class="gb-card gb-post">
            <div class="gb-post-head">
                <a href="{{ route('user.pod.member', $post->user_id) }}">
                    <img class="gb-avatar" src="{{ imageURL(@$post->user->file, 'profile,user', true) }}"
                         alt="" data-fallback="{{ get_default_img() }}" />
                </a>
                <div style="min-width:0">
                    <a href="{{ route('user.pod.member', $post->user_id) }}" class="gb-post-author" style="text-decoration:none">
                        {{ $post->user?->name ?? translate('Member') }}
                    </a>
                    <div class="gb-post-meta">
                        <span>{{ $post->created_at->diffForHumans() }}</span>
                        @if ($post->category && $post->category !== 'general')
                            <span class="gb-badge gb-badge-purple">{{ $catLabels[$post->category] ?? ucfirst($post->category) }}</span>
                        @endif
                    </div>
                </div>
            </div>
            <div class="gb-post-body">
                @if ($post->title)<h4 class="gb-post-title">{{ $post->title }}</h4>@endif
                @if ($post->content)
                    <div class="gb-post-text is-clamped">{{ $post->content }}</div>
                @endif
                @if ($media)
                    <div class="gb-post-media {{ count($media) > 1 ? 'is-multi' : 'is-single' }}" style="margin-top:10px">
                        <img src="{{ $media[0] }}" alt="" data-fallback="{{ get_default_img() }}" data-gb-lightbox="{{ $media[0] }}" />
                        @if (count($media) > 1)
                            <img src="{{ $media[1] }}" alt="" data-fallback="{{ get_default_img() }}" data-gb-lightbox="{{ $media[1] }}" />
                        @endif
                    </div>
                @endif
            </div>
            <div class="gb-post-stats">
                <span><i class="bi bi-heart-fill" style="color:var(--color-danger)"></i> {{ $post->likes_count }}</span>
                <span><i class="bi bi-chat-dots"></i> {{ $post->comments_count }}</span>
            </div>
            <div class="gb-post-actions">
                <a class="gb-post-action" href="{{ route('user.pod.post', $post->id) }}">
                    <i class="bi bi-box-arrow-in-right"></i> <span>{{ translate('Open & comment') }}</span>
                </a>
                <button class="gb-post-action" type="button"
                        data-share-url="{{ route('user.pod.post', $post->id) }}"
                        data-share-title="{{ \Illuminate\Support\Str::limit($post->content ?? translate('Community post'), 60) }}">
                    <i class="bi bi-share"></i> <span>{{ translate('Share') }}</span>
                </button>
            </div>
        </article>
    @endforeach

    @if ($posts->hasPages())
        <div class="gb-pagination">
            @if ($posts->hasPrevPage())
                <a class="gb-page-link" href="{{ $posts->previousPageUrl() }}"><i class="bi bi-chevron-left"></i></a>
            @endif
            @for ($i = 1; $i <= $posts->lastPage(); $i++)
                @if ($i === $posts->currentPage())
                    <span class="gb-page-link is-active">{{ $i }}</span>
                @elseif (abs($i - $posts->currentPage()) <= 3 || $i === 1 || $i === $posts->lastPage())
                    <a class="gb-page-link" href="{{ $posts->url($i) }}">{{ $i }}</a>
                @endif
            @endfor
            @if ($posts->hasNextPage())
                <a class="gb-page-link" href="{{ $posts->nextPageUrl() }}"><i class="bi bi-chevron-right"></i></a>
            @endif
        </div>
    @endif
@endif

@endsection

