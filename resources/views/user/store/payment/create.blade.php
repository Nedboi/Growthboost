@extends('layouts.master')

@section('content')

    @php
        $currency = session('currency') ?? base_currency();
        $currencySymbol = $currency->symbol;
        $storeAmount = (float) (config('services.store_creation.amount') ?? 10.00);
    @endphp

<div class="row">
    <div class="col-12">
      <div class="w-100 d-flex align-items-center justify-content-between gap-lg-5 gap-3 flex-md-nowrap flex-wrap mb-4">
        <div>
            <h4>{{ translate('Pay for Store Creation') }}</h4>
            <p class="text-muted">{{ translate('Complete payment to provision your website/store.') }}</p>
        </div>
        <div>
          <a href="{{ route('user.nazmart.store.index') }}" class="i-btn btn--primary-outline btn--md capsuled">
                {{ translate('My Stores') }}
            <i class="bi bi-arrow-right"></i></a>
        </div>
      </div>

      <div class="i-card-md">
        <div class="card-body">
            <form action="{{ route('store.payment.process') }}" method="post">
                @csrf

                <div class="row">
                    <!-- Store details -->
                    <div class="col-lg-8 mb-4">
                        <div class="i-card-sm">
                            <div class="card-body">
                                <h6 class="card-title mb-3">{{ translate('Store Details') }}</h6>
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label">{{ translate('Store / Business name') }} <span class="text-danger">*</span></label>
                                        <input type="text" name="store_name" class="form-control" maxlength="100" required placeholder="{{ translate('Enter store name') }}" value="{{ old('store_name') }}">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">{{ translate('Store address (subdomain)') }} <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <input type="text" name="subdomain" class="form-control" pattern="[a-z0-9](?:[a-z0-9-]*[a-z0-9])?" minlength="3" maxlength="50" required placeholder="{{ translate('subdomain') }}" value="{{ old('subdomain') }}">
                                            <span class="input-group-text">{{ '.' . parse_url(config('nazmart.base_url') ?? '', PHP_URL_HOST) }}</span>
                                        </div>
                                        <small class="text-muted">{{ translate('Lowercase letters, numbers and hyphens only.') }}</small>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">{{ translate('Theme') }}</label>
                                        <select name="theme" class="form-select">
                                            <option value="">{{ translate('Default theme') }}</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Payment method + amount -->
                    <div class="col-lg-4 ps-lg-5">
                        <div class="i-card-sm">
                            <div class="card-body">
                                <h6 class="card-title mb-3">{{ translate('Payment') }}</h6>

                                <div class="mb-3">
                                    <label class="form-label">{{ translate('Store Creation Fee') }}</label>
                                    <div class="input-group">
                                        <input type="number" name="amount" step="any" readonly class="form-control" value="{{ $storeAmount }}">
                                        <span class="input-group-text">{{ $currencySymbol }}</span>
                                    </div>
                                    <small class="text-muted">{{ translate('Payable in selected currency.') }}</small>
                                </div>

                                <h6 class="mb-3">{{ translate('Payment methods') }}</h6>
                                <div class="row row-cols-xl-4 row-cols-lg-3 row-cols-2 g-md-3 g-2">
                                    @foreach ($methods as $method)
                                        <div class="col">
                                            <label class="payment-card-item">
                                                <input {{ $loop->index == 0 ? 'checked' : '' }} name="method_id" data-method="{{ $method }}" data-img="{{ imageURL(@$method->file, 'payment_method', true) }}" value="{{ $method->id }}" class="radio store-payment-method" type="radio">
                                                <span class="image">
                                                    <img src="{{ imageURL(@$method->file, 'payment_method', true) }}" alt="{{ @$method->file->name ?? $method->name . '.jpg' }}">
                                                </span>
                                                <span class="title">{{ $method->name }}</span>
                                            </label>
                                        </div>
                                    @endforeach
                                </div>

                                @if ($methods->isEmpty())
                                    <div class="alert alert-warning">{{ translate('No payment methods configured. Please contact support.') }}</div>
                                @else
                                    <button type="submit" class="i-btn btn--lg btn--primary capsuled w-100 mt-3">
                                        {{ translate('Proceed to Pay') }}
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
      </div>
    </div>
</div>

@endsection

@push('script-push')
<script nonce="{{ csp_nonce() }}">
    (function($) {
        "use strict";

        $(document).on('click', '.store-payment-method', function() {
            var img = $(this).attr('data-img');
            var methodName = $(this).closest('.payment-card-item').find('.title').text();
            // Visual feedback only; submission uses the selected radio value.
        });
    })(jQuery);
</script>
@endpush
