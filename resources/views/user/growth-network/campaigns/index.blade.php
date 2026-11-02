@extends('layouts.master')
@section('content')

<div class="gb-main-content">
    <div class="gb-section-title">
        <h3>{{translate('Campaigns') ?? 'Campaigns'}}</h3>
        <a href="#" class="btn btn-sm btn-primary ms-auto" onclick="toastr.info('Create campaign feature coming soon!', 'Info')">
            <i class="bi bi-plus"></i> {{translate('Create Campaign') ?? 'Create Campaign'}}
        </a>
    </div>

    <div class="row">
        @foreach($campaigns as $campaign)
        <div class="col-lg-6 col-md-6 mb-4">
            <div class="card gb-campaign-card h-100">
                <div class="card-header">
                    <span class="badge bg-{{ $campaign->campaign_status === 'running' ? 'success' : ($campaign->campaign_status === 'funding' ? 'warning' : 'primary') }}">
                        {{ $campaign->campaign_status }}
                    </span>
                </div>
                <div class="card-body">
                    <h5 class="card-title">{{ Str::limit($campaign->title, 50) }}</h5>
                    <p class="card-text text-muted">{{ Str::limit($campaign->description ?? '', 80) }}</p>
                    <div class="gb-campaign-meta mb-3">
                        <span class="me-2">
                            <i class="bi bi-currency-dollar"></i> {{ number_format($campaign->budget_per_business) }}/{{ $campaign->minimum_businesses }} {{translate('biz req') ?? 'biz req'}}
                        </span>
                        <span class="text-muted">
                            <i class="bi bi-people"></i> {{ $campaign->members()->count() }}/{{ $campaign->maximum_businesses }}
                        </span>
                    </div>
                    <div class="progress" style="height: 6px;">
                        <div class="progress-bar" role="progressbar" style="width: {{ min(100, $campaign->getFundingProgress()) }}%"></div>
                    </div>
                    <small class="text-muted">{{ number_format($campaign->getFundingProgress()) }}% {{translate('funded') ?? 'funded'}}</small>
                </div>
                <div class="card-footer">
                    <button class="btn btn-sm btn-outline-primary w-100" onclick="toastr.info('Join Campaign feature coming soon!', 'Info')">
                        {{ translate('Join Campaign') . ' ' }}
                    </button>
                </div>
            </div>
        </div>
        @endforeach
    </div>

    @if($campaigns->hasPages())
    <nav aria-label="{{translate('Page navigation')}}">
        <ul class="pagination justify-content-center">
            @if ($campaigns->onFirstPage())
                <li class="disabled"><span>&laquo;</span></li>
            @else
                <li><a class="page-link" href="{{ $campaigns->previousPageUrl() }}">&laquo;</a></li>
            @endif

            @foreach ($campaigns->getUrlWindows() as $window)
                @if ($window['type'] == 'ACTIVE')
                    @foreach ($window['items'] as $item)
                        @if ($item['type'] == 'Page')
                            @if ($item['page'] == $campaigns->currentPage())
                                <li class="active"><span>{{ $item['page'] }}</span></li>
                            @else
                                <li><a class="page-link" href="{{ $item['url'] }}">{{ $item['page'] }}</a></li>
                            @endif
                        @elseif ($item['type'] == 'ELEMS')
                            <li class="disabled"><span>&hellip;</span></li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($campaigns->isLastPage())
                <li class="disabled"><span>&raquo;</span></li>
            @else
                <li><a class="page-link" href="{{ $campaigns->nextPageUrl() }}">&raquo;</a></li>
            @endif
        </ul>
    </nav>
    @endif
</div>

@endsection