@extends('layouts.gbapp')

@section('content')
@php
    $typeIcons = [
        'comment'             => ['bi-chat-fill', 'gb-kpi-purple'],
        'like'                => ['bi-heart-fill', 'gb-kpi-pink'],
        'mention'             => ['bi-at', 'gb-kpi-blue'],
        'post_shared'         => ['bi-send-fill', 'gb-kpi-green'],
        'new_member'          => ['bi-person-plus-fill', 'gb-kpi-blue'],
        'member_approved'     => ['bi-person-check-fill', 'gb-kpi-green'],
        'rule_violation'      => ['bi-exclamation-triangle-fill', 'gb-kpi-amber'],
        'community_announcement' => ['bi-megaphone-fill', 'gb-kpi-amber'],
    ];
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('Community notifications') }}</h1>
        <p class="gb-page-sub">
            @if ($unreadCount > 0)
                {{ $unreadCount }} {{ translate('unread') }}
            @else
                {{ translate('You are all caught up') }}
            @endif
        </p>
    </div>
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.pod.index') }}"><i class="bi bi-arrow-left"></i> {{ translate('Back') }}</a>
</div>

@if ($notifications->isEmpty())
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-bell-slash"></i></span>
            <h5>{{ translate('No notifications yet') }}</h5>
            <p>{{ translate('Likes, comments, replies and group events show up here.') }}</p>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.pod.index') }}">{{ translate('Open feed') }}</a>
        </div>
    </div>
@else
    <div class="gb-card">
        <div class="gb-list">
            @foreach ($notifications as $notification)
                @php
                    $icon = $typeIcons[$notification->type] ?? ['bi-bell-fill', 'gb-kpi-purple'];
                    $target = null;
                    if (!empty($notification->data['post_id'])) {
                        $target = route('user.pod.post', $notification->data['post_id']);
                    } elseif ($notification->community) {
                        $target = route('user.pod.group', $notification->community->slug);
                    }
                @endphp
                <{{ $target ? 'a' : 'div' }} class="gb-row" {{ $target ? 'data-noti="'.$notification->id.'" data-noti-url="'.e($target).'"' : '' }}
                    style="{{ $notification->is_read ? 'opacity:.65' : '' }}">
                    <span class="gb-row-icon {{ $icon[1] }}"><i class="bi {{ $icon[0] }}"></i></span>
                    <span class="gb-row-body">
                        <span class="gb-row-title">{{ $notification->title }}</span>
                        <span class="gb-row-sub">{{ $notification->message }}</span>
                        <span class="gb-row-sub">
                            @if ($notification->community)<i class="bi bi-people"></i> {{ $notification->community->name }} · @endif
                            {{ $notification->created_at->diffForHumans() }}
                        </span>
                    </span>
                    <span class="gb-row-end">
                        @if (!$notification->is_read)
                            <span class="gb-badge gb-badge-purple">{{ translate('New') }}</span>
                        @endif
                        @if ($target)<i class="bi bi-chevron-right"></i>@endif
                    </span>
                </{{ $target ? 'a' : 'div' }}>
            @endforeach
        </div>
    </div>

    @if ($notifications->hasPages())
        <div class="gb-pagination">
            @if ($notifications->hasPrevPage())
                <a class="gb-page-link" href="{{ $notifications->previousPageUrl() }}"><i class="bi bi-chevron-left"></i></a>
            @endif
            @for ($i = 1; $i <= $notifications->lastPage(); $i++)
                @if ($i === $notifications->currentPage())
                    <span class="gb-page-link is-active">{{ $i }}</span>
                @elseif (abs($i - $notifications->currentPage()) <= 3 || $i === 1 || $i === $notifications->lastPage())
                    <a class="gb-page-link" href="{{ $notifications->url($i) }}">{{ $i }}</a>
                @endif
            @endfor
            @if ($notifications->hasNextPage())
                <a class="gb-page-link" href="{{ $notifications->nextPageUrl() }}"><i class="bi bi-chevron-right"></i></a>
            @endif
        </div>
    @endif
@endif

@endsection

@push('scripts')
<script nonce="{{ csp_nonce() }}">
(function () {
    var readUrl = @json(route('user.pod.notification.read'));
    document.addEventListener('click', function (e) {
        var row = e.target.closest('[data-noti]');
        if (!row) return;
        var id = row.getAttribute('data-noti');
        var url = row.getAttribute('data-noti-url');
        if (!id || !url) return;
        e.preventDefault();
        window.gbRequest(readUrl, { method: 'POST', body: new URLSearchParams({ id: id }) })
            .then(function () { window.location.href = url; })
            .catch(function () { window.location.href = url; });
    });
})();
</script>
@endpush
