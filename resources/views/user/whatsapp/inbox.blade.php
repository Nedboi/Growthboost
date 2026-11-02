@extends('layouts.master')
@section('content')
<div class="whatsapp-inbox" style="display: flex; flex-direction: column; height: 100vh; overflow: hidden;">
    <!-- Header -->
    <div class="card-header d-flex justify-content-between align-items-between p-3 border-bottom bg-white">
        <div>
            <h5 class="card-title mb-0">{{ translate('WhatsApp Inbox') }}</h5>
            <small class="text-muted">
                @if($integration && $integration->is_active)
                    <span class="badge bg-success">{{ translate('Connected') }}</span> {{ $integration->display_phone_number ?: $integration->phone_number_id }}
                @else
                    <span class="badge bg-danger">{{ translate('Not connected') }}</span>
                @endif
            </small>
        </div>
        <div class="d-flex gap-2">
            @if(!$integration || !$integration->is_active)
                <a href="{{ route('user.whatsapp.index') }}" class="i-btn btn--primary btn--sm">
                    <i class="bi bi-gear"></i> {{ translate('Connect WhatsApp') }}
                </a>
            @endif
            <button class="i-btn btn--outline-secondary btn--sm" id="refreshBtn">
                <i class="bi bi-arrow-clockwise"></i> {{ translate('Refresh') }}
            </button>
        </div>
    </div>

    <!-- Three-pane layout -->
    <div style="display: flex; flex: 1; overflow: hidden;">

        <!-- LEFT: Conversations List -->
        <div class="whatsapp-left-pane" style="flex: 0 0 380px; border-right: 1px solid #dee2e6; display: flex; flex-direction: column; overflow: hidden; background: #f8f9fa;">
            <div class="p-3 border-bottom bg-white">
                <h6 class="mb-1 text-muted small text-uppercase">{{ translate('Conversations') }}</h6>
                <div class="input-group input-group-sm">
                    <input type="text" id="conversationSearch" class="form-control form-control-sm"
                           placeholder="{{ translate('Search customers...') }}">
                    <button class="btn btn-outline-secondary" type="button"><i class="bi bi-search"></i></button>
                </div>
                <div class="mt-2 d-flex gap-2">
                    <button class="btn btn-outline-primary btn-sm flex-fill" data-filter="all">{{ translate('All') }}</button>
                    <button class="btn btn-outline-primary btn-sm flex-fill" data-filter="unread">{{ translate('Unread') }}</button>
                    <button class="btn btn-outline-primary btn-sm flex-fill" data-filter="open">{{ translate('Open') }}</button>
                    <button class="btn btn-outline-primary btn-sm flex-fill" data-filter="closed">{{ translate('Closed') }}</button>
                </div>
            </div>
            <div id="conversationList" style="flex: 1; overflow-y: auto; padding: 0;">
                @if($threads->count() === 0)
                    <div class="p-4 text-center text-muted">
                        <i class="bi bi-chat-dots fs-4 mb-2 opacity-50"></i><br>
                        {{ translate('No conversations yet.') }}
                    </div>
                @else
                    <div class="list-group list-group-flush">
                        @foreach($threads as $thread)
                            <a href="{{ route('user.whatsapp.inbox', ['conversation_id' => $thread->id]) }}"
                               class="list-group-item list-group-item-action d-flex align-items-center py-3
                               {{ $selectedThread && $selectedThread->id === $thread->id ? 'bg-primary text-white' : '' }}
                               {{ $thread->status === 'CLOSED' ? 'opacity-75' : '' }}"
                               style="{{ $thread->status === 'CLOSED' ? 'text-decoration: line-through;' : '' }}">
                                <div class="flex-grow-1">
                                    <div class="d-flex justify-content-between align-items-start mb-1">
                                        <span class="{{ $selectedThread && $selectedThread->id === $thread->id ? 'text-white' : 'text-dark' }} fw-medium">
                                            {{ $thread->profile_name ?: translate('Unknown') }}
                                        </span>
                                        <span class="badge {{ $selectedThread && $selectedThread->id === $thread->id ? 'bg-white text-primary' : ($thread->status === 'HUMAN_ACTIVE' ? 'bg-warning text-dark' : ($thread->status === 'CLOSED' ? 'bg-secondary' : 'bg-success')) }} small">
                                            {{ $thread->status }}
                                        </span>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="{{ $selectedThread && $selectedThread->id === $thread->id ? 'text-white' : 'text-muted' }} small">{{ $thread->external_customer_phone }}</span>
                                        <span class="{{ $selectedThread && $selectedThread->id === $thread->id ? 'text-white-75' : 'text-muted' }} small">{{ $thread->last_message_at?->diffForHumans() ?: '-' }}</span>
                                    </div>
                                    <div class="mt-1">
                                        <span class="{{ $selectedThread && $selectedThread->id === $thread->id ? 'text-white-75' : 'text-muted' }} small truncate" style="max-width: 260px; display: block;">
                                            {{ $thread->last_message ?: translate('No messages') }}
                                        </span>
                                    </div>
                                </div>
                            </a>
                        @endforeach
                    </div>
                    {{ $threads->links() }}
                @endif
            </div>
        </div>

        <!-- MIDDLE: Message History -->
        <div class="whatsapp-middle-pane" style="flex: 1; display: flex; flex-direction: column; overflow: hidden; background: #ffffff;">
            @if(!$selectedThread)
                <div class="d-flex flex-column h-100 align-items-center justify-content-center text-muted">
                    <i class="bi bi-chat-right-text fs-1 mb-3 opacity-25"></i>
                    <h5>{{ translate('Select a conversation') }}</h5>
                    <p>{{ translate('Choose a customer from the left to view messages and send replies.') }}</p>
                </div>
            @else
                <div class="d-flex flex-column h-100">
                    <!-- Conversation header -->
                    <div class="p-3 border-bottom bg-white d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-0">{{ $selectedThread->profile_name ?: translate('Customer') }}</h6>
                            <small class="text-muted">{{ $selectedThread->external_customer_phone }}</small>
                        </div>
                        <div class="d-flex gap-2">
                            <span class="badge {{ $selectedThread->isHumanControlled() ? 'bg-warning text-dark' : 'bg-success' }}">{{ $selectedThread->status }}</span>
                            @if($selectedThread->status !== 'HUMAN_ACTIVE' && $selectedThread->status !== 'CLOSED')
                                <form action="{{ route('user.whatsapp.conversations.takeover', $selectedThread->id) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button type="submit" class="i-btn btn--warning btn--sm">
                                        <i class="bi bi-person"></i> {{ translate('Take Over') }}
                                    </button>
                                </form>
                            @endif
                            @if(in_array($selectedThread->status, ['HUMAN_REQUESTED', 'HUMAN_ACTIVE']))
                                <form action="{{ route('user.whatsapp.conversations.resume', $selectedThread->id) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button type="submit" class="i-btn btn--primary btn--sm">
                                        <i class="bi bi-robot"></i> {{ translate('Resume AI') }}
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <!-- Messages -->
                    <div id="messageArea" style="flex: 1; overflow-y: auto; padding: 1rem; background: #f0f2f5;">
                        @if($messages->isEmpty())
                            <div class="text-center text-muted py-5">
                                <i class="bi bi-chat-dots fs-4 mb-2 opacity-50"></i><br>
                                {{ translate('No messages yet.') }}
                            </div>
                        @else
                            @foreach($messages as $msg)
                                <div class="d-flex {{ $msg['direction'] === 'inbound' ? 'flex-row' : 'flex-row-reverse' }} mb-3 animate__animated animate__fadeIn">
                                    <div class="p-2 rounded {{ $msg['direction'] === 'inbound' ? 'bg-white shadow-sm' : 'bg-primary text-white' }}
                                         max-w-75 {{ $msg['direction'] === 'inbound' ? 'rounded-3 rounded-br-lg' : 'rounded-3 rounded-bl-lg' }}">
                                        @if($msg['message_type'] === 'media' && $msg['media_url'])
                                            <div class="mb-2">
                                                <img src="{{ $msg['media_url'] }}" class="img-fluid rounded" style="max-width: 200px; max-height: 150px;" alt="{{ translate('Media') }}">
                                            </div>
                                        @else
                                            {{ $msg['message'] }}
                                        @endif
                                        <div class="text-{{ $msg['direction'] === 'inbound' ? 'secondary' : 'white' }} small mt-1">
                                            {{ \Carbon\Carbon::parse($msg['created_at'])->format('h:i A') }}
                                            @if($msg['direction'] === 'outbound')
                                                <span class="badge bg-{{ $msg['message_id'] ? 'success' : 'secondary' }} text-white ms-2">
                                                    <i class="bi bi-check{{ $msg['message_id'] ? '' : '-all' }}-lg"></i>
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                        @endif
                    </div>

                    <!-- Composer -->
                    <div class="card p-3 border-top bg-white">
                        <form action="{{ route('user.whatsapp.conversations.send', $selectedThread->id) }}" method="POST" id="sendMessageForm">
                            @csrf
                            <div class="input-group">
                                <input type="text" name="message" class="form-control"
                                       placeholder="{{ translate('Type a message...') }}"
                                       autocomplete="off" required>
                                <label class="btn btn-outline-secondary" style="margin: 0;">
                                    <i class="bi bi-paperclip"></i>
                                    <input type="file" name="attachment" accept="image/*,video/*,application/pdf" style="display: none;">
                                </label>
                                <button class="i-btn btn--primary" type="submit">
                                    <i class="bi bi-send"></i>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        </div>

        <!-- RIGHT: Customer Profile -->
        <div class="whatsapp-right-pane" style="flex: 0 0 360px; border-left: 1px solid #dee2e6; display: flex; flex-direction: column; overflow: hidden; background: #f8f9fa;">
            <div class="p-3 border-bottom bg-white">
                <h6 class="mb-1 text-muted small text-uppercase">{{ translate('Customer Profile') }}</h6>
            </div>
            <div style="flex: 1; overflow-y: auto; padding: 1rem;">
                @if($customerProfile)
                    <div class="card mb-3">
                        <div class="card-body">
                            <h6 class="card-title">{{ $customerProfile->name ?: $customerProfile->email ?: translate('Customer') }}</h6>
                            <p class="text-muted small mb-2">{{ $customerProfile->phone ?: translate('No phone') }}</p>
                            <p class="text-muted small mb-3">{{ $customerProfile->email ?: translate('No email') }}</p>

                            <hr>
                            <h6 class="mb-1 text-muted small text-uppercase">{{ translate('AI Status') }}</h6>
                            <span class="badge {{ $selectedThread && $selectedThread->isHumanControlled() ? 'bg-warning text-dark' : 'bg-success' }} mb-2">
                                {{ $selectedThread && $selectedThread->isHumanControlled() ? translate('Human Assigned') : translate('AI Active') }}
                            </span>
                            <p class="text-muted small">{{ translate('AI responds automatically when enabled. Take over to respond manually.') }}</p>

                            <hr>
                            <h6 class="mb-1 text-muted small text-uppercase">{{ translate('Human Assignment') }}</h6>
                            @if($selectedThread && $selectedThread->isHumanControlled())
                                <span class="badge bg-info">{{ translate('Assigned to agent') }}</span>
                            @else
                                <span class="text-muted small">{{ translate('Not assigned') }}</span>
                            @endif
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-body">
                            <h6 class="card-title mb-3">{{ translate('Recent Orders') }}</h6>
                            <p class="text-muted small">{{ translate('Order history will appear here when commerce integration is enabled.') }}</p>
                        </div>
                    </div>
                @elseif($selectedThread)
                    <div class="p-4 text-center text-muted">
                        <i class="bi bi-person fs-4 mb-2 opacity-50"></i><br>
                        {{ translate('Customer profile not found.') }}
                    </div>
                @else
                    <div class="p-4 text-center text-muted">
                        <i class="bi bi-person fs-4 mb-2 opacity-50"></i><br>
                        {{ translate('Select a conversation to view customer details.') }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<style>
    .whatsapp-inbox .max-w-75 {
        max-width: 75%;
    }
    .whatsapp-inbox .truncate {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .whatsapp-inbox .animate__fadeIn {
        animation-duration: 0.3s;
    }
</style>

<script>
    // Auto-scroll message area to bottom on load
    const messageArea = document.getElementById('messageArea');
    if (messageArea) {
        messageArea.scrollTop = messageArea.scrollHeight;
    }

    // Conversation search filter
    document.getElementById('conversationSearch')?.addEventListener('input', function (e) {
        const term = e.target.value.toLowerCase();
        document.querySelectorAll('.whatsapp-left-pane .list-group-item').forEach(function (item) {
            const text = item.textContent.toLowerCase();
            item.style.display = text.includes(term) ? '' : 'none';
        });
    });

    // Filter buttons
    document.querySelectorAll('.whatsapp-left-pane button[data-filter]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const filter = this.dataset.filter;
            document.querySelectorAll('.whatsapp-left-pane .list-group-item').forEach(function (item) {
                const status = item.querySelector('.badge')?.textContent?.toLowerCase() || '';
                let show = true;
                if (filter === 'unread') show = status.includes('unread') || !status.includes('closed');
                if (filter === 'open') show = !status.includes('closed');
                if (filter === 'closed') show = status.includes('closed');
                item.style.display = show ? '' : 'none';
            });
        });
    });
</script>
@endsection