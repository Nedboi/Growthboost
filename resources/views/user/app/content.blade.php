@extends('layouts.gbapp')

@section('content')
@php
    $tabs = [
        'all'       => ['label' => translate('All'), 'count' => $counts['all'] ?? 0],
        'scheduled' => ['label' => translate('Scheduled'), 'count' => $counts['scheduled'] ?? 0],
        'published' => ['label' => translate('Published'), 'count' => $counts['published'] ?? 0],
        'drafts'    => ['label' => translate('Drafts'), 'count' => $counts['drafts'] ?? 0],
        'failed'    => ['label' => translate('Failed'), 'count' => $counts['failed'] ?? 0],
    ];
    $statusBadge = [
        '0' => ['gb-badge-gray', translate('Queued')],
        '1' => ['gb-badge-green', translate('Published')],
        '2' => ['gb-badge-red', translate('Failed')],
        '3' => ['gb-badge-blue', translate('Scheduled')],
    ];
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('Content') }}</h1>
        <p class="gb-page-sub">{{ translate('Manage everything you publish across your channels') }}</p>
    </div>
    <a class="gb-btn gb-btn-sm" href="{{ route('user.create.post') }}"><i class="bi bi-plus-lg"></i> {{ translate('New') }}</a>
</div>

{{-- Filters --}}
<div class="gb-tabs">
    @foreach ($tabs as $key => $tab)
        <a class="gb-tab {{ $status === $key ? 'is-active' : '' }}"
           href="{{ route('user.content.index', array_filter(['status' => $key === 'all' ? null : $key, 'account' => $account, 'q' => $search ?: null])) }}">
            {{ $tab['label'] }} <span class="gb-tab-count">{{ $tab['count'] }}</span>
        </a>
    @endforeach
</div>

<form class="gb-search-wrap" method="get" action="{{ route('user.content.index') }}">
    @if ($status !== 'all')<input type="hidden" name="status" value="{{ $status }}">@endif
    <i class="bi bi-search"></i>
    <input class="gb-input" type="search" name="q" value="{{ $search }}" placeholder="{{ translate('Search captions or links…') }}">
</form>

@if ($accounts->isNotEmpty())
    <form method="get" action="{{ route('user.content.index') }}">
        @if ($status !== 'all')<input type="hidden" name="status" value="{{ $status }}">@endif
        @if ($search)<input type="hidden" name="q" value="{{ $search }}">@endif
        <select class="gb-select" name="account" onchange="this.form.submit()">
            <option value="">{{ translate('All accounts') }}</option>
            @foreach ($accounts as $acct)
                <option value="{{ $acct->id }}" {{ $account === (int) $acct->id ? 'selected' : '' }}>
                    {{ $acct->name }} ({{ $acct->platform?->name }})
                </option>
            @endforeach
        </select>
    </form>
@endif


{{-- Content list --}}
@if ($posts->isEmpty())
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-file-earmark-x"></i></span>
            <h5>{{ translate('No content here yet') }}</h5>
            <p>{{ ($search || $account || $status !== 'all')
                ? translate('Nothing matches these filters. Try clearing them.')
                : translate('Create your first post and it will show up here.') }}</p>
            @if ($search || $account || $status !== 'all')
                <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.content.index') }}">{{ translate('Clear filters') }}</a>
            @else
                <a class="gb-btn gb-btn-sm" href="{{ route('user.create.post') }}">{{ translate('Create Post') }}</a>
            @endif
        </div>
    </div>
@else
    @foreach ($posts as $post)
        @php
            $badge = $statusBadge[$post->status] ?? ['gb-badge-gray', translate('Queued')];
            $thumb = $post->file->first();
            $thumbUrl = $thumb ? imageURL($thumb, 'post', true) : null;
            $analytic = $post->postAnalytic;
        @endphp
        <div class="gb-card gb-media-card">
            <div style="display:flex;gap:11px;align-items:flex-start">
                @if ($thumbUrl && !isValidVideoUrl($thumbUrl))
                    <img class="gb-media-thumb" src="{{ $thumbUrl }}" alt=""
                         data-fallback="{{ get_default_img() }}"
                         data-gb-lightbox="{{ $thumbUrl }}" />
                @else
                    <span class="gb-media-thumb gb-avatar-placeholder" style="border-radius:11px;display:flex;align-items:center;justify-content:center">
                        <i class="bi bi-collection-play"></i>
                    </span>
                @endif
                <div class="gb-media-body">
                    <div class="gb-media-caption">{{ \Illuminate\Support\Str::limit($post->content ?: $post->link ?: translate('Media post'), 130) }}</div>
                    <div class="gb-media-meta">
                        <span class="gb-badge gb-badge-gray">{{ ucfirst($post->account?->platform?->name ?? translate('Social')) }}</span>
                        <span class="gb-badge {{ $badge[0] }}">{{ $badge[1] }}</span>
                        @if ($post->status === '3' && $post->schedule_time)
                            <span><i class="bi bi-clock"></i> {{ \Illuminate\Support\Carbon::parse($post->schedule_time)->format('d M, H:i') }}</span>
                        @else
                            <span><i class="bi bi-calendar3"></i> {{ $post->created_at->diffForHumans() }}</span>
                        @endif
                    </div>
                    @if ($post->status === '2' && !empty($post->platform_response?->message))
                        <span class="gb-hint-text" style="color:var(--color-danger)">
                            {{ \Illuminate\Support\Str::limit($post->platform_response->message, 110) }}
                        </span>
                    @endif
                    @if ($analytic)
                        <div class="gb-media-meta">
                            <span><i class="bi bi-heart"></i> {{ (int) $analytic->likes }}</span>
                            <span><i class="bi bi-share"></i> {{ (int) $analytic->shares }}</span>
                            <span><i class="bi bi-chat"></i> {{ (int) $analytic->comments }}</span>
                            @if ((int) $analytic->clicks > 0)<span><i class="bi bi-cursor"></i> {{ (int) $analytic->clicks }}</span>@endif
                        </div>
                    @endif

                    <div class="gb-media-actions">
                        <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.social.post.show', $post->uid) }}">
                            <i class="bi bi-eye"></i> {{ translate('View') }}
                        </a>
                        <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.content.edit', $post->id) }}">
                            <i class="bi bi-pencil"></i> {{ translate('Edit') }}
                        </a>
                        <form method="post" action="{{ route('user.content.duplicate', $post->id) }}" data-gb-loading>
                            @csrf
                            <button class="gb-btn gb-btn-sm gb-btn-outline" type="submit">
                                <i class="bi bi-files"></i> {{ translate('Duplicate') }}
                            </button>
                        </form>
                        @if ($post->status === '0')
                            <form method="post" action="{{ route('user.content.publish', $post->id) }}" data-gb-loading
                                  data-confirm="{{ translate('Publish this post now?') }}">
                                @csrf
                                <button class="gb-btn gb-btn-sm" type="submit">
                                    <i class="bi bi-send"></i> {{ translate('Publish') }}
                                </button>
                            </form>
                        @elseif ($post->status === '2')
                            <form method="post" action="{{ route('user.content.retry', $post->id) }}" data-gb-loading
                                  data-confirm="{{ translate('Retry publishing this post now?') }}">
                                @csrf
                                <button class="gb-btn gb-btn-sm gb-btn-danger" type="submit">
                                    <i class="bi bi-arrow-repeat"></i> {{ translate('Retry') }}
                                </button>
                            </form>
                        @elseif ($post->status === '3')
                            <form method="post" action="{{ route('user.content.publish', $post->id) }}" data-gb-loading
                                  data-confirm="{{ translate('Publish this scheduled post right now instead?') }}">
                                @csrf
                                <button class="gb-btn gb-btn-sm gb-btn-ghost" type="submit">
                                    <i class="bi bi-lightning"></i> {{ translate('Publish now') }}
                                </button>
                            </form>
                        @elseif ($post->status === '1' && !empty($post->platform_response?->url))
                            <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ $post->platform_response->url }}" target="_blank" rel="noopener">
                                <i class="bi bi-box-arrow-up-right"></i> {{ translate('Open') }}
                            </a>
                        @endif
                        <form method="post" action="{{ route('user.social.post.destroy', $post->id) }}"
                              data-confirm="{{ translate('Delete this content permanently? This cannot be undone.') }}">
                            @csrf
                            @method('DELETE')
                            <button class="gb-icon-btn" type="submit" aria-label="{{ translate('Delete') }}">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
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

<div class="gb-card" style="margin-top:14px">
    <div class="gb-section-head">
        <div class="gb-section-title">{{ translate('More tools') }}</div>
    </div>
    <div class="gb-list">
        <a class="gb-row" href="{{ route('user.ai.content.list') }}">
            <span class="gb-row-icon gb-kpi-purple"><i class="bi bi-stars"></i></span>
            <span class="gb-row-body">
                <span class="gb-row-title">{{ translate('AI text drafts') }}</span>
                <span class="gb-row-sub">{{ translate('Manage generated captions and copies') }}</span>
            </span>
            <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
        </a>
        <a class="gb-row" href="{{ route('user.create.plan') }}">
            <span class="gb-row-icon gb-kpi-blue"><i class="bi bi-calendar2-week"></i></span>
            <span class="gb-row-body">
                <span class="gb-row-title">{{ translate('Content plans') }}</span>
                <span class="gb-row-sub">{{ translate('Plan and schedule your week') }}</span>
            </span>
            <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
        </a>
    </div>
</div>

@endsection

