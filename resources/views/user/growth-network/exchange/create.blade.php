@extends('layouts.master')
@section('content')

<div class="gb-main-content">
    <div class="gb-section-title">
        <h3>{{translate('Request Growth Exchange') ?? 'Request Growth Exchange'}}</h3>
        <a href="{{ route('user.growth-network.exchange.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> {{translate('Back to Exchange')}}
        </a>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-6">
            <div class="card gb-exchange-form-card">
                <div class="card-body">
                    <form action="{{ route('user.growth-network.exchange.send') }}" method="POST">
                        @csrf

                        <div class="mb-3">
                            <label class="form-label">{{translate('Select Partner Merchant')}}</label>
                            <select name="partner_tenant_id" class="form-select" required>
                                <option value="">{{translate('Choose a partner...')}}</option>
                            </select>
                            <div class="form-text">{{translate('Select a merchant to exchange audience or promotions with.')}}</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">{{translate('Message')}}</label>
                            <textarea name="message" rows="4" class="form-control" placeholder="{{translate('Introduce yourself and your exchange proposal...')}}" required></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">{{translate('Exchange Type')}}</label>
                            <select name="exchange_type" class="form-select">
                                <option value="audience_exchange">{{translate('Audience Exchange')}}</option>
                                <option value="cross_promotion">{{translate('Cross Promotion')}}</option>
                                <option value="bundle">{{translate('Bundle')}}</option>
                                <option value="affiliate">{{translate('Affiliate')}}</option>
                            </select>
                        </div>

                        <div class="d-grid gap-2 d-md-flex justify-content-md-end mt-4">
                            <a href="{{ route('user.growth-network.exchange.index') }}" class="btn btn-sm btn-outline-secondary me-2">{{translate('Cancel')}}</a>
                            <button type="submit" class="btn btn-sm btn-primary">{{translate('Send Request')}}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

@endsection
