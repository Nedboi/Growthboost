@extends('layouts.gbapp')

@section('content')
@php
    $rangeLabels = ['today' => translate('Today'), '7d' => translate('7 days'), '30d' => translate('30 days'), '90d' => translate('90 days')];
    $platformIcons = ['instagram' => 'bi-instagram', 'facebook' => 'bi-facebook', 'tiktok' => 'bi-tiktok', 'x' => 'bi-twitter-x', 'whatsapp' => 'bi-whatsapp'];
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('Analytics') }}</h1>
        <p class="gb-page-sub">{{ translate('Real performance from your channels and store') }}</p>
    </div>
</div>

{{-- Date range --}}
<div class="gb-range-row">
    @foreach ($rangeLabels as $key => $label)
        <a class="gb-tab {{ $range === $key ? 'is-active' : '' }}"
           href="{{ route('user.analytics.index', array_filter(['range' => $key, 'platform' => $platform ?: null])) }}">{{ $label }}</a>
    @endforeach
</div>

{{-- Totals --}}
<div class="gb-stat-grid">
    <div class="gb-stat-box">
        <div class="gb-sb-value">{{ number_format($totals['impressions']) }}</div>
        <div class="gb-sb-label">{{ translate('Impressions') }}</div>
    </div>
    <div class="gb-stat-box">
        <div class="gb-sb-value">{{ number_format($totals['reach']) }}</div>
        <div class="gb-sb-label">{{ translate('Reach') }}</div>
    </div>
    <div class="gb-stat-box">
        <div class="gb-sb-value">{{ $totals['engagement_rate'] !== null ? $totals['engagement_rate'].'%' : '—' }}</div>
        <div class="gb-sb-label">{{ translate('Engagement rate') }}</div>
    </div>
</div>

<div class="gb-stat-grid">
    <div class="gb-stat-box">
        <div class="gb-sb-value">{{ number_format($totals['engagements']) }}</div>
        <div class="gb-sb-label">{{ translate('Engagements') }}</div>
    </div>
    <div class="gb-stat-box">
        <div class="gb-sb-value">{{ number_format($totals['clicks']) }}</div>
        <div class="gb-sb-label">{{ translate('Clicks') }}</div>
    </div>
    <div class="gb-stat-box">
        <div class="gb-sb-value">{{ number_format($totals['posts']) }}</div>
        <div class="gb-sb-label">{{ translate('Posts tracked') }}</div>
    </div>
</div>

{{-- Revenue attribution --}}
<div class="gb-card">
    <div class="gb-section-head"><div class="gb-section-title">{{ translate('Revenue') }}</div></div>
    <div class="gb-list">
        <div class="gb-row">
            <span class="gb-row-icon gb-kpi-green"><i class="bi bi-graph-up-arrow"></i></span>
            <span class="gb-row-body">
                <span class="gb-row-title">{{ translate('Store revenue') }}</span>
                <span class="gb-row-sub">{{ translate('Last').' '.$days.' '.translate('days (paid orders)') }}</span>
            </span>
            <span class="gb-row-end gb-fw-600" style="color:var(--gb-navy)">{{ $storeRevenue ?? '—' }}</span>
        </div>
        <div class="gb-row">
            <span class="gb-row-icon gb-kpi-purple"><i class="bi bi-cart-check"></i></span>
            <span class="gb-row-body">
                <span class="gb-row-title">{{ translate('Revenue from social media') }}</span>
                <span class="gb-row-sub">
                    @if ($trackedRevenue)
                        {{ translate('Tracked conversions attributed to social links') }}
                    @else
                        {{ translate('Not tracked yet — connect conversion tracking to attribute social revenue') }}
                    @endif
                </span>
            </span>
            <span class="gb-row-end gb-fw-600" style="color:var(--gb-navy)">
                {{ $trackedRevenue ? $money($trackedRevenue['total']) : '—' }}
            </span>
        </div>
    </div>
    @if (!$trackedRevenue)
        <p class="gb-hint-text">{{ translate('Likes, reach and impressions are engagement — never counted as sales here.') }}</p>
    @endif
</div>

{{-- Platform filter --}}
<div class="gb-tabs">
    <a class="gb-tab {{ $platform === '' ? 'is-active' : '' }}"
       href="{{ route('user.analytics.index', array_filter(['range' => $range])) }}">{{ translate('All') }}</a>
    @foreach ($connected as $account)
        @php $slug = strtolower((string) ($account->platform?->slug ?? '')); @endphp
        @if ($slug)
            <a class="gb-tab {{ $platform === $slug ? 'is-active' : '' }}"
               href="{{ route('user.analytics.index', array_filter(['range' => $range, 'platform' => $slug])) }}">
                <i class="bi {{ $platformIcons[$slug] ?? 'bi-globe' }}"></i> {{ $account->platform?->name ?? ucfirst($slug) }}
            </a>
        @endif
    @endforeach
</div>

@if ($connected->isEmpty())
    <div class="gb-card">
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-plug"></i></span>
            <h5>{{ translate('No connected channels') }}</h5>
            <p>{{ translate('Connect social accounts so their performance can be tracked here.') }}</p>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.social.account.list') }}">{{ translate('Connect account') }}</a>
        </div>
    </div>
@endif

{{-- Channel performance --}}
<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title">{{ translate('Channel performance') }}</div>
        <span class="gb-hint-text">{{ $days }}d</span>
    </div>
    @if ($channels->isEmpty())
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-bar-chart"></i></span>
            <h5>{{ translate('No channel data in this range') }}</h5>
            <p>{{ translate('Published posts with analytics will show reach, engagement and clicks here.') }}</p>
            <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.content.index') }}">{{ translate('View content') }}</a>
        </div>
    @else
        <div class="gb-list">
            @foreach ($channels as $channel)
                @php $slug = strtolower((string) ($channel->platform ?? '')); @endphp
                <div class="gb-row">
                    <span class="gb-row-icon gb-kpi-blue"><i class="bi {{ $platformIcons[$slug] ?? 'bi-globe' }}"></i></span>
                    <span class="gb-row-body">
                        <span class="gb-row-title">{{ ucfirst($channel->platform ?: translate('Unknown')) }}</span>
                        <span class="gb-row-sub">
                            {{ number_format($channel->impressions) }} {{ translate('impr.') }}
                            · {{ number_format($channel->reach) }} {{ translate('reach') }}
                            · {{ number_format($channel->likes + $channel->shares + $channel->comments) }} {{ translate('eng.') }}
                            @if ($channel->clicks > 0) · {{ number_format($channel->clicks) }} {{ translate('clicks') }} @endif
                        </span>
                    </span>
                    <span class="gb-row-end">
                        <span class="gb-badge {{ $channel->engagement_rate > 3 ? 'gb-badge-green' : 'gb-badge-gray' }}">
                            {{ $channel->engagement_rate }}%
                        </span>
                    </span>
                </div>
            @endforeach
        </div>
        <p class="gb-hint-text">{{ $totals['posts'] }} {{ translate('posts with tracked analytics in this period.') }}</p>
    @endif
</div>

{{-- Top content --}}
<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title">{{ translate('Top performing content') }}</div>
        <a class="gb-section-link" href="{{ route('user.content.index') }}">{{ translate('View all') }}</a>
    </div>
    @if ($topContent->isEmpty())
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-megaphone"></i></span>
            <h5>{{ translate('No published posts yet') }}</h5>
            <p>{{ translate('Publish content to see which posts perform best.') }}</p>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.create.post') }}">{{ translate('Create Post') }}</a>
        </div>
    @else
        <div class="gb-list">
            @foreach ($topContent as $post)
                @php
                    $a = $post->postAnalytic;
                    $eng = $a ? (int) $a->likes + (int) $a->shares + (int) $a->comments : 0;
                @endphp
                <a class="gb-row" href="{{ route('user.social.post.show', $post->uid) }}">
                    <span class="gb-row-icon gb-kpi-purple"><i class="bi bi-send"></i></span>
                    <span class="gb-row-body">
                        <span class="gb-row-title">{{ \Illuminate\Support\Str::limit($post->content ?: translate('Media post'), 70) }}</span>
                        <span class="gb-row-sub">
                            {{ ucfirst($post->account?->platform?->name ?? translate('Social')) }}
                            · {{ $post->created_at->diffForHumans() }}
                        </span>
                    </span>
                    <span class="gb-row-end"><span class="gb-badge gb-badge-green">{{ $eng }} {{ translate('eng.') }}</span></span>
                </a>
            @endforeach
        </div>
    @endif
</div>

{{-- Products + campaigns --}}
<div class="gb-grid-2">
    <div class="gb-card">
        <div class="gb-section-head">
            <div class="gb-section-title">{{ translate('Top products') }}</div>
            <a class="gb-section-link" href="{{ route('user.store.index') }}">{{ translate('Store') }}</a>
        </div>
        @if ($topProducts->isEmpty())
            <p class="gb-hint-text">{{ translate('No products yet.') }}</p>
        @else
            <div class="gb-list">
                @foreach ($topProducts as $product)
                    <a class="gb-row" href="{{ route('user.store.product.show', $product->id) }}">
                        <img class="gb-row-thumb" src="{{ $product->image_url ?? get_default_img() }}" alt="" data-fallback="{{ get_default_img() }}" />
                        <span class="gb-row-body">
                            <span class="gb-row-title">{{ $product->name }}</span>
                            <span class="gb-row-sub">{{ $product->total_sold }} {{ translate('sold') }}</span>
                        </span>
                        <span class="gb-row-end">{{ $money($product->price) }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <div class="gb-card">
        <div class="gb-section-head">
            <div class="gb-section-title">{{ translate('Campaigns') }}</div>
            <a class="gb-section-link" href="{{ route('user.growth-network.campaigns.index') }}">{{ translate('View all') }}</a>
        </div>
        @if ($campaigns->isEmpty())
            <p class="gb-hint-text">{{ translate('No campaigns created yet.') }}</p>
            <a class="gb-btn gb-btn-sm" href="{{ route('user.create.campaign') }}">{{ translate('Create Campaign') }}</a>
        @else
            <div class="gb-list">
                @foreach ($campaigns as $campaign)
                    <a class="gb-row" href="{{ route('user.growth-network.campaigns.show', $campaign) }}">
                        <span class="gb-row-icon gb-kpi-amber"><i class="bi bi-megaphone"></i></span>
                        <span class="gb-row-body">
                            <span class="gb-row-title">{{ $campaign->title }}</span>
                            <span class="gb-row-sub">{{ $campaign->members_count }} {{ translate('joined') }} · {{ $campaign->created_at->diffForHumans() }}</span>
                        </span>
                        <span class="gb-row-end"><i class="bi bi-chevron-right"></i></span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</div>

@endsection

