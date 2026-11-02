@extends('layouts.master')
@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-xl-6 col-lg-8 col-md-10">
            <div class="i-card-md">
                <div class="card-header">
                    <h4 class="card-title">{{ translate('Connect WhatsApp - Choose Payment Method') }}</h4>
                    <p class="text-muted">{{ translate('Choose a payment method and select a WhatsApp subscription package.') }}</p>
                </div>
                <div class="card-body">
                    
                    @if(session('success'))
                        <div class="alert alert-success">{{ session('success') }}</div>
                    @endif
                    @if(session('error'))
                        <div class="alert alert-danger">{{ session('error') }}</div>
                    @endif

                    <form action="{{ route('user.whatsapp.payment.process') }}" method="POST">
                        @csrf

                        <div class="row">
                            <div class="col-12 mb-4">
                                <h6 class="text-muted fw-bold">{{ translate('Select Payment Method') }}</h6>
                                @foreach($methods as $method)
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="radio" name="method_id" id="method_{{ $method->id }}" value="{{ $method->id }}" required>
                                    <label class="form-check-label" for="method_{{ $method->id }}">
                                        {{ $method->name }}
                                        @if($method->currency)
                                            <small class="text-muted">({{ $method->currency->code }})</small>
                                        @endif
                                        @if($method->percentage_charge > 0)
                                            <small class="text-info"> (+{{ $method->percentage_charge }}%)</small>
                                        @endif
                                    </label>
                                </div>
                                @endforeach
                            </div>

                            <div class="col-12 mb-4">
                                <h6 class="text-muted fw-bold">{{ translate('Select WhatsApp Package') }}</h6>
                                @foreach($packages as $package)
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="radio" name="package_id" id="package_{{ $package->id }}" value="{{ $package->id }}" required>
                                    <label class="form-check-label" for="package_{{ $package->id }}">
                                        {{ $package->title }}
                                        @if($package->discount_price > 0 && $package->discount_price < $package->price)
                                            <span class="badge bg-success text-white">@{{ $package->discount_price }}</span>
                                        @endif
                                        @if($duration = optional($package)->duration)
                                            <small class="text-muted">
                                                @if($duration === -1)
                                                    {{ translate('Unlimited') }}
                                                @elseif($duration === 1)
                                                    {{ translate('1 Month') }}
                                                @elseif($duration === 12)
                                                    {{ translate('1 Year') }}
                                                @else
                                                    {{ translate(':months Months', ['months' => $duration]) }}
                                                @endif
                                            </small>
                                        @endif
                                    </label>
                                </div>
                                @endforeach
                            </div>

                            <div class="col-12 d-grid mt-4">
                                <button type="submit" class="i-btn btn--primary">
                                    <i class="las la-payment-card me-1"></i> {{ translate('Continue to Payment') }}
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>