<div class="gb-growth-network-section">
    <div class="gb-section-header d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="gb-section-title mb-1">{{translate('Growth Network') ?? 'Growth Network'}}</h3>
            <p class="gb-section-subtitle mb-0 text-muted">{{translate('Connect. Collaborate. Grow Together.') ?? 'Connect. Collaborate. Grow Together.'}}</p>
        </div>
        <button class="gb-btn gb-btn-outline gb-btn-sm" onclick="window.location.href='{{ route('user.growth-network.index') }}'">
            {{translate('View All') ?? 'View All'}}
            <i class="bi bi-arrow-right ms-1"></i>
        </button>
    </div>

    <div class="gb-growth-network-scroll">
        @php
        $growthData = $data['growthNetwork'] ?? [];
        $suggestedPartners = $growthData['suggestedPartners'] ?? collect();
        $podItem = $growthData['partnerPods']->first() ?? null;
        $campaignItem = $growthData['activeCampaigns']->first() ?? null;
        $exchangeItem = $growthData['growthExchanges']->first() ?? null;
        $trendingItem = $growthData['trendingMerchants']->first() ?? null;
        $tenantId = auth_user('web')->tenant_id;
        @endphp

        @if($suggestedPartners->isNotEmpty())
            @foreach($suggestedPartners->take(1) as $partner)
            @php
            $partnerTenant = \App\Models\Tenant::find(
                $partner->tenant_one->id === $tenantId 
                    ? $partner->tenant_two->id 
                    : $partner->tenant_one->id
            );
            @endphp
            <div class="gb-growth-card gb-partner-card">
                <div class="gb-growth-card-body">
                    <div class="gb-growth-badge">
                        <span class="gb-badge-icon">🔥</span>
                        <span class="gb-badge-text">{{translate('AI Suggested Partner') ?? 'AI Suggested Partner'}}</span>
                    </div>
                    <div class="gb-partner-info">
                        <img src="{{ $partnerTenant->logo_path ?? asset('assets/images/default/default.jpg') }}" 
                             alt="{{ $partnerTenant->company_name ?? '' }}" class="gb-partner-logo">
                        <div class="gb-partner-details">
                            @if($partnerTenant)
                            <h5 class="gb-partner-name">{{ $partnerTenant->company_name }}</h5>
                            <p class="gb-partner-industry text-muted">{{ $partner->matching_factors['industry'] ?? translate('Industry') ?? 'Industry' }}</p>
                            <div class="gb-match-score">
                                <span class="gb-score-label">{{translate('Match Score') ?? 'Match Score'}}:</span>
                                <span class="gb-score-value fw-bold">{{ number_format($partner->match_score) }}%</span>
                            </div>
                            @endif
                        </div>
                    </div>
                    <button class="gb-btn gb-btn-sm gb-btn-primary w-100" 
                            onclick="window.location.href='{{ route('user.growth-network.discovery.show', $partnerTenant->id) }}'">
                        {{translate('Connect') ?? 'Connect'}}
                    </button>
                </div>
            </div>
            @endforeach
        @endif

        @if($podItem)
        <div class="gb-growth-card gb-pod-card">
            <div class="gb-growth-card-body">
                <div class="gb-growth-badge">
                    <span class="gb-badge-icon">🌍</span>
                    <span class="gb-badge-text">{{translate('Growth Pod') ?? 'Growth Pod'}}</span>
                </div>
                <div class="gb-pod-info">
                    <h5 class="gb-pod-name">{{ $podItem->name }}</h5>
                    <p class="gb-pod-desc text-muted">{{ Str::limit($podItem->description ?? '', 60) }}</p>
                    <div class="gb-pod-meta">
                        <span class="gb-member-count">
                            <i class="bi bi-people"></i> {{ number_format($podItem->member_count) }} {{translate('Members') ?? 'Members'}}
                        </span>
                    </div>
                </div>
                <button class="gb-btn gb-btn-sm gb-btn-outline w-100" 
                        onclick="window.location.href='{{ route('user.growth-network.pods.show', $podItem->id) }}'">
                    {{translate('Join') ?? 'Join'}}
                </button>
            </div>
        </div>
        @endif

        @if($campaignItem)
        <div class="gb-growth-card gb-campaign-card">
            <div class="gb-growth-card-body">
                <div class="gb-growth-badge">
                    <span class="gb-badge-icon">🤝</span>
                    <span class="gb-badge-text">{{translate('Joint Campaign') ?? 'Joint Campaign'}}</span>
                </div>
                <div class="gb-campaign-info">
                    <h5 class="gb-campaign-name">{{ Str::limit($campaignItem->title, 50) }}</h5>
                    <p class="gb-campaign-desc text-muted">{{ Str::limit($campaignItem->description ?? '', 60) }}</p>
                    <div class="gb-campaign-meta">
                        <span class="gb-budget">
                            <i class="bi bi-currency-dollar"></i> {{ number_format($campaignItem->budget_per_business) }}/biz
                        </span>
                        <span class="gb-members ms-2">
                            <i class="bi bi-people"></i> {{ $campaignItem->members()->count() }}/{{ $campaignItem->minimum_businesses }}
                        </span>
                    </div>
                </div>
                <button class="gb-btn gb-btn-sm gb-btn-outline w-100"
                        onclick="window.location.href='{{ route('user.growth-network.campaigns.index') }}'">
                    {{translate('Join Campaign') ?? 'Join Campaign'}}
                </button>
            </div>
        </div>
        @endif

        @if($exchangeItem)
        <div class="gb-growth-card gb-exchange-card">
            <div class="gb-growth-card-body">
                <div class="gb-growth-badge">
                    <span class="gb-badge-icon">🚀</span>
                    <span class="gb-badge-text">{{translate('Growth Exchange') ?? 'Growth Exchange'}}</span>
                </div>
                <div class="gb-exchange-info">
                    <h5 class="gb-exchange-name">
                        @php
                        $otherTenant = \App\Models\Tenant::find(
                            $exchangeItem->tenant_one->id === $tenantId 
                                ? $exchangeItem->tenant_two->id 
                                : $exchangeItem->tenant_one->id
                        );
                        @endphp
                        @if($otherTenant)
                        {{ $otherTenant->company_name }}
                        @else
                        {{ $exchangeItem->message ?? translate('Cross-promotion opportunity') }}
                        @endif
                    </h5>
                    <p class="gb-exchange-desc text-muted">{{ Str::limit($exchangeItem->message ?? translate('Cross-promotion opportunity'), 60) }}</p>
                </div>
                <button class="gb-btn gb-btn-sm gb-btn-primary w-100" 
                        onclick="window.location.href='{{ route('user.growth-network.exchange.index') }}'">
                    {{translate('Explore') ?? 'Explore'}}
                </button>
            </div>
        </div>
        @endif

        @if($trendingItem)
        <div class="gb-growth-card gb-trending-card">
            <div class="gb-growth-card-body">
                <div class="gb-growth-badge">
                    <span class="gb-badge-icon">⭐</span>
                    <span class="gb-badge-text">{{translate('Trending Merchant') ?? 'Trending Merchant'}}</span>
                </div>
                <div class="gb-trending-info">
                    <img src="{{ $trendingItem->tenant->logo_path ?? asset('assets/images/default/default.jpg') }}" 
                         alt="{{ $trendingItem->tenant->company_name ?? '' }}" class="gb-trending-logo">
                    <div class="gb-trending-details">
                        @if($trendingItem->tenant)
                        <h5 class="gb-trending-name">{{ $trendingItem->tenant->company_name }}</h5>
                        @endif
                        <p class="gb-trending-followers text-muted">
                            <i class="bi bi-people"></i> {{ number_format($trendingItem->followers ?? 0) }} {{translate('Followers') ?? 'Followers'}}
                        </p>
                        <p class="gb-trending-product text-muted">{{ $trendingItem->store_category ?? translate('Top Product') ?? 'Top Product' }}</p>
                    </div>
                </div>
                <button class="gb-btn gb-btn-sm gb-btn-outline w-100"
                        onclick="window.location.href='{{ route('user.growth-network.discovery.index') }}'">
                    {{translate('Follow') ?? 'Follow'}}
                </button>
            </div>
        </div>
        @endif
    </div>
</div>

<style>
.gb-growth-network-section {
    margin-bottom: 2rem;
}

.gb-section-title {
    font-size: 1.5rem;
    font-weight: 600;
    color: var(--color-text-primary);
}

.gb-section-subtitle {
    font-size: 0.9rem;
    opacity: 0.7;
}

.gb-growth-network-scroll {
    display: flex;
    gap: 1.5rem;
    padding: 0.5rem 0;
    overflow-x: auto;
    scrollbar-width: thin;
    scrollbar-color: var(--color-border) transparent;
}

.gb-growth-network-scroll::-webkit-scrollbar {
    height: 6px;
}

.gb-growth-network-scroll::-webkit-scrollbar-track {
    background: transparent;
}

.gb-growth-network-scroll::-webkit-scrollbar-thumb {
    background: var(--color-border);
    border-radius: 3px;
}

.gb-growth-card {
    background: #fff;
    border-radius: 16px;
    padding: 1.5rem;
    min-width: 280px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    transition: all 0.2s ease;
    border: 1px solid var(--color-border-light);
}

.gb-growth-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
}

.gb-growth-card-body {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.gb-growth-badge {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 0.5rem;
}

.gb-badge-icon {
    font-size: 1.2rem;
}

.gb-badge-text {
    font-size: 0.85rem;
    font-weight: 600;
    color: var(--color-text-secondary);
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.gb-partner-info,
.gb-pod-info,
.gb-campaign-info,
.gb-exchange-info,
.gb-trending-info {
    display: flex;
    align-items: center;
    gap: 1rem;
}

.gb-partner-logo,
.gb-trending-logo {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    object-fit: cover;
}

.gb-partner-details,
.gb-trending-details {
    flex: 1;
}

.gb-pod-meta,
.gb-campaign-meta {
    display: flex;
    gap: 1rem;
    font-size: 0.85rem;
}

.gb-match-score,
.gb-score-value {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.gb-score-value {
    color: var(--color-success);
}

.gb-member-count,
.gb-budget,
.gb-members {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    color: var(--color-text-secondary);
}

.gb-followers,
.gb-top-product {
    font-size: 0.8rem;
}

.gb-growth-card .gb-btn {
    flex-shrink: 0;
}
</style>