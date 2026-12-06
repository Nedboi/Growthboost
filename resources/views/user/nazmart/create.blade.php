@extends('layouts.master')

@section('content')
    <div class="i-card-md" style="max-width:720px;">
        <div class="card-header">
            <h4 class="card-title">{{ translate('Create Your Nazmart Store') }}</h4>
            <a href="{{ route('user.nazmart.store.index') }}" class="i-btn btn--sm light circle">
                <i class="bi bi-arrow-left"></i> {{ translate('Back to My Stores') }}
            </a>
        </div>
        <div class="card-body">
            <p class="text-muted">{{ translate('Your store will be created on Nazmart and powered by its ecommerce engine. GrowthBoost does not create a second store engine.') }}</p>

            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('user.nazmart.store.store') }}" id="nazmartStoreForm">
                @csrf

                <!-- Prepopulated from GrowthBoost account (read-only context) -->
                <div class="mb-3">
                    <label class="form-label">{{ translate('Your name') }}</label>
                    <input type="text" name="owner_name" id="owner_name" value="{{ old('owner_name', auth_user('web')->name ?? '') }}" class="form-control" maxlength="191" readonly />
                    <small class="text-muted">{{ translate('Prepopulated from your GrowthBoost account.') }}</small>
                </div>

                <div class="mb-3">
                    <label class="form-label">{{ translate('Your email') }} <span class="text-danger">*</span></label>
                    <input type="email" name="owner_email" id="owner_email" value="{{ old('owner_email', auth_user('web')->email ?? '') }}" class="form-control" maxlength="191" required />
                </div>

                <div class="mb-3">
                    <label class="form-label">{{ translate('Your phone') }}</label>
                    <input type="tel" name="owner_phone" id="owner_phone" value="{{ old('owner_phone') }}" class="form-control" maxlength="64" />
                </div>

                <div class="mb-3">
                    <label class="form-label">{{ translate('Business name') }} <span class="text-danger">*</span></label>
                    <input type="text" name="business_name" id="business_name" value="{{ old('business_name') }}" class="form-control" maxlength="191" required />
                </div>

                <div class="mb-3">
                    <label class="form-label">{{ translate('Business category') }}</label>
                    <select name="business_category" id="business_category" class="form-select">
                        <option value="">{{ translate('Select a category') }}</option>
                        <option value="supermarket" @selected(old('business_category') === 'supermarket')>{{ translate('Supermarket') }}</option>
                        <option value="pharmacy" @selected(old('business_category') === 'pharmacy')>{{ translate('Pharmacy') }}</option>
                        <option value="general-retail" @selected(old('business_category') === 'general-retail')>{{ translate('General Retail') }}</option>
                        <option value="fashion" @selected(old('business_category') === 'fashion')>{{ translate('Fashion') }}</option>
                        <option value="electronics" @selected(old('business_category') === 'electronics')>{{ translate('Electronics') }}</option>
                        <option value="other" @selected(old('business_category') === 'other')>{{ translate('Other') }}</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">{{ translate('Preferred store name / slug') }} <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="text" name="preferred_store_slug" id="preferred_store_slug" value="{{ old('preferred_store_slug') }}" class="form-control" maxlength="64" required />
                        <span class="input-group-text" id="domainSuffix">
                            @php
                                $host = parse_url(config('nazmart.base_url') ?? '', PHP_URL_HOST);
                                echo $host ? '.' . $host : '';
                            @endphp
                        </span>
                    </div>
                    <small class="text-muted">{{ translate('Lowercase letters, numbers and hyphens only. This becomes your store URL and cannot be changed easily later.') }}</small>
                </div>

                <div class="mb-3">
                    <label class="form-label">{{ translate('Theme') }}</label>
                    @php
                        $themes = $themes ?? collect();
                    @endphp
                    @if(count($themes) > 0)
                        <select name="theme" id="theme" class="form-select">
                            <option value="">{{ translate('Default theme') }}</option>
                            @foreach($themes as $theme)
                                <option value="{{ $theme->slug }}" @selected(old('theme') === $theme->slug)>{{ $theme->title ?: $theme->slug }}</option>
                            @endforeach
                        </select>
                    @else
                        <input type="text" name="theme" id="theme" value="{{ old('theme') }}" class="form-control" placeholder="{{ translate('Theme unavailable — leave empty for default') }}" />
                    @endif
                </div>

                <button type="submit" class="i-btn btn--primary btn--lg" id="nazmartStoreSubmit">
                    {{ translate('Create my store') }}
                    <i class="bi bi-shop"></i>
                </button>
            </form>
        </div>
    </div>
@endsection

@push('script-include')
    <script nonce="{{ csp_nonce() }}">
        (function () {
            // Live slug preview from the business name.
            var bizName = document.getElementById('business_name');
            var sub = document.getElementById('preferred_store_slug');
            var touched = false;

            if (sub) {
                sub.addEventListener('input', function () { touched = true; });
            }

            if (bizName && sub) {
                bizName.addEventListener('input', function () {
                    if (touched) return;
                    sub.value = bizName.value.toLowerCase().trim()
                        .replace(/[^a-z0-9\s-]/g, '')
                        .replace(/[\s-]+/g, '-')
                        .replace(/^-+|-+$/g, '')
                        .slice(0, 50);
                });
            }

            // Disable double submits with loading state.
            var form = document.getElementById('nazmartStoreForm');
            var submit = document.getElementById('nazmartStoreSubmit');
            if (form && submit) {
                form.addEventListener('submit', function () {
                    submit.disabled = true;
                    submit.innerHTML = '{{ translate("Provisioning your store…") }} <i class="bi bi-hourglass-split"></i>';
                });
            }
        })();
    </script>
@endpush
