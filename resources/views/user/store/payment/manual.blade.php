@extends('layouts.master')
@section('content')

  @php
      $method = $log->method;
  @endphp

  <div class="row">
    <div class="col-xl-10 col-lg-10 mx-auto">
      <div class="i-card-md">
        <div class="card-body">
          <div class="manual-pay-card">
            <div class="manual-pay-top text-lg-center mb-4">
                <h2>{{translate('Please follow the instruction below')}}</h2>
            </div>

            <form action="{{route('store.payment.manual.store.pay')}}" method="POST" class="mt-5" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="trx_code" value="{{ $log->trx_code }}">
                <div class="row g-4">
                  <div class="col-12">
                    <div class="d-flex align-items-center justify-content-start flex-sm-nowrap flex-wrap gap-lg-4 gap-3">
                        <div class="avatar-xl profile-picture">
                            <img src='{{imageURL(@$method->file,"payment_method",true)}}' alt="{{@$method->file->name ?? $method->name.'.jpg'}}" class="rounded-50">
                        </div>
                        <div class="text-start">
                            <h4 class="fs-20">
                                {{@$method->name}}
                            </h4>
                        </div>
                    </div>
                  </div>

                  <div class="col-12">
                    <div class="p-4  bg-danger-soft">
                        <p><span class="i-badge-solid danger me-2">{{translate("note")}}  :</span>
                            {{@$method->note}}
                        </p>
                    </div>
                 </div>

                  <div class="col-12">
                      <ul class="payment-details list-group">
                          <li class="list-group-item active" aria-current="true">
                            <h5>
                              {{translate("Store Creation Payment Details")}}
                            </h5>
                          </li>

                          <li class="list-group-item">
                              <p>
                                  {{translate('You have to pay ')}}:
                              </p>
                              <h6>{{num_format($log->final_amount,$log->method->currency)}}  </h6>
                          </li>

                          <li class="list-group-item">
                              <p>
                                  {{translate('You will get ')}}:
                              </p>
                              <h6>{{translate('Website / Store Creation')}}</h6>
                          </li>
                      </ul>
                  </div>

                  <div class="col-12">
                      <div class="form-inner mb-3">
                          <label class="form-label">{{translate('Upload Payment Proof / Receipt')}}</label>
                          <input type="file" name="payment_proof" accept="image/*" class="form-control">
                          <small class="text-muted">{{translate('Screenshot or photo of your payment receipt.')}}</small>
                      </div>
                      <div class="form-inner mb-3">
                          <label class="form-label">{{translate('Optional Note')}}</label>
                          <textarea name="note" rows="3" class="form-control" placeholder="{{translate('Add any reference or note...')}}"></textarea>
                      </div>
                  </div>

                  <div class="col-12">
                    <button type="submit"
                      class="i-btn btn--primary btn--lg capsuled">
                        {{translate("Submit Payment Proof")}}
                    </button>
                  </div>
                </div>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>
@endsection
