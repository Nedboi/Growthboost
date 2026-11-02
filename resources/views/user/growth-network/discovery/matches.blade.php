@extends('layouts.master')
@section('content')

<div class="gb-main-content">
    <div class="gb-section-title">
        <h3>{{translate('AI Recommended Matches') ?? 'AI Recommended Matches'}}</h3>
    </div>

    <div class="row">
        @foreach($matches as $match)
        <div class="col-lg-6 col-md-6 mb-4">
            <div class="card h-100">
                <div class="card-body d-flex">
                    <div class="gb-match-badge flex-shrink-0">
                        <span class="badge bg-primary">{{ $match->score }}%</span>
                    </div>
                    <div class="ms-3 flex-grow-1">
                        <h6 class="mb-1">{{ $match->tenant->company_name }}</h6>
                        <p class="text-muted small mb-2">{{ $match->category ?? translate('Business') ?? 'Business' }}</p>
                        <div class="d-flex gap-3 text-muted small">
                            <span><i class="bi bi-person"></i> {{ number_format($match->followers) }} {{ translate('Followers') . ' ' }}</span>
                            <span><i class="bi bi-star"></i> {{ number_format($match->trust) }} {{ translate('Trust') . ' ' }}</span>
                        </div>
                    </div>
                    <button class="btn btn-sm btn-outline-primary" onclick="toastr.info('Connect feature coming soon!', 'Info')">
                        {{ translate('Connect') . ' ' }}
                    </button>
                </div>
            </div>
        </div>
        @endforeach
    </div>
</div>

@endsection