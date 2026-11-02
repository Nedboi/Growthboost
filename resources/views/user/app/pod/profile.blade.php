@extends('layouts.gbapp')

@section('content')
@php
    $profile = $target->communityProfile;
    $niches  = is_array($profile?->niches) ? array_values(array_filter($profile->niches)) : [];
    $catLabels = ['question' => translate('Question'), 'tip' => translate('Tip'), 'showcase' => translate('Showcase'),
                  'success_story' => translate('Success story'), 'challenge' => translate('Challenge')];
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('Member profile') }}</h1>
        <p class="gb-page-sub">{{ $isSelf ? translate('This is you') : translate('Community member') }}</p>
    </div>
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.pod.index') }}"><i class="bi bi-arrow-left"></i> {{ translate('Back') }}</a>
</div>

<div class="gb-card">
    <div class="gb-profile-hero" style="text-align:center">
        <img src="{{ imageURL(@$target->file, 'profile,user', true) }}" alt="{{ $target->name }}"
             data-fallback="{{ get_default_img() }}" style="width:84px;height:84px;border-radius:50%;object-fit:cover;margin:0 auto 10px" />
        <h4>{{ $target->name }}</h4>
        <p>{{ $profile?->headline ?: translate('POD seller & creator') }}</p>

        @if ($profile?->bio)
            <p style="color:var(--text-secondary)">{{ $profile->bio }}</p>
        @endif

        <div class="gb-media-meta" style="justify-content:center;margin-bottom:11px">
            @if ($profile?->location)<span><i class="bi bi-geo-alt"></i> {{ $profile->location }}</span>@endif
            @if ($profile?->website)<a href="{{ $profile->website }}" target="_blank" rel="noopener"><i class="bi bi-link-45deg"></i> {{ translate('Website') }}</a>@endif
            <span><i class="bi bi-calendar3"></i> {{ ($profile?->created_at ?? $target->created_at)->format('M Y') }}</span>
        </div>

        @if ($niches)
            <div class="gb-media-meta" style="justify-content:center;margin-bottom:11px">
                @foreach ($niches as $niche)
                    <span class="gb-badge gb-badge-purple">{{ $niche }}</span>
                @endforeach
            </div>
        @endif

        <div class="gb-stat-grid" style="text-align:left">
            <div class="gb-stat-box">
                <div class="gb-sb-value" data-count-for="followers-{{ $target->id }}">{{ $followerCount }}</div>
                <div class="gb-sb-label">{{ translate('Followers') }}</div>
            </div>
            <div class="gb-stat-box">
                <div class="gb-sb-value">{{ $followingCount }}</div>
                <div class="gb-sb-label">{{ translate('Following') }}</div>
            </div>
            <div class="gb-stat-box">
                <div class="gb-sb-value">{{ $posts->total() }}</div>
                <div class="gb-sb-label">{{ translate('Posts') }}</div>
            </div>
        </div>

        <div class="gb-rec-actions" style="justify-content:center">
            @if ($isSelf)
                <a class="gb-btn" href="{{ route('user.pod.profile.edit') }}"><i class="bi bi-pencil"></i> {{ translate('Edit profile') }}</a>
            @else
                <button class="gb-btn {{ $following ? 'gb-btn-outline' : '' }}" type="button"
                        data-gb-ajax="{{ route('user.pod.follow', $target->id) }}"
                        data-count-key="followers-{{ $target->id }}">
                    <i class="bi bi-person{{ $following ? '-fill' : '-plus' }}"></i>
                    <span data-count>{{ $following ? translate('Following') : translate('Follow') }}</span>
                </button>
                <button class="gb-btn gb-btn-outline" type="button"
                        data-gb-ajax="{{ route('user.pod.block') }}"
                        data-gb-data='{"user_id": {{ (int) $target->id }}}'>
                    <i class="bi bi-slash-circle"></i>
                    <span>{{ $isBlocked ? translate('Unblock') : translate('Block') }}</span>
                </button>
                <button class="gb-btn gb-btn-outline" type="button" data-report-user="{{ $target->id }}">
                    <i class="bi bi-flag"></i> {{ translate('Report') }}
                </button>
            @endif
        </div>
        <p class="gb-hint-text" style="text-align:center">{{ translate('Direct messaging is not available yet.') }}</p>
    </div>
</div>

{{-- Public posts --}}
<div class="gb-section-head" style="margin-top:4px">
    <div class="gb-section-title">{{ translate('Posts') }}</div>
</div>

@if ($posts->isEmpty())
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-file-earmark-person"></i></span>
            <h5>{{ translate('No visible posts yet') }}</h5>
            <p>{{ $isSelf ? translate('Share your first post with the community.') : translate('This member has not posted in groups you can see.') }}</p>
            @if ($isSelf)
                <a class="gb-btn gb-btn-sm" href="{{ route('user.pod.compose') }}">{{ translate('Create Post') }}</a>
            @endif
        </div>
    </div>
@else
    @foreach ($posts as $post)
        @php $media = is_array($post->media) ? array_values(array_filter($post->media)) : []; @endphp
        <article class="gb-card gb-post">
            <div class="gb-post-body" style="padding-top:13px">
                @if ($post->title)<h4 class="gb-post-title">{{ $post->title }}</h4>@endif
                <div class="gb-post-meta" style="margin-bottom:6px">
                    <a href="{{ route('user.pod.group', $post->community->slug) }}" style="text-decoration:none">
                        <i class="bi bi-people"></i> {{ $post->community?->name ?? '' }}
                    </a>
                    <span>· {{ $post->created_at->diffForHumans() }}</span>
                    @if ($post->category && $post->category !== 'general')
                        <span class="gb-badge gb-badge-purple">{{ $catLabels[$post->category] ?? ucfirst($post->category) }}</span>
                    @endif
                </div>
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
                    <i class="bi bi-box-arrow-in-right"></i> <span>{{ translate('Open') }}</span>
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


{{-- Report sheet --}}
<div class="gb-sheet-overlay" id="gbReportSheet">
    <div class="gb-sheet" role="dialog" aria-label="{{ translate('Report member') }}">
        <div class="gb-sheet-handle"></div>
        <h5 class="gb-sheet-title">{{ translate('Report this member') }}</h5>
        <input type="hidden" id="gbReportUserId" value="{{ $target->id }}" />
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
    var idField = document.getElementById('gbReportUserId');
    var submit = document.getElementById('gbReportSubmit');

    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-report-user]');
        if (!trigger || !sheet) return;
        if (idField) idField.value = trigger.getAttribute('data-report-user');
        sheet.classList.add('is-open');
    });

    if (submit) {
        submit.addEventListener('click', function () {
            var id = idField ? idField.value : '';
            var reasonEl = document.querySelector('input[name="gbReportReason"]:checked');
            if (!id || !reasonEl || submit.dataset.busy === '1') return;
            submit.dataset.busy = '1';
            submit.disabled = true;
            window.gbRequest(reportUrl, {
                method: 'POST',
                body: new URLSearchParams({ type: 'user', id: id, reason: reasonEl.value })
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

