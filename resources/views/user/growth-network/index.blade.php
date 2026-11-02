@extends('layouts.master')
@section('content')

<div class="gb-main-content">
    <div class="gb-section-title">
        <h3>{{translate('Growth Network') ?? 'Growth Network'}}</h3>
        <p class="gb-section-subtitle mb-0 text-muted">{{translate('Connect. Collaborate. Grow Together.') ?? 'Connect. Collaborate. Grow Together.'}}</p>
    </div>

    <div class="row">
        <div class="col-lg-8 mb-4">
            <h5 class="mb-3">{{translate('AI Suggested Partners') ?? 'AI Suggested Partners'}}</h5>
            @forelse($growthNetwork['suggestedPartners'] as $partner)
            @php
            $partnerTenant = \App\Models\Tenant::find(
                $partner->tenant_one->id === auth_user('web')->tenant_id 
                    ? $partner->tenant_two->id 
                    : $partner->tenant_one->id
            );
            @endphp
            <div class="card mb-3">
                <div class="card-body d-flex">
                    <div class="flex-shrink-0">
                        <span class="badge bg-primary">🔥 {{translate('AI Suggested Partner') ?? 'AI Suggested Partner'}}</span>
                    </div>
                    <div class="ms-3 flex-grow-1">
                        <h5 class="mb-1">{{ $partnerTenant->company_name }}</h5>
                        <p class="text-muted mb-1">{{ $partner->matching_factors['industry'] ?? translate('Industry') ?? 'Industry' }}</p>
                        <div class="d-flex align-items-center gap-3">
                            <span class="text-muted"><i class="bi bi-currency-dollar"></i> Match Score: {{ number_format($partner->match_score) }}%</span>
                        </div>
                    </div>
                    <button class="btn btn-sm btn-primary" onclick="toastr.info('Connect feature coming soon!', 'Info')">
                        {{translate('Connect') ?? 'Connect'}}
                    </button>
                </div>
            </div>
            @empty
            <p class="text-muted">{{translate('No suggested partners at the moment.') ?? 'No suggested partners at the moment.'}}</p>
            @endforelse
        </div>

        <div class="col-lg-4 mb-4">
            <h5 class="mb-3">{{translate('Trending Merchants') ?? 'Trending Merchants'}}</h5>
            @forelse($growthNetwork['trendingMerchants'] as $merchant)
            <div class="card mb-3">
                <div class="card-body d-flex">
                    <div class="flex-shrink-0">
                        <span class="badge bg-warning">⭐</span>
                    </div>
                    <div class="ms-3 flex-grow-1">
                        <h6 class="mb-1">{{ $merchant->tenant->company_name }}</h6>
                        <p class="text-muted mb-1">
                            <i class="bi bi-people"></i> {{ number_format($merchant->followers ?? 0) }} {{translate('Followers') ?? 'Followers'}}
                        </p>
                    </div>
                    <button class="btn btn-sm btn-outline-light" onclick="toastr.info('Follow feature coming soon!', 'Info')">
                        {{translate('Follow') ?? 'Follow'}}
                    </button>
                </div>
            </div>
            @empty
            <p class="text-muted">{{translate('No trending merchants at the moment.') ?? 'No trending merchants at the moment.'}}</p>
            @endforelse
        </div>
    </div>

    <div class="row">
        <div class="col-lg-4 mb-4">
            <h5 class="mb-3">🌍 {{translate('Growth Pods') ?? 'Growth Pods'}}</h5>
            @if($growthNetwork['partnerPods']->isNotEmpty())
            @foreach($growthNetwork['partnerPods'] as $pod)
            <div class="card mb-3">
                <div class="card-body">
                    <span class="badge bg-info mb-2">🌍 {{translate('Growth Pod') ?? 'Growth Pod'}}</span>
                    <h6 class="mb-2">{{ $pod->name }}</h6>
                    <p class="text-muted small">{{ Str::limit($pod->description ?? '', 50) }}</p>
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted"><i class="bi bi-people"></i> {{ number_format($pod->member_count) }} {{translate('Members') ?? 'Members'}}</small>
                        <button class="btn btn-sm btn-outline-secondary" onclick="toastr.info('Pod joining feature coming soon!', 'Info')">
                            {{translate('Join') ?? 'Join'}}
                        </button>
                    </div>
                </div>
            </div>
            @endforeach
            @else
            <p class="text-muted">{{translate('No public pods available.') ?? 'No public pods available.'}}</p>
            @endif
        </div>

        <div class="col-lg-4 mb-4">
            <h5 class="mb-3">🤝 {{translate('Joint Campaigns') ?? 'Joint Campaigns'}}</h5>
            @if($growthNetwork['activeCampaigns']->isNotEmpty())
            @foreach($growthNetwork['activeCampaigns'] as $campaign)
            <div class="card mb-3">
                <div class="card-body">
                    <span class="badge bg-success mb-2">🤝 {{translate('Joint Campaign') ?? 'Joint Campaign'}}</span>
                    <h6 class="mb-2">{{ Str::limit($campaign->title, 40) }}</h6>
                    <p class="text-muted small">{{ Str::limit($campaign->description ?? '', 40) }}</p>
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted"><i class="bi bi-currency-dollar"></i> {{ number_format($campaign->budget_per_business) }}/biz</small>
                        <span class="badge bg-light">{{ $campaign->members()->count() }}/{{ $campaign->minimum_businesses }} {{translate('Members') ?? 'Members'}}</span>
                    </div>
                </div>
            </div>
            @endforeach
            @else
            <p class="text-muted">{{translate('No active campaigns.') ?? 'No active campaigns.'}}</p>
            @endif
        </div>

        <div class="col-lg-4 mb-4">
            <h5 class="mb-3">🚀 {{translate('Growth Exchange') ?? 'Growth Exchange'}}</h5>
            @if($growthNetwork['exchangeCount'] > 0)
            <div class="card">
                <div class="card-body">
                    <p class="text-muted">{{translate('You have pending exchange requests.') ?? 'You have pending exchange requests.'}}</p>
                    <button class="btn btn-sm btn-primary" onclick="toastr.info('Growth Exchange feature coming soon!', 'Info')">
                        {{translate('View Exchange') ?? 'View Exchange'}}
                    </button>
                </div>
            </div>
            @else
            <button class="btn btn-primary w-100" onclick="toastr.info('Create your first exchange request!', 'Info')">
                {{translate('Create Exchange Request') ?? 'Create Exchange Request'}}
            </button>
            @endif
        </div>
    </div>

    <div class="mb-4">
        <a href="{{ route('user.growth-network.discovery.index') }}" class="btn btn-outline-primary me-2">
            {{translate('Discover Merchants') ?? 'Discover Merchants'}}
        </a>
        <a href="{{ route('user.growth-network.pods.index') }}" class="btn btn-outline-primary me-2">
            {{translate('Browse Pods') ?? 'Browse Pods'}}
        </a>
        <a href="{{ route('user.growth-network.campaigns.index') }}" class="btn btn-outline-primary">
            {{translate('Browse Campaigns') ?? 'Browse Campaigns'}}
        </a>
    </div>
</div>

@endsection