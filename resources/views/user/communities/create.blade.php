@extends('layouts.master')
@push('style-include')
    <link nonce="{{ csp_nonce() }}" href="{{ asset('assets/global/css/select2/select2.min.css') }}" rel="stylesheet" type="text/css" />
@endpush
@section('content')
    <div class="i-card-md">
        <div class="card-header">
            <h4 class="card-title">{{ translate('Create Community') }}</h4>
        </div>
        <div class="card-body">
            <form action="{{ route('user.communities.store') }}" method="POST" id="communityForm">
                @csrf

                <div class="row">
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="name" class="form-label">{{ translate('Community Name') }} <small class="text-danger">*</small></label>
                            <input type="text" class="form-control" id="name" name="name" value="{{ old('name') }}" required>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="form-inner mb-3">
                            <label for="slug" class="form-label">{{ translate('URL Slug') }}</label>
                            <input type="text" class="form-control" id="slug" name="slug" value="{{ old('slug') }}" placeholder="my-community">
                            <small class="form-text text-muted">{{ translate('Optional. Auto-generated if left blank.') }}</small>
                        </div>
                    </div>
                </div>

                <div class="form-inner mb-3">
                    <label for="description" class="form-label">{{ translate('Description') }} <small class="text-danger">*</small></label>
                    <textarea class="form-control" id="description" name="description" rows="3" required>{{ old('description') }}</textarea>
                </div>

                <div class="row">
                    <div class="col-lg-4">
                        <div class="form-inner mb-3">
                            <label class="form-label">{{ translate('Community Type') }}</label>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="is_public" id="is_public_yes" value="1" checked>
                                <label class="form-check-label" for="is_public_yes">
                                    <strong>{{ translate('Public') }}</strong> - Anyone can join and view
                                </label>
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="radio" name="is_public" id="is_public_no" value="0">
                                <label class="form-check-label" for="is_public_no">
                                    <strong>{{ translate('Private') }}</strong> - Invitation only
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="form-inner mb-3">
                            <label class="form-label">{{ translate('Membership Approval') }}</label>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="requires_approval" id="approval_yes" value="1" checked>
                                <label class="form-check-label" for="approval_yes">
                                    {{ translate('Require Approval') }}
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="requires_approval" id="approval_no" value="0">
                                <label class="form-check-label" for="approval_no">
                                    {{ translate('Open Join') }}
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-inner mb-3">
                    <label for="rules" class="form-label">{{ translate('Community Rules (Optional)') }}</label>
                    <textarea class="form-control" id="rules" name="rules" rows="2" placeholder="Enter community rules, one per line">{{ old('rules') }}</textarea>
                    <small class="form-text text-muted">{{ translate('Members must follow these rules. One rule per line.') }}</small>
                </div>

                <div class="alert alert-info">
                    <i class="bi bi-info-circle"></i> {{ translate('Communities allow members to share and discover social posts from other members.') }}
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('user.communities.index') }}" class="i-btn btn--md capsuled">
                        {{ translate('Cancel') }}
                    </a>
                    <button type="submit" class="i-btn btn--md btn--primary">
                        {{ translate('Create Community') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('script-include')
    <script nonce="{{ csp_nonce() }}" src="{{ asset('assets/global/js/select2/select2.full.min.js') }}"></script>
@endpush

@push('script-push')
<script nonce="{{ csp_nonce() }}">
(function($){
    "use strict";

    $('#communityForm').on('submit', function(e) {
        var submitBtn = $(this).find('button[type="submit"]');
        submitBtn.prop('disabled', true).html('<i class="bi bi-hourglass"></i> ' + submitBtn.text());
    });
})(jQuery);
</script>
@endpush