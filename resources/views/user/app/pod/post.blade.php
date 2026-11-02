@extends('layouts.gbapp')

@section('content')
@php
    $meId   = (int) auth_user('web')->id;
    $isMine = (int) $post->user_id === $meId;
    $media  = is_array($post->media) ? array_values(array_filter($post->media)) : [];
    $catLabels = ['question' => translate('Question'), 'tip' => translate('Tip'), 'showcase' => translate('Showcase'),
                  'success_story' => translate('Success story'), 'challenge' => translate('Challenge'),
                  'general' => translate('Discussion')];
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('Post') }}</h1>
        <p class="gb-page-sub">{{ $post->community?->name ?? '' }}</p>
    </div>
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.pod.index') }}"><i class="bi bi-arrow-left"></i> {{ translate('Back') }}</a>
</div>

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
                @if ($post->category)
                    <span class="gb-badge gb-badge-purple">{{ $catLabels[$post->category] ?? ucfirst($post->category) }}</span>
                @endif
                @if ($post->edited_at)<span>· {{ translate('edited') }}</span>@endif
            </div>
        </div>
        <div class="gb-post-menu">
            @if ($isMine)
                <a class="gb-icon-btn" href="{{ route('user.pod.edit', $post->id) }}" aria-label="{{ translate('Edit') }}"><i class="bi bi-pencil"></i></a>
            @else
                <button class="gb-icon-btn" type="button" data-report-post="{{ $post->id }}" aria-label="{{ translate('Report') }}"><i class="bi bi-three-dots"></i></button>
            @endif
        </div>
    </div>

    <div class="gb-post-body">
        @if ($post->title)<h4 class="gb-post-title">{{ $post->title }}</h4>@endif
        @if ($post->content)
            <div class="gb-post-text" style="white-space:pre-wrap">{{ $post->content }}</div>
        @endif

        @if ($media)
            <div class="gb-post-media {{ count($media) > 1 ? 'is-multi' : 'is-single' }}" style="margin-top:11px">
                @foreach ($media as $src)
                    <img src="{{ $src }}" alt="" data-fallback="{{ get_default_img() }}" data-gb-lightbox="{{ $src }}" />
                @endforeach
            </div>
        @endif

        @if ($post->product)
            <a class="gb-post-product-chip" href="{{ route('user.store.product.show', $post->product->id) }}" style="margin-top:11px">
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
        <span><i class="bi bi-chat-dots"></i> <span data-comment-count data-count-for="comments-{{ $post->id }}">{{ $post->comments_count }}</span></span>
        <span><i class="bi bi-bookmark"></i> <span data-count-for="saves-{{ $post->id }}">{{ $post->saves_count }}</span></span>
    </div>

    <div class="gb-post-actions">
        <button class="gb-post-action {{ $liked ? 'is-liked is-on' : '' }}" type="button"
                data-gb-ajax="{{ route('user.pod.like', $post->id) }}"
                data-count-key="likes-{{ $post->id }}" data-toggle-like>
            <i class="bi bi-heart{{ $liked ? '-fill' : '' }}"></i> <span>{{ translate('Like') }}</span>
        </button>
        <button class="gb-post-action {{ $saved ? 'is-on' : '' }}" type="button"
                data-gb-ajax="{{ route('user.pod.save', $post->id) }}"
                data-count-key="saves-{{ $post->id }}">
            <i class="bi bi-bookmark{{ $saved ? '-fill' : '' }}"></i> <span>{{ translate('Save') }}</span>
        </button>
        <button class="gb-post-action" type="button"
                data-share-url="{{ route('user.pod.post', $post->id) }}"
                data-share-title="{{ \Illuminate\Support\Str::limit($post->content ?? translate('Community post'), 60) }}">
            <i class="bi bi-share"></i> <span>{{ translate('Share') }}</span>
        </button>
        @if ($canModerate)
            <button class="gb-post-action" type="button"
                    data-gb-ajax="{{ route('user.pod.hide', $post->id) }}">
                <i class="bi bi-eye-slash"></i> <span>{{ translate('Moderate') }}</span>
            </button>
        @endif
    </div>

    @if ($isMine)
        <div class="gb-rec-actions" style="padding:0 14px 13px">
            <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.pod.edit', $post->id) }}">
                <i class="bi bi-pencil"></i> {{ translate('Edit') }}
            </a>
            <form method="post" action="{{ route('user.pod.destroy', $post->id) }}"
                  data-confirm="{{ translate('Delete this post permanently? Comments go with it.') }}">
                @csrf
                <button class="gb-btn gb-btn-sm gb-btn-danger" type="submit"><i class="bi bi-trash"></i> {{ translate('Delete') }}</button>
            </form>
        </div>
    @endif

    @if ($post->user_id !== $meId)
        <div style="padding:0 14px 13px">
            <button class="gb-btn gb-btn-sm gb-btn-outline" type="button"
                    data-gb-ajax="{{ route('user.pod.follow', $post->user_id) }}"
                    data-count-key="followers-{{ $post->user_id }}">
                <i class="bi bi-person-plus"></i>
                <span data-count>{{ translate('Follow') }}</span>
            </button>
        </div>
    @endif
</article>


{{-- Comments --}}
<div class="gb-card gb-card-flush">
    <div class="gb-section-head" style="padding:14px 14px 0">
        <div class="gb-section-title">{{ translate('Comments') }} <span data-comment-count>({{ $post->comments_count }})</span></div>
    </div>

    <div id="gbComments" style="margin-top:10px">
        @forelse ($comments as $comment)
            @include('user.app.pod._comment', ['comment' => $comment])
        @empty
            <div class="gb-empty" style="padding:18px 14px">
                <span class="gb-empty-icon"><i class="bi bi-chat-square-dots"></i></span>
                <h5>{{ translate('No comments yet') }}</h5>
                <p>{{ translate('Start the conversation below.') }}</p>
            </div>
        @endforelse
    </div>

    @if ($comments->nextPageUrl())
        <div style="text-align:center;padding:9px 14px">
            <button class="gb-btn gb-btn-sm gb-btn-outline" type="button" id="gbLoadMore"
                    data-url="{{ $comments->nextPageUrl() }}">
                {{ translate('Load more comments') }}
            </button>
        </div>
    @endif

    <form class="gb-comment-form" data-gb-comment-form data-gb-target="#gbComments"
          action="{{ route('user.pod.comment.store', $post->id) }}">
        <div style="flex:1">
            <div id="gbReplyChip" class="gb-hint-text gb-hidden" style="margin-bottom:5px">
                <span id="gbReplyLabel"></span>
                <button type="button" id="gbReplyCancel" style="background:none;border:none;color:var(--gb-purple);cursor:pointer;font-size:12.5px">
                    {{ translate('Cancel') }}
                </button>
            </div>
            <input type="hidden" name="parent_id" id="gbParentId" value="" />
            <textarea rows="1" data-autogrow maxlength="2000"
                      placeholder="{{ translate('Add a comment…') }}"
                      aria-label="{{ translate('Add a comment') }}"></textarea>
        </div>
        <button class="gb-chat-send" type="submit" aria-label="{{ translate('Send') }}"><i class="bi bi-send"></i></button>
    </form>
</div>


{{-- Report sheet --}}
<div class="gb-sheet-overlay" id="gbReportSheet">
    <div class="gb-sheet" role="dialog" aria-label="{{ translate('Report post') }}">
        <div class="gb-sheet-handle"></div>
        <h5 class="gb-sheet-title">{{ translate('Report this post') }}</h5>
        <input type="hidden" id="gbReportPostId" value="{{ $post->id }}" />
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
    var commentUpdateUrl = function (id) { return @json(route('user.pod.comment.update', '__ID__')).replace('__ID__', id); };
    var commentDeleteUrl = function (id) { return @json(route('user.pod.comment.destroy', '__ID__')).replace('__ID__', id); };
    var reportUrl = @json(route('user.pod.report'));

    function setCommentCounts(value) {
        document.querySelectorAll('[data-comment-count]').forEach(function (el) { el.textContent = value; });
    }
    function currentCommentCount() {
        var el = document.querySelector('[data-comment-count]');
        return el ? (parseInt(el.textContent, 10) || 0) : 0;
    }

    /* Keep every comment counter in sync when one of them changes */
    var counters = document.querySelectorAll('[data-comment-count]');
    if (window.MutationObserver && counters.length > 1) {
        var observer = new MutationObserver(function () {
            var first = counters[0].textContent.trim();
            counters.forEach(function (el) { if (el.textContent.trim() !== first) el.textContent = first; });
        });
        counters.forEach(function (el) { observer.observe(el, { childList: true, characterData: true, subtree: true }); });
    }

    /* Reply */
    document.addEventListener('click', function (e) {
        var reply = e.target.closest('[data-reply]');
        if (reply) {
            var parent = document.getElementById('gbParentId');
            var chip = document.getElementById('gbReplyChip');
            var label = document.getElementById('gbReplyLabel');
            var ta = document.querySelector('[data-gb-comment-form] textarea');
            if (parent) parent.value = reply.getAttribute('data-reply');
            if (chip) chip.classList.remove('gb-hidden');
            if (label) label.textContent = @json(translate('Replying to')) + ' ' + (reply.getAttribute('data-reply-name') || '') + ' — ';
            if (ta) ta.focus();
            return;
        }
        if (e.target.closest && e.target.closest('#gbReplyCancel')) {
            var p = document.getElementById('gbParentId');
            var c = document.getElementById('gbReplyChip');
            if (p) p.value = '';
            if (c) c.classList.add('gb-hidden');
        }
    });

    function makeTools(id) {
        var tools = document.createElement('div');
        tools.className = 'gb-comment-tools';
        var edit = document.createElement('button');
        edit.type = 'button'; edit.className = 'gb-comment-tool';
        edit.setAttribute('data-comment-edit', id);
        edit.innerHTML = '<i class="bi bi-pencil"></i> Edit';
        var del = document.createElement('button');
        del.type = 'button'; del.className = 'gb-comment-tool';
        del.setAttribute('data-comment-delete', id);
        del.innerHTML = '<i class="bi bi-trash"></i> Delete';
        tools.appendChild(edit); tools.appendChild(del);
        return tools;
    }

    /* Edit comment */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-comment-edit]');
        if (!btn) return;
        var id = btn.getAttribute('data-comment-edit');
        var comment = document.getElementById('comment-' + id);
        if (!comment || comment.dataset.editing === '1') return;
        comment.dataset.editing = '1';
        var textEl = comment.querySelector('.gb-comment-text');
        if (!textEl) return;
        var original = textEl.textContent;
        textEl.innerHTML = '';
        var ta = document.createElement('textarea');
        ta.className = 'gb-textarea';
        ta.style.minHeight = '70px';
        ta.maxLength = 2000;
        ta.value = original;
        var tools = document.createElement('div');
        tools.className = 'gb-comment-tools';
        var save = document.createElement('button');
        save.type = 'button'; save.className = 'gb-comment-tool';
        save.innerHTML = '<i class="bi bi-check2"></i> Save';
        var cancel = document.createElement('button');
        cancel.type = 'button'; cancel.className = 'gb-comment-tool';
        cancel.innerHTML = '<i class="bi bi-x-lg"></i> Cancel';
        tools.appendChild(save); tools.appendChild(cancel);
        textEl.appendChild(ta); textEl.appendChild(tools);
        ta.focus();

        cancel.addEventListener('click', function () {
            comment.dataset.editing = '0';
            textEl.textContent = original;
            var toolsEl = comment.querySelector('.gb-comment-tools');
            if (toolsEl) toolsEl.replaceWith(makeTools(id));
        });
        save.addEventListener('click', function () {
            if (save.dataset.busy === '1') return;
            var value = ta.value.trim();
            if (!value) { window.gbToast && gbToast('Comment cannot be empty.', 'error'); return; }
            save.dataset.busy = '1'; save.disabled = true;
            window.gbRequest(commentUpdateUrl(id), { method: 'POST', body: new URLSearchParams({ content: value }) })
                .then(function (r) { return r.json().catch(function () { return { status: false }; }); })
                .then(function (data) {
                    save.dataset.busy = '0'; save.disabled = false;
                    if (!data.status) { window.gbToast && gbToast(data.message || 'Could not update the comment.', 'error'); return; }
                    comment.dataset.editing = '0';
                    textEl.textContent = value;
                    var toolsEl = comment.querySelector('.gb-comment-tools');
                    if (toolsEl) toolsEl.replaceWith(makeTools(id));
                    window.gbToast && gbToast('Comment updated.', 'success');
                })
                .catch(function () {
                    save.dataset.busy = '0'; save.disabled = false;
                    window.gbToast && gbToast('Network error. Comment not saved.', 'error');
                });
        });
    });


    /* Delete comment */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-comment-delete]');
        if (!btn) return;
        var id = btn.getAttribute('data-comment-delete');
        if (!window.confirm('Delete this comment?')) return;
        if (btn.dataset.busy === '1') return;
        btn.dataset.busy = '1';
        window.gbRequest(commentDeleteUrl(id), { method: 'POST' })
            .then(function (r) { return r.json().catch(function () { return { status: false }; }); })
            .then(function (data) {
                btn.dataset.busy = '0';
                if (!data.status) { window.gbToast && gbToast(data.message || 'Could not delete the comment.', 'error'); return; }
                var comment = document.getElementById('comment-' + id);
                if (comment) comment.remove();
                setCommentCounts(Math.max(0, currentCommentCount() - 1));
                window.gbToast && gbToast('Comment deleted.', 'success');
            })
            .catch(function () {
                btn.dataset.busy = '0';
                window.gbToast && gbToast('Network error. Please try again.', 'error');
            });
    });

    /* Load more comments */
    var loadMore = document.getElementById('gbLoadMore');
    if (loadMore) {
        loadMore.addEventListener('click', function () {
            if (loadMore.dataset.busy === '1') return;
            loadMore.dataset.busy = '1';
            loadMore.disabled = true;
            loadMore.textContent = @json(translate('Loading…'));
            fetch(loadMore.getAttribute('data-url'), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    loadMore.dataset.busy = '0';
                    loadMore.disabled = false;
                    var list = document.getElementById('gbComments');
                    if (data.html && list) {
                        var empty = list.querySelector('.gb-empty');
                        if (empty) empty.remove();
                        list.insertAdjacentHTML('beforeend', data.html);
                    }
                    if (typeof data.count !== 'undefined') setCommentCounts(data.count);
                    if (data.next) {
                        loadMore.setAttribute('data-url', data.next);
                        loadMore.textContent = @json(translate('Load more comments'));
                    } else {
                        loadMore.remove();
                    }
                })
                .catch(function () {
                    loadMore.dataset.busy = '0';
                    loadMore.disabled = false;
                    loadMore.textContent = @json(translate('Load more comments'));
                    window.gbToast && gbToast('Could not load more comments.', 'error');
                });
        });
    }

    /* Report post */
    var sheet = document.getElementById('gbReportSheet');
    var idField = document.getElementById('gbReportPostId');
    var reportSubmit = document.getElementById('gbReportSubmit');
    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-report-post]');
        if (!trigger || !sheet) return;
        if (idField) idField.value = trigger.getAttribute('data-report-post');
        sheet.classList.add('is-open');
    });
    if (reportSubmit) {
        reportSubmit.addEventListener('click', function () {
            var id = idField ? idField.value : '';
            var reasonEl = document.querySelector('input[name="gbReportReason"]:checked');
            if (!id || !reasonEl || reportSubmit.dataset.busy === '1') return;
            reportSubmit.dataset.busy = '1';
            reportSubmit.disabled = true;
            window.gbRequest(reportUrl, {
                method: 'POST',
                body: new URLSearchParams({ type: 'post', id: id, reason: reasonEl.value })
            })
                .then(function (r) { return r.json().catch(function () { return { status: false }; }); })
                .then(function (data) {
                    reportSubmit.dataset.busy = '0';
                    reportSubmit.disabled = false;
                    if (sheet) sheet.classList.remove('is-open');
                    window.gbToast && gbToast(data.message || (data.status ? 'Report submitted.' : 'Could not submit the report.'), data.status ? 'success' : 'error');
                })
                .catch(function () {
                    reportSubmit.dataset.busy = '0';
                    reportSubmit.disabled = false;
                    window.gbToast && gbToast('Network error. Please try again.', 'error');
                });
        });
    }
})();
</script>
@endpush

