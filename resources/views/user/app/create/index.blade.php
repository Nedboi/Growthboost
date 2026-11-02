@extends('layouts.gbapp')

@section('content')
@php
    $tiles = [
        ['url' => route('user.create.post'), 'icon' => 'bi-send-fill', 'bg' => 'var(--gb-tint-purple)', 'color' => 'var(--gb-purple)', 'label' => translate('Social Post'), 'sub' => translate('Publish or schedule across your channels')],
        ['url' => route('user.create.campaign'), 'icon' => 'bi-megaphone-fill', 'bg' => 'var(--gb-tint-amber)', 'color' => '#b54708', 'label' => translate('Campaign'), 'sub' => translate('Plan a promotion or joint campaign')],
        ['url' => route('user.create.product'), 'icon' => 'bi-box-seam-fill', 'bg' => 'var(--gb-tint-green)', 'color' => '#039874', 'label' => translate('Product'), 'sub' => translate('Add an item to your store')],
        ['url' => route('user.create.plan'), 'icon' => 'bi-calendar2-week-fill', 'bg' => 'var(--gb-tint-blue)', 'color' => '#1570ef', 'label' => translate('Content Plan'), 'sub' => translate('Build a posting schedule')],
        ['url' => route('user.create.ai'), 'icon' => 'bi-stars', 'bg' => 'var(--gb-tint-pink)', 'color' => '#dd2f6e', 'label' => translate('AI Content'), 'sub' => translate('Generate captions and copy with AI')],
        ['url' => route('user.store.index'), 'icon' => 'bi-shop', 'bg' => 'var(--gb-tint-red)', 'color' => '#b42318', 'label' => translate('Manage Store'), 'sub' => translate('Products, inventory and orders')],
    ];
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('Create') }}</h1>
        <p class="gb-page-sub">{{ translate('Start something new') }}</p>
    </div>
</div>

<div class="gb-card">
    <div class="gb-quick-grid" style="grid-template-columns:repeat(3,1fr)">
        @foreach ($tiles as $tile)
            <a class="gb-quick-tile" href="{{ $tile['url'] }}">
                <i class="bi {{ $tile['icon'] }}" style="background:{{ $tile['bg'] }};color:{{ $tile['color'] }}"></i>
                {{ $tile['label'] }}
            </a>
        @endforeach
    </div>
</div>

{{-- Workflow descriptions with direct links --}}
<div class="gb-card">
    <div class="gb-list">
        @foreach ($tiles as $tile)
            <a class="gb-row" href="{{ $tile['url'] }}">
                <span class="gb-row-icon" style="background:{{ $tile['bg'] }};color:{{ $tile['color'] }}">
                    <i class="bi {{ $tile['icon'] }}"></i>
                </span>
                <span class="gb-row-body">
                    <span class="gb-row-title">{{ $tile['label'] }}</span>
                    <span class="gb-row-sub">{{ $tile['sub'] }}</span>
                </span>
                <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
            </a>
        @endforeach
    </div>
</div>

{{-- Recent activity --}}
<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title">{{ translate('Recent posts') }}</div>
        <a class="gb-section-link" href="{{ route('user.content.index') }}">{{ translate('View all') }}</a>
    </div>
    @if ($recent->isEmpty())
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-clock-history"></i></span>
            <h5>{{ translate('Nothing created yet') }}</h5>
            <p>{{ translate('Your latest posts will appear here.') }}</p>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.create.post') }}">{{ translate('Create Post') }}</a>
        </div>
    @else
        <div class="gb-list">
            @foreach ($recent as $post)
                @php
                    $badge = match ((string) $post->status) {
                        '1' => ['gb-badge-green', translate('Published')],
                        '2' => ['gb-badge-red', translate('Failed')],
                        '3' => ['gb-badge-blue', translate('Scheduled')],
                        default => ['gb-badge-gray', translate('Queued')],
                    };
                @endphp
                <a class="gb-row" href="{{ route('user.social.post.show', $post->uid) }}">
                    <span class="gb-row-icon gb-kpi-purple"><i class="bi bi-send"></i></span>
                    <span class="gb-row-body">
                        <span class="gb-row-title">{{ \Illuminate\Support\Str::limit($post->content ?: translate('Media post'), 70) }}</span>
                        <span class="gb-row-sub">{{ $post->created_at->diffForHumans() }}</span>
                    </span>
                    <span class="gb-row-end"><span class="gb-badge {{ $badge[0] }}">{{ $badge[1] }}</span></span>
                </a>
            @endforeach
        </div>
    @endif
</div>

@endsection
