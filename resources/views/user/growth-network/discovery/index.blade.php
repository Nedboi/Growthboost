@extends('layouts.master')
@section('content')

<div class="gb-main-content">
    <div class="gb-section-title">
        <h3>{{translate('Merchant Discovery') ?? 'Merchant Discovery'}}</h3>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <form action="{{ route('user.growth-network.discovery.index') }}" method="GET" class="row g-3">
                <div class="col-md-3">
                    <input type="text" name="search" class="form-control" placeholder="{{translate('Search...')}}" value="{{ request('search') }}">
                </div>
                <div class="col-md-2">
                    <input type="text" name="industry" class="form-control" placeholder="{{translate('Industry')}}" value="{{ request('industry') }}">
                </div>
                <div class="col-md-2">
                    <input type="text" name="location" class="form-control" placeholder="{{translate('Location')}}" value="{{ request('location') }}">
                </div>
                <div class="col-md-2">
                    <select name="sort" class="form-select">
                        <option value="">{{ translate('Sort By') . ' ' }}</option>
                        <option value="followers" {{ request('sort') == 'followers' ? 'selected' : '' }}>{{ translate('Followers') . ' ' }}</option>
                        <option value="trust_score" {{ request('sort') == 'trust_score' ? 'selected' : '' }}>{{ translate('Trust Score') . ' ' }}</option>
                        <option value="ai_score" {{ request('sort') == 'ai_score' ? 'selected' : '' }}>{{ translate('AI Score') . ' ' }}</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">{{ translate('Search') . ' ' }}</button>
                </div>
                <div class="col-md-1">
                    <button type="button" class="btn btn-outline-secondary w-100" onclick="toastr.info('Filters applied!', 'Info')">
                        <i class="bi bi-funnel"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="row">
        @foreach($merchants as $merchant)
        <div class="col-lg-6 col-md-6 mb-4">
            <div class="card gb-merchant-card h-100">
                <div class="card-body">
                    <div class="d-flex">
                        <div class="gb-merchant-badge">
                            <span class="badge bg-success">{{ number_format($merchant->trust_score ?? 0) }}%</span>
                        </div>
                        <div class="ms-3">
                            <h5 class="gb-merchant-name">
                                <a href="{{ route('user.growth-network.discovery.show', $merchant->id) }}">{{ $merchant->tenant->company_name }}</a>
                            </h5>
                            <p class="mb-1 text-muted">{{ $merchant->store_category }}</p>
                            <small class="text-muted">
                                <i class="bi bi-geo-alt"></i> {{ $merchant->getPrimaryLocation() ?? translate('Location') ?? 'Location' }}
                            </small>
                        </div>
                    </div>
                    <div class="gb-merchant-stats mt-3">
                        <span class="me-3">
                            <i class="bi bi-people"></i> {{ number_format($merchant->followers) }} {{ translate('Followers') . ' ' }}
                        </span>
                        <span class="me-3">
                            <i class="bi bi-star"></i> {{ translate('AI Score') . ' ' }}: {{ number_format($merchant->ai_score) }}
                        </span>
                    </div>
                    <div class="gb-merchant-actions mt-2">
                        <button class="btn btn-sm btn-outline-primary">{{ translate('View Profile') . ' ' }}</button>
                        <button class="btn btn-sm btn-outline-success" onclick="toastr.info('Suggest Match feature coming soon!', 'Info')">
                            {{ translate('Suggest Match') . ' ' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
        @endforeach
    </div>

    @if($merchants->hasPages())
    <nav aria-label="{{translate('Page navigation')}}">
        <ul class="pagination justify-content-center">
            @if ($merchants->onFirstPage())
                <li class="disabled"><span>&laquo;</span></li>
            @else
                <li><a class="page-link" href="{{ $merchants->previousPageUrl() }}">&laquo;</a></li>
            @endif

            @foreach ($merchants->getUrlWindows() as $window)
                @if ($window['type'] == 'ACTIVE')
                    @foreach ($window['items'] as $item)
                        @if ($item['type'] == 'Page')
                            @if ($item['page'] == $merchants->currentPage())
                                <li class="active"><span>{{ $item['page'] }}</span></li>
                            @else
                                <li><a class="page-link" href="{{ $item['url'] }}">{{ $item['page'] }}</a></li>
                            @endif
                        @elseif ($item['type'] == 'ELEMS')
                            <li class="disabled"><span>&hellip;</span></li>
                        @endif
                    @endforeach
                @elseif ($window['type'] == 'SHOW_MIN')
                    @foreach ($merchants->getUrlWindows() as $win)
                        @if ($win['type'] == 'SHOW_MIN')
                            @foreach ($win['items'] as $item)
                                @if ($item['type'] == 'Page')
                                    <li><a class="page-link" href="{{ $item['url'] }}">{{ $item['page'] }}</a></li>
                                @elseif ($item['type'] == 'ELEMS')
                                    <li class="disabled"><span>&hellip;</span></li>
                                @endif
                            @endforeach
                            @break
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($merchants->isLastPage())
                <li class="disabled"><span>&raquo;</span></li>
            @else
                <li><a class="page-link" href="{{ $merchants->nextPageUrl() }}">&raquo;</a></li>
            @endif
        </ul>
    </nav>
    @endif
</div>

@endsection