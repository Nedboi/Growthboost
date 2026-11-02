@extends('layouts.master')
@push('style-include')
    <link nonce="{{ csp_nonce() }}" href="{{asset('assets/global/css/datepicker/daterangepicker.css')}}" rel="stylesheet" type="text/css" />
@endpush
@section('content')
    <div class="i-card-md">
        <div class="card-header">
            <h4 class="card-title">{{ translate('Communities') }}</h4>
            <a href="{{ route('user.communities.create') }}" class="i-btn btn--primary btn--lg">
                <i class="bi bi-plus"></i> {{ translate('Create Community') }}
            </a>
        </div>
        <div class="card-body">
            @if($communities->count() > 0)
                <div class="row">
                    @foreach($communities as $community)
                        <div class="col-lg-4 col-md-6 mb-4">
                            <div class="i-card h-100">
                                <div class="card-body">
                                    <h5 class="card-title">
                                        <a href="{{ route('user.communities.show', $community->slug) }}" class="text-decoration-none">
                                            {{ $community->name }}
                                        </a>
                                    </h5>
                                    <p class="card-text text-muted small">
                                        {{ Str::limit($community->description, 100) }}
                                    </p>
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="badge bg-light text-dark">{{ $community->members()->count() }} {{ translate('Members') }}</span>
                                        <span class="badge {{ $community->is_public ? 'bg-success' : 'bg-secondary' }}">
                                            {{ $community->is_public ? translate('Public') : translate('Private') }}
                                        </span>
                                    </div>
                                    @if($community->requires_approval)
                                        <span class="badge bg-warning"> {{ translate('Requires Approval') }}</span>
                                    @endif
                                </div>
                                <div class="card-footer">
                                    <a href="{{ route('user.communities.show', $community->slug) }}" class="i-btn btn--sm info circle w-100">
                                        <i class="bi bi-eye"></i> {{ translate('View') }}
                                    </a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-4">
                    {{ $communities->links() }}
                </div>
            @else
                <div class="text-center py-5">
                    <i class="bi bi-people display-4 text-muted"></i>
                    <h5 class="mt-3">{{ translate('No communities yet') }}</h5>
                    <p class="text-muted">{{ translate('Join communities to share and discover social posts.') }}</p>
                    <a href="{{ route('user.communities.create') }}" class="i-btn btn--primary">
                        <i class="bi bi-plus"></i> {{ translate('Create First Community') }}
                    </a>
                </div>
            @endif
        </div>
    </div>
@endsection