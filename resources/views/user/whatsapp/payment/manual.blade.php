@extends('layouts.master')
@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-xl-6 col-lg-8 col-md-10">
            <div class="i-card-md">
                <div class="card-header">
                    <h4 class="card-title">{{ translate('Manual Payment') }}</h4>
                    <p class="text-muted">{{ translate('Make a manual payment via bank transfer and upload proof.') }}</p>
                </div>
                <div class="card-body">
                    
                    @if(session('success'))
                        <div class="alert alert-success">{{ session('success') }}</div>
                    @endif
                    @if(session('error'))
                        <div class="alert alert-danger">{{ session('error') }}</div>
                    @endif

                    <form action="{{ route('user.store.payment.manual.store') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        
                        <input type="hidden" name="payment_id" value="{{ $depositLog->uid }}">

                        <div class="row mb-4">
                            <div class="col-md-6">
                                <div class="form-inner">
                                    <label for="bank_name">{{ translate('Bank Name') }}</label>
                                    <input type="text" name="bank_name" class="form-control" placeholder="{{ translate('Enter bank name') }}" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-inner">
                                    <label for="account_name">{{ translate('Account Name') }}</label>
                                    <input type="text" name="account_name" class="form-control" placeholder="{{ translate('Enter account name') }}" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-inner">
                                    <label for="account_number">{{ translate('Account Number') }}</label>
                                    <input type="text" name="account_number" class="form-control" placeholder="{{ translate('Enter account number') }}" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-inner">
                                    <label for="transaction_date">{{ translate('Transaction Date') }}</label>
                                    <input type="date" name="transaction_date" class="form-control" value="{{ now()->format('Y-m-d') }}" required>
                                </div>
                            </div>
                        </div>

                        <div class="form-inner mb-4">
                            <label for="amount">{{ translate('Amount') }}</label>
                            <div class="input-group">
                                <span class="input-group-text">{{ optional($depositLog->currency)->code ?? '$' }}</span>
                                <input type="number" name="amount" class="form-control" value="{{ $depositLog->amount }}" readonly>
                            </div>
                        </div>

                        <div class="form-inner mb-4">
                            <label for="payment_proof">{{ translate('Upload Payment Proof') }}</label>
                            <input type="file" name="payment_proof" class="form-control" accept="image/*,application/pdf" required>
                            <small class="text-muted">{{ translate('Upload screenshot or receipt of your payment') }}</small>
                        </div>

                        <div class="form-inner mb-4">
                            <label for="note">{{ translate('Note') }}</label>
                            <textarea name="note" class="form-control" rows="3" placeholder="{{ translate('Optional note') }}"></textarea>
                        </div>

                        <div class="text-center mt-4">
                            <button type="submit" class="i-btn btn--primary btn--lg">
                                <i class="las la-upload me-1"></i> {{ translate('Submit Payment Proof') }}
                            </button>
                        </div>

                        <div class="alert alert-warning mt-4">
                            <i class="las la-exclamation-triangle me-2"></i>
                            {{ translate('Your WhatsApp connection will be activated once your payment is verified by an administrator.') }}
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>