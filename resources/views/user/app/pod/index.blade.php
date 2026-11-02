@extends('layouts.gbapp')

@section('content')
@php
    $tabLabels = [
        'for_you'  => translate('For You'),
        'following'=> translate('Following'),
        'trending' => translate('Trending'),
        'groups'   => translate('My Groups'),
    ];
    $meId = (int) auth_user('web')->id;
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('POD Community') }}</h1>
        <p class="gb-page-sub">{{ translate('Connect, learn and grow with other sellers') }}</p>
    </div>
    <div class="gb-rec-actions">
        <a class="gb-icon-btn {{ $unreadCount > 0 ? 'is-on' : '' }}" href="{{ route('user.pod.notifications') }}"
           aria-label="{{ translate('Notifications') }}" style="position:relative">
            <i class="bi bi-bell"></i>
            @if ($unreadCount > 0)
                <span class="gb-dot-badge" style="position:absolute;top:-4px;right:-4px">{{ $unreadCount > 99 ? '99+' : $unreadCount }}</span>
            @endif
        </a>
        <a class="gb-icon-btn" href="{{ route('user.pod.groups') }}" aria-label="{{ translate('Groups') }}">
            <i class="bi bi-people"></i>
        </a>
    </div>
</div>

{{-- Search --}}
<form class="gb-search-wrap" method="get" action="{{ route('user.pod.index') }}">
    <input type="hidden" name="tab" value="{{ $tab }}" />
    <i class="bi bi-search"></i>
    <input class="gb-input" type="search" name="q" value="{{ $search }}" placeholder="{{ translate('Search the community…') }}" />
</form>

{{-- Tabs --}}
<div class="gb-tabs">
    @foreach ($tabs as $key)
        <a class="gb-tab {{ $tab === $key ? 'is-active' : '' }}"
           href="{{ route('user.pod.index', array_filter(['tab' => $key, 'q' => $search ?: null])) }}">
            {{ $tabLabels[$key] ?? ucfirst($key) }}
        </a>
    @endforeach
</div>

{{-- Composer CTA --}}
<a class="gb-card" href="{{ route('user.pod.compose') }}" style="display:flex;gap:11px;align-items:center">
    <img class="gb-avatar" style="width:42px;height:42px" src="{{ imageURL(@auth_user('web')->file, 'profile,user', true) }}"
         alt="" data-fallback="{{ get_default_img() }}" />
    <span class="gb-input" style="flex:1;background:var(--gb-bg);border:none;color:var(--text-light);display:flex;align-items:center;min-height:42px">
        {{ translate('Share a tip, design or question…') }}
    </span>
    <span class="gb-btn gb-btn-sm"><i class="bi bi-plus-lg"></i></span>
</a>

{{-- Feed --}}
@if ($posts->isEmpty())
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-people"></i></span>
            <h5>{{ match ($tab) {
                'following' => translate('Not following anyone yet'),
                'trending'  => translate('Nothing trending yet'),
                'groups'    => translate('No posts from your groups yet'),
                default     => translate('The community feed is empty'),
            } }}</h5>
            <p>{{ match ($tab) {
                'following' => translate('Follow other sellers from the For You feed and their posts land here.'),
                'groups'    => translate('Join groups and post inside them to see content here.'),
                default     => translate('Be the first — share something with other POD sellers.'),
            } }}</p>
            <div class="gb-rec-actions" style="justify-content:center">
                <a class="gb-btn gb-btn-sm" href="{{ route('user.pod.compose') }}">{{ translate('Create Post') }}</a>
                <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.pod.groups') }}">{{ translate('Discover Groups') }}</a>
            </div>
        </div>
    </div>
@else
    @foreach ($posts as $post)
        @php
            $isLiked    = $likedIds->contains($post->id);
            $isSaved    = $savedIds->contains($post->id);
            $isFollowed = $followedIds->contains($post->user_id);
            $media      = is_array($post->media) ? array_values(array_filter($post->media)) : [];
            $catLabels  = ['question' => translate('Question'), 'tip' => translate('Tip'), 'showcase' => translate('Showcase'),
                           'success_story' => translate('Success story'), 'challenge' => translate('Challenge')];
        @endphp
        <article class="gb-card gb-post">
            <div class="gb-post-head">
                <a href="{{ route('user.pod.member', $post->user_id) }}">
                    <img class="gb-avatar" src="{{ imageURL(@$post->user->file, 'profile,user', true) }}"
                         alt="{{ $post->user?->name ?? '' }}" data-fallback="{{ get_default_img() }}" />
                </a>
                <div style="min-width:0">
                    <a href="{{ route('user.pod.member', $post->user_id) }}" class="gb-post-author" style="text-decoration:none">
                        {{ $post->user?->name ?? translate('Member') }}
                    </a>
                    <div class="gb-post-meta">
                        <a href="{{ route('user.pod.group', $post->community->slug) }}" style="text-decoration:none">
                            <i class="bi bi-people"></i> {{ $post->community?->name ?? '' }}
                        </a>
                        <span>· {{ $post->created_at->diffForHumans() }}</span>
                        @if ($post->category && $post->category !== 'general')
                            <span class="gb-badge gb-badge-purple">{{ $catLabels[$post->category] ?? ucfirst($post->category) }}</span>
                        @endif
                    </div>
                </div>
                <div class="gb-post-menu">
                    <button class="gb-icon-btn" type="button" data-report-post="{{ $post->id }}" aria-label="{{ translate('Report') }}">
                        <i class="bi bi-three-dots"></i>
                    </button>
                </div>
            </div>

            <div class="gb-post-body">
                @if ($post->title)<h4 class="gb-post-title">{{ $post->title }}</h4>@endif
                @if ($post->content)
                    <div class="gb-post-text is-clamped">{{ $post->content }}</div>
                @endif

                @if ($media)
                    <div class="gb-post-media {{ count($media) > 1 ? 'is-multi' : 'is-single' }}" style="margin-top:10px">
                        @foreach (array_slice($media, 0, 4) as $src)
                            <img src="{{ $src }}" alt="" data-fallback="{{ get_default_img() }}" data-gb-lightbox="{{ $src }}" />
                        @endforeach
                    </div>
                @endif

                @if ($post->product)
                    <a class="gb-post-product-chip" href="{{ route('user.store.product.show', $post->product->id) }}" style="margin-top:10px">
                        <img src="{{ $post->product->image_url ?? get_default_img() }}" alt="" data-fallback="{{ get_default_img() }}" />
                        <span>
                            <span class="gb-ppc-name">{{ $post->product->name }}</span>
                            <span class="gb-ppc-sub">{{ \App\Services\Mobile\MobileDashboardService::formatMoney((float) $post->product->price) }}</span>
                        </span>
                        <i class="bi bi-chevron-right" style="margin-left:auto"></i>
                    </a>
                @endif
            </div>

            <div class="gb-post-stats">
                <span><i class="bi bi-heart-fill" style="color:var(--color-danger)"></i> <span data-count-for="likes-{{ $post->id }}">{{ $post->likes_count }}</span></span>
                <span><i class="bi bi-chat-dots"></i> <span data-count-for="comments-{{ $post->id }}">{{ $post->comments_count }}</span></span>
                <span><i class="bi bi-bookmark"></i> {{ $post->saves_count }}</span>
            </div>

            <div class="gb-post-actions">
                <button class="gb-post-action {{ $isLiked ? 'is-liked is-on' : '' }}" type="button"
                        data-gb-ajax="{{ route('user.pod.like', $post->id) }}"
                        data-count-key="likes-{{ $post->id }}" data-toggle-like>
                    <i class="bi bi-heart{{ $isLiked ? '-fill' : '' }}"></i> <span>{{ translate('Like') }}</span>
                </button>
                <a class="gb-post-action" href="{{ route('user.pod.post', $post->id) }}">
                    <i class="bi bi-chat"></i> <span>{{ translate('Comment') }}</span>
                </a>
                <button class="gb-post-action {{ $isSaved ? 'is-on' : '' }}" type="button"
                        data-gb-ajax="{{ route('user.pod.save', $post->id) }}"
                        data-count-key="saves-{{ $post->id }}">
                    <i class="bi bi-bookmark{{ $isSaved ? '-fill' : '' }}"></i> <span>{{ translate('Save') }}</span>
                </button>
                <button class="gb-post-action" type="button"
                        data-share-url="{{ route('user.pod.post', $post->id) }}"
                        data-share-title="{{ \Illuminate\Support\Str::limit($post->content ?? translate('Community post'), 60) }}">
                    <i class="bi bi-share"></i> <span>{{ translate('Share') }}</span>
                </button>
            </div>

            @if ($post->user_id !== $meId)
                <div style="padding:0 14px 12px">
                    <button class="gb-btn gb-btn-sm {{ $isFollowed ? 'gb-btn-outline' : '' }}" type="button"
                            data-gb-ajax="{{ route('user.pod.follow', $post->user_id) }}"
                            data-count-key="followers-{{ $post->user_id }}">
                        <i class="bi bi-person{{ $isFollowed ? '-fill' : '-plus' }}"></i>
                        <span data-count>{{ $isFollowed ? translate('Following') : translate('Follow') }}</span>
                    </button>
                </div>
            @endif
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


{{-- Report sheet --}}
<div class="gb-sheet-overlay" id="gbReportSheet">
    <div class="gb-sheet" role="dialog" aria-label="{{ translate('Report post') }}">
        <div class="gb-sheet-handle"></div>
        <h5 class="gb-sheet-title">{{ translate('Report this post') }}</h5>
        <input type="hidden" id="gbReportPostId" value="" />
        <div style="display:flex;flex-direction:column;gap:9px">
            @foreach (['spam' => translate('Spam'), 'harassment' => translate('Harassment'), 'violence' => translate('Violence or hate'), 'fraud' => translate('Fraud or scam'), 'other' => translate('Something else')] as $reason => $label)
                <label class="gb-row" style="border:1px solid var(--gb-border);border-radius:11px;cursor:pointer;margin:0">
                    <input type="radio" name="gbReportReason" value="{{ $reason }}" {{ $reason === 'spam' ? 'checked' : '' }}
                           style="width:17px;height:17px;accent-color:var(--gb-purple)" />
                    <span class="gb-row-body"><span class="gb-row-title">{{ $label }}</span></span>
                </label>
            @endforeach
        </div>
        <div class="gb-rec-actions" style="margin-top:14px">
            <button class="gb-btn" type="button" id="gbReportSubmit"><i class="bi bi-flag"></i> {{ translate('Submit report') }}</button>
            <button class="gb-btn gb-btn-outline" type="button" data-gb-sheet-close>{{ translate('Cancel') }}</button>
        </div>
    </div>
</div>

@endsection


@push('scripts')
<script nonce="{{ csp_nonce() }}">
(function () {
    var reportUrl = @json(route('user.pod.report'));
    var sheet = document.getElementById('gbReportSheet');
    var idField = document.getElementById('gbReportPostId');
    var submit = document.getElementById('gbReportSubmit');

    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-report-post]');
        if (!trigger || !sheet || !idField) return;
        idField.value = trigger.getAttribute('data-report-post');
        sheet.classList.add('is-open');
    });

    if (submit) {
        submit.addEventListener('click', function () {
            var id = idField ? idField.value : '';
            var reasonEl = document.querySelector('input[name="gbReportReason"]:checked');
            if (!id || !reasonEl) return;
            if (submit.dataset.busy === '1') return;
            submit.dataset.busy = '1';
            submit.disabled = true;

            window.gbRequest(reportUrl, {
                method: 'POST',
                body: new URLSearchParams({ type: 'post', id: id, reason: reasonEl.value })
            })
                .then(function (r) { return r.json().catch(function () { return { status: false }; }); })
                .then(function (data) {
                    submit.dataset.busy = '0';
                    submit.disabled = false;
                    if (sheet) sheet.classList.remove('is-open');
                    window.gbToast && gbToast(data.message || (data.status ? 'Report submitted.' : 'Could not submit the report.'), data.status ? 'success' : 'error');
                })
                .catch(function () {
                    submit.dataset.busy = '0';
                    submit.disabled = false;
                    window.gbToast && gbToast('Network error. Please try again.', 'error');
                });
        });
    }
})();
</script>
@endpush

