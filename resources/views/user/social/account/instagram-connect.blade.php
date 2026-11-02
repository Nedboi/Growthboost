@extends('layouts.master')
@section('content')
    <div class="i-card-md">
        <div class="card-header">
            <h4 class="card-title">{{ translate(Arr::get($meta_data, 'title')) }}</h4>
        </div>
        <div class="card-body">
            <p class="text-muted">
                {{ translate('Connect your Instagram professional account to import your authorized media into the GrowthBoost Social Media Library. Tokens are stored encrypted and refresh automatically.') }}
            </p>
            <ul class="list-group mb-3">
                <li class="list-group-item">{{ translate('Images, videos, Reels and carousels where officially available') }}</li>
                <li class="list-group-item">{{ translate('Incremental sync — only new posts after the first import') }}</li>
                <li class="list-group-item">{{ translate('Duplicates are skipped automatically') }}</li>
            </ul>
            <a href="{{ route('user.social.instagram.connect') }}" class="i-btn primary btn--md capsuled">
                <i class="bi bi-instagram"></i>
                {{ translate('Connect with Instagram') }}
            </a>
            <a href="{{ route('user.social.account.list', ['platform' => 'instagram']) }}" class="i-btn btn--md ripple-dark">
                {{ translate('Back to accounts') }}
            </a>
        </div>
    </div>
@endsection
