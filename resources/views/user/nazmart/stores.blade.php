@extends('layouts.master')

@section('content')
    <div class="i-card-md">
        <div class="card-header">
            <h4 class="card-title">{{ translate('My Stores') }}</h4>
            <a href="{{ route('user.nazmart.store.create') }}" class="i-btn btn--primary btn--lg">
                <i class="bi bi-plus"></i> {{ translate('Create Store / Website') }}
            </a>
        </div>
        <div class="card-body">
            {{-- Account connection (identity) onboarding state --}}
            @php
                $identity = $identityLink ?? null;
                $identityBadge = match ($identity?->status) {
                    'linked' => 'bg-success',
                    'failed' => 'bg-danger',
                    'provisioning' => 'bg-warning',
                    default => 'bg-secondary',
                };
                $identityLabel = match ($identity?->status) {
                    'linked' => translate('Account connected'),
                    'failed' => translate('Account connection failed'),
                    'provisioning' => translate('Account connection in progress…'),
                    'pending' => translate('Account connection pending'),
                    default => translate('Account not connected yet'),
                };
            @endphp
            <div class="alert d-flex align-items-center justify-content-between {{ ($identity?->status === 'linked') ? 'alert-success' : 'alert-secondary' }} mb-4">
                <span>
                    <span class="badge {{ $identityBadge }} me-2">{{ $identityLabel }}</span>
                    @if($identity?->status === 'failed')
                        <small class="text-muted">{{ translate('Your store actions will retry automatically at your next login.') }}</small>
                    @elseif(!$identity)
                        <small class="text-muted">{{ translate('Connecting your GrowthBoost account to Nazmart enables store creation.') }}</small>
                    @endif
                </span>
                @if(!$identity || in_array($identity?->status, ['failed', 'pending'], true))
                    <form method="POST" action="{{ route('user.nazmart.store.identity.retry') }}" class="d-inline">
                        @csrf
                        <button type="submit" class="i-btn btn--sm primary circle">{{ translate('Retry') }}</button>
                    </form>
                @endif
            </div>

            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif

            @if($stores->count() === 0)
                <div class="text-center py-5">
                    <i class="bi bi-shop fs-1 text-muted"></i>
                    <p class="text-muted mt-2">{{ translate('You have no stores yet. Create your online store to start selling.') }}</p>
                    <a href="{{ route('user.nazmart.store.create') }}" class="i-btn btn--primary btn--lg mt-2">
                        {{ translate('Create Store / Website') }}
                    </a>
                </div>
            @else
                <div class="row">
                    @foreach($stores as $store)
                        <div class="col-lg-4 col-md-6 mb-4">
                            <div class="i-card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <h5 class="card-title">{{ $store->store_name }}</h5>
                                        @php
                                            $badge = match ($store->status) {
                                                'active' => 'bg-success',
                                                'failed' => 'bg-danger',
                                                'provisioning' => 'bg-warning',
                                                'suspended' => 'bg-secondary',
                                                default => 'bg-info',
                                            };
                                        @endphp
                                        <span class="badge {{ $badge }}">{{ ucfirst(str_replace('_', ' ', $store->status)) }}</span>
                                    </div>

                                    @if($store->storefront_url)
                                        <p class="card-text text-muted small mb-1">
                                            <i class="bi bi-link-45deg"></i>
                                            <a href="{{ route('user.nazmart.store.storefront', $store->uid) }}" target="_blank" rel="noopener">{{ $store->storefront_url }}</a>
                                        </p>
                                    @endif
                                    @if($store->theme)
                                        <p class="card-text text-muted small mb-1">
                                            <i class="bi bi-palette"></i> {{ translate('Theme') }}: {{ $store->theme }}
                                        </p>
                                    @endif
                                    @if($store->last_error)
                                        <div class="mt-2 p-2 bg-light rounded">
                                            <small class="text-danger">{{ translate('Last error') }}: {{ $store->last_error }}</small>
                                        </div>
                                    @endif
                                    @if($store->last_sync_at)
                                        <p class="card-text text-muted small mt-2">
                                            <i class="bi bi-clock"></i> {{ translate('Last sync') }}: {{ $store->last_sync_at->diffForHumans() }}
                                        </p>
                                    @endif
                                </div>
                                <div class="card-footer">
                                    <div class="d-flex gap-2 flex-wrap">
                                        <a href="{{ route('user.nazmart.store.show', $store->uid) }}" class="i-btn btn--sm primary circle">{{ translate('Dashboard') }}</a>
                                        @if($store->storefront_url)
                                            <a href="{{ route('user.nazmart.store.storefront', $store->uid) }}" target="_blank" rel="noopener" class="i-btn btn--sm info circle">{{ translate('Open Store') }}</a>
                                        @endif
                                        @if($store->isActive())
                                            <a href="{{ route('user.nazmart.store.open', $store->uid) }}" class="i-btn btn--sm success circle">{{ translate('Manage') }}</a>
                                        @endif
                                        @if($store->status === 'failed')
                                            <form method="POST" action="{{ route('user.nazmart.store.retry', $store->uid) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="i-btn btn--sm warning circle">{{ translate('Retry') }}</button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@endsection
