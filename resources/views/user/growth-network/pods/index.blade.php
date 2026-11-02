@extends('layouts.master')
@section('content')

<div class="gb-main-content">
    <div class="gb-section-title">
        <h3>{{translate('Growth Pods') ?? 'Growth Pods'}}</h3>
        <a href="#" class="btn btn-sm btn-primary ms-auto" onclick="toastr.info('Create pod feature coming soon!', 'Info')">
            <i class="bi bi-plus"></i> {{translate('Create Pod') ?? 'Create Pod'}}
        </a>
    </div>

    <div class="row">
        @foreach($pods as $pod)
        <div class="col-lg-6 col-md-6 mb-4">
            <div class="card gb-pod-card h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="badge bg-info">{{ $pod->industry }}</span>
                        <span class="badge bg-light">{{ $pod->visibility }}</span>
                    </div>
                    <h5 class="card-title">{{ $pod->name }}</h5>
                    <p class="card-text text-muted">{{ Str::limit($pod->description ?? '', 80) }}</p>
                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <small class="text-muted">
                            <i class="bi bi-people"></i> {{ number_format($pod->member_count) }} {{ translate('Members') . ' ' }}
                        </small>
                        <button class="btn btn-sm btn-outline-primary" onclick="toastr.info('Join Pod feature coming soon!', 'Info')">
                            {{ translate('Join') . ' ' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
        @endforeach
    </div>

    @if($pods->hasPages())
    <nav aria-label="{{translate('Page navigation')}}">
        <ul class="pagination justify-content-center">
            @if ($pods->onFirstPage())
                <li class="disabled"><span>&laquo;</span></li>
            @else
                <li><a class="page-link" href="{{ $pods->previousPageUrl() }}">&laquo;</a></li>
            @endif

            @foreach ($pods->getUrlWindows() as $window)
                @if ($window['type'] == 'ACTIVE')
                    @foreach ($window['items'] as $item)
                        @if ($item['type'] == 'Page')
                            @if ($item['page'] == $pods->currentPage())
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

            @if ($pods->isLastPage())
                <li class="disabled"><span>&raquo;</span></li>
            @else
                <li><a class="page-link" href="{{ $pods->nextPageUrl() }}">&raquo;</a></li>
            @endif
        </ul>
    </nav>
    @endif
</div>

@endsection