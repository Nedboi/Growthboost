@php
    $meId = (int) auth_user('web')->id;
    $isMine = (int) $comment->user_id === $meId;
@endphp
<div class="gb-comment {{ $comment->parent_id ? 'is-reply' : '' }}" id="comment-{{ $comment->id }}">
    <a href="{{ route('user.pod.member', $comment->user_id) }}">
        <img class="gb-avatar" src="{{ imageURL(@$comment->user->file, 'profile,user', true) }}"
             alt="{{ $comment->user?->name ?? '' }}" data-fallback="{{ get_default_img() }}" />
    </a>
    <div class="gb-comment-bubble">
        <div>
            <a href="{{ route('user.pod.member', $comment->user_id) }}" class="gb-comment-name" style="text-decoration:none">
                {{ $comment->user?->name ?? translate('Member') }}
            </a>
            <span class="gb-comment-time">
                {{ $comment->created_at->diffForHumans() }}
                @if ($comment->edited_at) · {{ translate('edited') }} @endif
            </span>
        </div>
        <div class="gb-comment-text gb-text-sm" style="margin-top:3px;white-space:pre-wrap">{{ $comment->content }}</div>
        <div class="gb-comment-tools">
            <button class="gb-comment-tool" type="button" data-reply="{{ $comment->id }}"
                    data-reply-name="{{ $comment->user?->name ?? translate('Member') }}">
                <i class="bi bi-reply"></i> {{ translate('Reply') }}
            </button>
            @if ($isMine)
                <button class="gb-comment-tool" type="button" data-comment-edit="{{ $comment->id }}">
                    <i class="bi bi-pencil"></i> {{ translate('Edit') }}
                </button>
                <button class="gb-comment-tool" type="button" data-comment-delete="{{ $comment->id }}">
                    <i class="bi bi-trash"></i> {{ translate('Delete') }}
                </button>
            @else
                <button class="gb-comment-tool" type="button" data-comment-report="{{ $comment->id }}">
                    <i class="bi bi-flag"></i> {{ translate('Report') }}
                </button>
            @endif
        </div>
    </div>
</div>
