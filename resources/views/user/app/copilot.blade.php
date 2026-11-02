@extends('layouts.gbapp')

@section('content')
<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('AI Growth Copilot') }}</h1>
        <p class="gb-page-sub">{{ translate('Recommendations from your own business data') }}</p>
    </div>
</div>

{{-- Conversation --}}
<div class="gb-card">
    <div class="gb-section-head"><div class="gb-section-title">{{ translate('Ask me anything') }}</div></div>
    <div class="gb-copilot-thread" id="gbCopilotThread">
        <div class="gb-copilot-bubble">
            {{ translate('Ask about products, stock, content or growth — answers are generated from your store and marketing data by the configured AI service.') }}
        </div>
    </div>
    <form class="gb-chat-bar" id="gbCopilotForm" action="{{ route('user.ai.assistant.ask') }}" method="post">
        @csrf
        <textarea rows="1" data-autogrow maxlength="500"
                  placeholder="{{ translate('e.g. Which products should I promote this week?') }}"
                  aria-label="{{ translate('Your question') }}"></textarea>
        <button class="gb-chat-send" type="submit" aria-label="{{ translate('Send') }}"><i class="bi bi-send"></i></button>
    </form>
    <p class="gb-hint-text">{{ translate('If the AI provider is unavailable your message stays in the box so you can retry.') }}</p>
</div>

{{-- Recommendations --}}
@if (empty($cards))
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-robot"></i></span>
            <h5>{{ translate('No recommendations yet') }}</h5>
            <p>{{ translate('Once you have orders, products or published content, tailored recommendations appear here.') }}</p>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.store.product.create') }}">{{ translate('Add Product') }}</a>
        </div>
    </div>
@else
    @foreach ($cards as $card)
        @php
            $tint = match ($card['kind'] ?? '') {
                'warning'       => 'is-warning',
                'insight'       => 'is-success',
                default         => '',
            };
            $priorityBadge = match ($card['priority'] ?? 'medium') {
                'high', 'urgent' => 'gb-badge-red',
                'low'            => 'gb-badge-gray',
                default          => 'gb-badge-purple',
            };
        @endphp
        <div class="gb-card gb-rec-card {{ $tint }}">
            <div class="gb-media-meta" style="margin-bottom:7px">
                <span class="gb-badge {{ $priorityBadge }}">{{ ucfirst($card['priority'] ?? 'medium') }}</span>
                <span class="gb-badge gb-badge-gray">{{ ucfirst($card['kind'] ?? translate('tip')) }}</span>
            </div>
            <h5 class="gb-rec-title">{{ $card['title'] }}</h5>
            <p class="gb-rec-text">{{ $card['text'] }}</p>
            @if (!empty($card['evidence']))
                <div class="gb-rec-evidence"><i class="bi bi-quote"></i> {{ $card['evidence'] }}</div>
            @endif
            @if (!empty($card['action']['url']))
                <div class="gb-rec-actions" style="margin-top:10px">
                    <a class="gb-btn gb-btn-sm" href="{{ $card['action']['url'] }}">
                        <i class="bi bi-box-arrow-in-right"></i> {{ $card['action']['label'] }}
                    </a>
                </div>
            @endif
        </div>
    @endforeach
@endif

@endsection
