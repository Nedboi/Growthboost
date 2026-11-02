@extends('layouts.master')
@section('content')
    <div class="i-card-md">
        <div class="card-header">
            <h4 class="card-title">{{ translate(Arr::get($meta_data, 'title')) }}</h4>
        </div>
        <div class="card-body">
            <p class="text-muted">
                {{ translate('Connect your TikTok account to import your public videos into the GrowthBoost Social Media Library. Tokens are stored encrypted and refresh automatically.') }}
            </p>
            <ul class="list-group mb-3">
                <li class="list-group-item">{{ translate('Public TikTok videos with cover images, captions and engagement stats') }}</li>
                <li class="list-group-item">{{ translate('Incremental sync — only new videos after the first import') }}</li>
                <li class="list-group-item">{{ translate('Duplicates are skipped automatically') }}</li>
            </ul>
            <a href="{{ route('user.social.tiktok.connect') }}" class="i-btn primary btn--md capsuled">
                <i class="bi bi-tiktok"></i>
                {{ translate('Connect with TikTok') }}
            </a>
            <a href="{{ route('user.social.account.list', ['platform' => 'tiktok']) }}" class="i-btn btn--md ripple-dark">
                {{ translate('Back to accounts') }}
            </a>
        </div>
    </div>
@endsection