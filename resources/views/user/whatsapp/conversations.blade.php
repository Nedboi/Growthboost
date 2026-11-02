@extends('layouts.master')
@section('content')
    <div class="i-card-md">
        <div class="card-header">
            <h4 class="card-title">{{ translate('WhatsApp Conversations') }}</h4>
            <a href="{{ route('user.whatsapp.index') }}" class="i-btn btn--primary btn--lg">
                <i class="bi bi-gear"></i> {{ translate('Settings') }}
            </a>
        </div>
        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif

            @if($threads->count() === 0)
                <p class="text-muted">{{ translate('No conversations yet. They appear here as customers message your connected number.') }}</p>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>{{ translate('Customer') }}</th>
                                <th>{{ translate('Number') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th>{{ translate('Last message') }}</th>
                                <th>{{ translate('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach($threads as $thread)
                            <tr>
                                <td><a href="{{ route('user.whatsapp.conversations.show', $thread->id) }}">{{ $thread->profile_name ?: translate('Unknown') }}</a></td>
                                <td>{{ $thread->external_customer_phone }}</td>
                                <td>
                                    <span class="badge {{
                                        in_array($thread->status, ['HUMAN_REQUESTED', 'HUMAN_ACTIVE']) ? 'bg-warning text-dark' :
                                        ($thread->status === 'CLOSED' ? 'bg-secondary' : 'bg-success')
                                    }}">{{ $thread->status }}</span>
                                </td>
                                <td>{{ $thread->last_message_at?->diffForHumans() ?: '-' }}</td>
                                <td>
                                    @if($thread->status !== 'HUMAN_ACTIVE' && $thread->status !== 'CLOSED')
                                        <form action="{{ route('user.whatsapp.conversations.takeover', $thread->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="i-btn btn--sm warning">
                                                <i class="bi bi-person"></i> {{ translate('Take over') }}
                                            </button>
                                        </form>
                                    @endif
                                    @if(in_array($thread->status, ['HUMAN_REQUESTED', 'HUMAN_ACTIVE']))
                                        <form action="{{ route('user.whatsapp.conversations.resume', $thread->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="i-btn btn--sm primary">
                                                <i class="bi bi-robot"></i> {{ translate('Resume AI') }}
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $threads->links() }}
            @endif
        </div>
    </div>
@endsection