@extends('layouts.master')
@section('content')
<div class="i-card-xl">
    <div class="card-header d-flex justify-content-between align-items-center">
        <div>
            <h4 class="card-title mb-1">{{ $thread->profile_name ?: translate('WhatsApp Customer') }}</h4>
            <small class="text-muted">{{ $thread->external_customer_phone }}</small>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('user.whatsapp.conversations') }}" class="i-btn btn--outline-secondary btn--sm">
                <i class="bi bi-arrow-left"></i> {{ translate('Back to Conversations') }}
            </a>
            @if($thread->status !== 'HUMAN_ACTIVE' && $thread->status !== 'CLOSED')
                <form action="{{ route('user.whatsapp.conversations.takeover', $thread->id) }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="i-btn btn--warning btn--sm">
                        <i class="bi bi-person"></i> {{ translate('Take Over') }}
                    </button>
                </form>
            @endif
            @if(in_array($thread->status, ['HUMAN_REQUESTED', 'HUMAN_ACTIVE']))
                <form action="{{ route('user.whatsapp.conversations.resume', $thread->id) }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="i-btn btn--primary btn--sm">
                        <i class="bi bi-robot"></i> {{ translate('Resume AI') }}
                    </button>
                </form>
            @endif
            <span class="badge {{ $thread->isHumanControlled() ? 'bg-warning text-dark' : 'bg-success' }}">
                {{ $thread->status }}
            </span>
        </div>
    </div>

    <div class="card-body d-flex flex-column h-100">
        @if(session('success'))
            <div class="alert alert-success mb-3">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger mb-3">{{ session('error') }}</div>
        @endif

        <!-- Message Thread -->
        <div class="conversation-messages flex-grow-1 overflow-y-auto p-3 mb-3 border rounded bg-light"
             style="max-height: 500px;">
            @if($messages->isEmpty())
                <div class="text-center text-muted py-4">
                    <i class="bi bi-chat-dots fs-4 mb-2"></i><br>
                    {{ translate('No messages yet.') }}
                </div>
            @else
                @foreach($messages as $msg)
                    <div class="d-flex {{ $msg['direction'] === 'inbound' ? 'flex-row' : 'flex-row-reverse' }} mb-3">
                        <div class="p-2 rounded {{ $msg['direction'] === 'inbound' ? 'bg-white shadow-sm' : 'bg-primary text-white' }}
                             max-w-75 {{ $msg['direction'] === 'inbound' ? 'rounded-tl-lg rounded-tr-lg rounded-br-lg' : 'rounded-tr-lg rounded-tl-lg rounded-bl-lg' }}">
                            {{ $msg['message'] }}
                            <div class="text-{{ $msg['direction'] === 'inbound' ? 'secondary' : 'white' }} small mt-1">
                                {{ \Carbon\Carbon::parse($msg['created_at'])->format('h:i A') }}
                                @if($msg['direction'] === 'outbound' && $msg['message_id'])
                                    <span class="badge bg-{{ $msg['message_id'] ? 'success' : 'secondary' }} text-white ms-2">
                                        <i class="bi bi-check{{ str_contains($msg['message_id'] ?? '', 'delivered') ? '-all' : '' }}-lg"></i>
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            @endif
        </div>

        <!-- Reply Composer -->
        <div class="card p-3 border-top">
            <form action="{{ route('user.whatsapp.conversations.send', $thread->id) }}" method="POST">
                @csrf
                <div class="input-group">
                    <input type="text" name="message" class="form-control"
                           placeholder="{{ translate('Type a message...') }}"
                           autocomplete="off" required>
                    <button class="i-btn btn--primary" type="submit">
                        <i class="bi bi-send"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    .conversation-messages .badge {
        font-size: 0.65rem;
    }
    .conversation-messages .bg-white {
        border-left: 3px solid #e9ecef;
    }
    .conversation-messages .bg-primary {
        border-left: 3px solid rgba(255,255,255,0.3);
    }
</style>
@endsection