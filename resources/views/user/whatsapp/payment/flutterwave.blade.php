@extends('layouts.master')
@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-xl-6 col-lg-8 col-md-10">
            <div class="i-card-md">
                <div class="card-header">
                    <h4 class="card-title">{{ translate('Pay with Flutterwave') }}</h4>
                    <p class="text-muted">{{ translate('Complete your WhatsApp Business subscription payment via Flutterwave.') }}</p>
                </div>
                <div class="card-body">
                    
                    @if(session('success'))
                        <div class="alert alert-success">{{ session('success') }}</div>
                    @endif
                    @if(session('error'))
                        <div class="alert alert-danger">{{ session('error') }}</div>
                    @endif

                    <form action="{{ route('user.whatsapp.payment.callback', ['trxCode' => $depositLog->trx_code]) }}" method="POST" id="flutterwaveForm">
                        @csrf
                        
                        <input type="hidden" name="trx_code" value="{{ $depositLog->trx_code }}">
                        <input type="hidden" name="amount" value="{{ $depositLog->amount }}">
                        <input type="hidden" name="email" value="{{ $this->user->email }}">
                        <input type="hidden" name="phone_number" value="{{ $this->user->phone ?? '' }}">
                        <input type="hidden" name="customer_name" value="{{ $this->user->name }}">

                        <div class="row mb-4">
                            <div class="col-md-6">
                                <div class="form-inner">
                                    <label for="customer_name">{{ translate('Full Name') }}</label>
                                    <input type="text" name="customer_name" class="form-control" value="{{ $this->user->name }}" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-inner">
                                    <label for="customer_email">{{ translate('Email Address') }}</label>
                                    <input type="email" name="customer_email" class="form-control" value="{{ $this->user->email }}" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-inner">
                                    <label for="customer_phone">{{ translate('Phone Number') }}</label>
                                    <input type="tel" name="customer_phone" class="form-control" value="{{ $this->user->phone }}" required>
                                </div>
                            </div>
                        </div>

                        <div class="form-inner mb-4">
                            <label class="form-label">{{ translate('Amount') }}</label>
                            <div class="input-group">
                                <span class="input-group-text">{{ optional($depositLog->currency)->code ?? '$' }}</span>
                                <input type="number" name="amount" class="form-control" value="{{ $depositLog->amount }}" readonly>
                            </div>
                        </div>

                        <div class="text-center mt-4">
                            <button type="submit" class="i-btn btn--primary btn--lg" id="flutterwaveBtn">
                                <i class="las la-credit-card me-1"></i> {{ translate('Pay with Flutterwave') }}
                            </button>
                        </div>

                        <div class="alert alert-info mt-4">
                            <i class="las la-info-circle me-2"></i>
                            {{ translate('You will be redirected to Flutterwave to complete your payment. Once payment is successful, your WhatsApp Business connection will be activated for 1 year.') }}
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>