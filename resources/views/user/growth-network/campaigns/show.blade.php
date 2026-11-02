@extends('layouts.master')
@section('content')

<div class="gb-main-content">
    <div class="gb-section-title">
        <h3>{{ $campaign->title }}</h3>
        <a href="{{ route('user.growth-network.campaigns.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> {{translate('Back to Campaigns')}}
        </a>
    </div>

    <div class="row">
        <div class="col-lg-8 mb-4">
            <div class="card gb-campaign-detail-card h-100">
                <div class="card-header">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="badge bg-{{ $campaign->campaign_status === 'running' ? 'success' : ($campaign->campaign_status === 'funding' ? 'warning' : 'primary') }} fs-6">
                            {{ $campaign->campaign_status }}
                        </span>
                        <span class="badge bg-info fs-6">{{ $campaign->campaign_type }}</span>
                    </div>
                </div>
                <div class="card-body">
                    <p class="card-text mb-4">{{ $campaign->description }}</p>

                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <div class="d-flex align-items-center">
                                <i class="bi bi-currency-dollar fs-4 me-2 text-primary"></i>
                                <div>
                                    <div class="text-muted small">{{translate('Budget Per Business')}}</div>
                                    <div class="fw-semibold">{{ number_format($campaign->budget_per_business, 2) }} {{ $campaign->currency ?? 'USD' }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="d-flex align-items-center">
                                <i class="bi bi-people fs-4 me-2 text-primary"></i>
                                <div>
                                    <div class="text-muted small">{{translate('Minimum Businesses')}}</div>
                                    <div class="fw-semibold">{{ $campaign->minimum_businesses }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="d-flex align-items-center">
                                <i class="bi bi-people-fill fs-4 me-2 text-primary"></i>
                                <div>
                                    <div class="text-muted small">{{translate('Maximum Businesses')}}</div>
                                    <div class="fw-semibold">{{ $campaign->maximum_businesses }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">{{translate('Funding Progress')}}</span>
                            <span class="fw-semibold">{{ number_format(min(100, $campaign->getFundingProgress())) }}%</span>
                        </div>
                        <div class="progress">
                            <div class="progress-bar bg-info" role="progressbar" style="width: {{ min(100, $campaign->getFundingProgress()) }}%"></div>
                        </div>
                    </div>

                    @if($campaign->platforms && is_array($campaign->platforms) && count($campaign->platforms) > 0)
                    <div class="mb-4">
                        <h6 class="text-muted fw-semibold mb-2">{{translate('Platforms')}}</h6>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach($campaign->platforms as $platform)
                            <span class="badge bg-light text-dark border">{{ ucfirst($platform) }}</span>
                            @endforeach
                        </div>
                    </div>
                    @endif

                    <div class="card-footer bg-transparent border-top d-flex gap-2">
                        <button class="btn btn-sm btn-primary w-100" onclick="toastr.info('Join Campaign feature coming soon!', 'Info')">
                            {{translate('Join Campaign')}}
                        </button>
                        <button class="btn btn-sm btn-outline-primary w-100" onclick="toastr.info('Share Campaign feature coming soon!', 'Info')">
                            <i class="bi bi-share"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4 mb-4">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="card-title mb-0">{{translate('Members') . ' (' . $members->count() . ')'}}</h5>
                </div>
                <div class="card-body p-0">
                    @if($members->count() > 0)
                    <div class="list-group list-group-flush">
                        @foreach($members as $member)
                        <a href="#" class="list-group-item list-group-item-action p-3 d-flex align-items-center">
                            @php
                                $mProfile = optional($member->tenant)->merchantProfile;
                                $mAvatar = optional($member->tenant->file)->where('type','logo')->first();
                                $mAvatarUrl = $mAvatar ? imageURL($mAvatar,'tenant,company',true) : asset('assets/images/default/user.jpg');
                            @endphp
                            <img src="{{ $mAvatarUrl }}" alt="{{ $member->tenant->company_name }}" class="rounded-circle me-3" width="48" height="48" />
                            <div class="flex-grow-1">
                                <div class="fw-semibold">{{ $member->tenant->company_name }}</div>
                                <div class="text-muted small">{{ optional($mProfile)->store_category ?? '' }}</div>
                            </div>
                            <span class="badge bg-success">{{translate('Active')}}</span>
                        </a>
                        @endforeach
                    </div>
                    @else
                    <div class="text-muted text-center py-4">{{translate('No members yet')}}</div>
                    @endif
                </div>
            </div>

            <div class="card mt-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">{{translate('Success Criteria')}}</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted small">{{ $campaign->success_criteria ?? translate('No criteria defined') }}</p>
                </div>
            </div>
        </div>
    </div>
</div>

@endsection
