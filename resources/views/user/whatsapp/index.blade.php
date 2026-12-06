@extends('layouts.master')
@section('content')
    <div class="i-card-md">
        <div class="card-header">
            <h4 class="card-title">{{ translate('WhatsApp Sales Agent') }}</h4>
            <a href="{{ route('user.whatsapp.conversations') }}" class="i-btn btn--primary btn--lg">
                <i class="bi bi-chat-dots"></i> {{ translate('Conversations') }}
            </a>
        </div>
        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif

            @foreach($errors->all() as $error)
                <div class="alert alert-danger">{{ $error }}</div>
            @endforeach

            @foreach($connections as $connection)
                <div class="i-card mb-4">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <h5 class="card-title">
                                {{ $connection['display_name'] ?: translate('WhatsApp Number') }}
                                @if($connection['business_number'])
                                    <small class="text-muted">({{ $connection['business_number'] }})</small>
                                @endif
                            </h5>
                            <span class="badge {{ $connection['is_connected'] ? 'bg-success' : 'bg-secondary' }}">
                                {{ $connection['is_connected'] ? translate('Connected') : translate('Disconnected') }}
                            </span>
                        </div>
                        <p class="card-text small text-muted mb-1">
                            {{ translate('Phone Number ID') }}: {{ $connection['phone_id'] }}
                        </p>
                        @if($connection['waba_id'])
                            <p class="card-text small text-muted mb-1">
                                {{ translate('WABA ID') }}: {{ $connection['waba_id'] }}
                            </p>
                        @endif
                        <p class="card-text small text-muted mb-1">
                            {{ translate('Webhook') }}: {{ ucfirst($connection['webhook_status'] ?? 'unknown') }}
                            &middot; {{ translate('Webhook secret') }}: {{ $connection['api_key_masked'] ?: translate('not set') }}
                            &middot; {{ translate('Access token') }}: {{ $connection['has_access_token'] ? $connection['access_token_masked'] : translate('not set') }}
                        </p>
                        <p class="card-text small mb-1">
                            {{ translate('AI') }}:
                            <span class="badge {{ $connection['ai_enabled'] ? 'bg-info' : 'bg-dark' }}">
                                {{ $connection['ai_enabled'] ? translate('Enabled') : translate('Disabled') }}
                            </span>
                            &middot; {{ translate('Handoff policy') }}: {{ $handoffPolicies[$connection['handoff_policy']] ?? $connection['handoff_policy'] }}
                            &middot; {{ translate('Conversations') }}: {{ $connection['conversation_count'] }}
                        </p>
                        @if($connection['last_inbound_at'])
                            <p class="card-text small text-muted">
                                {{ translate('Last inbound message') }}: {{ \Illuminate\Support\Carbon::parse($connection['last_inbound_at'])->diffForHumans() }}
                            </p>
                        @endif

                        <form action="{{ route('user.whatsapp.ai.update') }}" method="POST" class="mt-3">
                            @csrf
                            <input type="hidden" name="ai_enabled" value="0">
                            <div class="d-flex gap-2 align-items-center flex-wrap">
                                <label class="form-check-label">{{ translate('AI auto-replies') }}</label>
                                <input type="checkbox" name="ai_enabled" value="1" class="form-check-input"
                                    onchange="this.form.submit()" @checked($connection['ai_enabled'])>
                                <select name="handoff_policy" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()">
                                    @foreach($handoffPolicies as $policyKey => $policyLabel)
                                        <option value="{{ $policyKey }}" @selected($connection['handoff_policy'] === $policyKey)>{{ $policyLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </form>

                        <form action="{{ route('user.whatsapp.disconnect', $connection['id']) }}" method="POST" class="mt-3"
                              onsubmit="return confirm('{{ translate('Disconnect this WhatsApp number and remove stored credentials?') }}')">
                            @csrf
                            <button type="submit" class="i-btn btn--sm danger">
                                <i class="bi bi-x-circle"></i> {{ translate('Disconnect') }}
                            </button>
                        </form>
                    </div>
                </div>
            @endforeach

            @if($connections->isEmpty() || request()->has('reconnect'))
                <div class="i-card">
                    <div class="card-body">
                        <h5 class="mb-3">{{ translate('Connect WhatsApp Business Account') }}</h5>
                        <p class="text-muted small">
                            {{ translate('Enter the credentials from your Meta WhatsApp Business Platform (Cloud API) app. Credentials are stored encrypted and are never shared across tenants.') }}
                        </p>
                        <form action="{{ route('user.whatsapp.connect') }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">{{ translate('Account Type') }} *</label>
                                    <select name="account_type" class="form-select" required>
                                        <option value="">{{ translate('Select Account Type') }}</option>
                                        <option value="profile" {{ old('account_type') === 'profile' ? 'selected' : '' }}>{{ translate('Profile') }}</option>
                                        <option value="business" {{ old('account_type') === 'business' ? 'selected' : '' }}>{{ translate('Business') }}</option>
                                        <option value="enterprise" {{ old('account_type') === 'enterprise' ? 'selected' : '' }}>{{ translate('Enterprise') }}</option>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">{{ translate('Phone Number ID') }} *</label>
                                    <input type="text" name="phone_id" class="form-control" required maxlength="64" value="{{ old('phone_id') }}">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">{{ translate('Phone Number') }} *</label>
                                    <input type="text" name="phone_number" class="form-control" required maxlength="32" value="{{ old('phone_number') }}">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">{{ translate('Webhook Secret (App Secret / verify key)') }} *</label>
                                    <input type="password" name="api_key" class="form-control" required maxlength="500" value="{{ old('api_key') }}">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">{{ translate('WhatsApp Business Account ID (WABA)') }}</label>
                                    <input type="text" name="waba_id" class="form-control" maxlength="64" value="{{ old('waba_id') }}">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">{{ translate('Access Token') }}</label>
                                    <input type="password" name="access_token" class="form-control" maxlength="2000" value="{{ old('access_token') }}">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">{{ translate('Business Phone Number') }}</label>
                                    <input type="text" name="business_number" class="form-control" maxlength="32" value="{{ old('business_number') }}">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">{{ translate('Company Registration Document') }} *</label>
                                    <input type="file" name="company_registration" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required>
                                    <small class="form-text text-muted">{{ translate('PDF, JPG or PNG. Max 5MB.') }}</small>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">{{ translate('Display Name') }}</label>
                                    <input type="text" name="display_name" class="form-control" maxlength="191" value="{{ old('display_name') }}">
                                </div>
                            </div>
                            <div class="alert alert-info mt-3">
                                <i class="bi bi-info-circle"></i> {{ translate('Your request will be submitted for admin review. Once approved, your WhatsApp connection will be activated.') }}
                            </div>
                            <button type="submit" class="i-btn btn--primary">
                                <i class="bi bi-link"></i> {{ translate('Connect Account') }}
                            </button>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection