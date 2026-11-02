@extends('layouts.master')
@section('content')

<div class="gb-main-content">
    <div class="gb-section-title">
        <h3>{{translate('Merchant Profile') ?? 'Merchant Profile'}}</h3>
        <a href="{{ route('user.growth-network.discovery.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> {{translate('Back to Discovery')}}
        </a>
    </div>

    <div class="row">
        <div class="col-lg-8 mb-4">
            <div class="card gb-merchant-profile-card h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-4">
                        <div class="avatar-lg rounded-circle me-3">
                            @php
                                $logo = optional($profile->tenant->file)->where('type','logo')->first();
                                $logoUrl = $logo ? imageURL($logo,'tenant,company',true) : asset('assets/images/default/company.png');
                            @endphp
                            <img src="{{ $logoUrl }}" alt="{{ $profile->tenant->company_name }}" class="rounded-circle" width="96" height="96" />
                        </div>
                        <div>
                            <h2 class="card-title mb-1">{{ $profile->tenant->company_name }}</h2>
                            <span class="badge bg-{{ $profile->hasTrustScore() ? 'success' : 'secondary' }} fs-6">
                                {{translate('Trust Score')}}: {{ number_format($profile->scoreInPercent()) }}%
                            </span>
                            <span class="badge bg-info ms-2 fs-6">
                                {{translate('AI Score')}}: {{ number_format($profile->ai_score) }}
                            </span>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <div class="d-flex align-items-center">
                                <i class="bi bi-building fs-4 me-2 text-primary"></i>
                                <div>
                                    <div class="text-muted small">{{translate('Category')}}</div>
                                    <div class="fw-semibold">{{ $profile->store_category }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex align-items-center">
                                <i class="bi bi-geo-alt fs-4 me-2 text-primary"></i>
                                <div>
                                    <div class="text-muted small">{{translate('Location')}}</div>
                                    <div class="fw-semibold">{{ $profile->getPrimaryLocation() ?? translate('Not specified') }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex align-items-center">
                                <i class="bi bi-people fs-4 me-2 text-primary"></i>
                                <div>
                                    <div class="text-muted small">{{translate('Followers')}}</div>
                                    <div class="fw-semibold">{{ number_format($profile->followers ?? 0) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex align-items-center">
                                <i class="bi bi-currency-dollar fs-4 me-2 text-primary"></i>
                                <div>
                                    <div class="text-muted small">{{translate('Avg. Product Price')}}</div>
                                    <div class="fw-semibold">{{ number_format($profile->average_product_price ?? 0, 2) }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if($profile->industries && is_array($profile->industries) && count($profile->industries) > 0)
                    <div class="mb-4">
                        <h6 class="text-muted fw-semibold mb-2">{{translate('Industries')}}</h6>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach($profile->industries as $industry)
                            <span class="badge bg-light text-dark border">{{ $industry }}</span>
                            @endforeach
                        </div>
                    </div>
                    @endif

                    @if($profile->business_goals && is_array($profile->business_goals) && count($profile->business_goals) > 0)
                    <div class="mb-4">
                        <h6 class="text-muted fw-semibold mb-2">{{translate('Business Goals')}}</h6>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach($profile->business_goals as $goal)
                            <span class="badge bg-light text-dark border">{{ $goal }}</span>
                            @endforeach
                        </div>
                    </div>
                    @endif

                    <div class="card-footer bg-transparent border-top">
                        <a href="{{ route('user.growth-network.exchange.index') }}" class="btn btn-sm btn-primary me-2">
                            <i class="bi bi-arrow-repeat"></i> {{translate('Request Exchange')}}
                        </a>
                        <button class="btn btn-sm btn-outline-primary" onclick="toastr.info('Connect feature coming soon!', 'Info')">
                            {{translate('Connect')}}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4 mb-4">
            <div class="card gb-merchant-stats-card h-100">
                <div class="card-header">
                    <h5 class="card-title mb-0">{{translate('Profile Insights')}}</h5>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between text-center mb-4">
                        <div>
                            <div class="fs-4 fw-bold">{{ $profile->scoreInPercent() }}%</div>
                            <div class="text-muted small">{{translate('Trust Score')}}</div>
                        </div>
                        <div>
                            <div class="fs-4 fw-bold">{{ number_format($profile->ai_score) }}</div>
                            <div class="text-muted small">{{translate('AI Score')}}</div>
                        </div>
                        <div>
                            <div class="fs-4 fw-bold">{{ number_format($profile->followers ?? 0) }}</div>
                            <div class="text-muted small">{{translate('Followers')}}</div>
                        </div>
                    </div>

                    <div class="progress mb-2">
                        <div class="progress-bar bg-success" role="progressbar" style="width: {{ min(100, $profile->scoreInPercent()) }}%" aria-valuenow="{{ $profile->scoreInPercent() }}" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                    <small class="text-muted">{{translate('Profile Completeness')}}</small>
                </div>
            </div>

            <div class="card mt-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">{{translate('Collaboration History')}}</h5>
                </div>
                <div class="card-body p-3">
                    @if($profile->collaboration_history && is_array($profile->collaboration_history) && count($profile->collaboration_history) > 0)
                    <ul class="list-unstyled mb-0">
                        @foreach($profile->collaboration_history as $collab)
                        <li class="mb-2">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="text-truncate" style="max-width: 70%;">{{ Str::limit($collab['partner'] ?? 'Partner', 30) }}</span>
                                <span class="badge bg-success">{{ $collab['status'] ?? translate('Completed') }}</span>
                            </div>
                        </li>
                        @endforeach
                    </ul>
                    @else
                    <div class="text-muted text-center py-3">{{translate('No collaboration history yet')}}</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

@endsection
