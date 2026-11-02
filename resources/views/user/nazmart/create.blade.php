@extends('layouts.master')

@section('content')
    <div class="i-card-md" style="max-width:720px;">
        <div class="card-header">
            <h4 class="card-title">{{ translate('Create Store / Website') }}</h4>
            <a href="{{ route('user.nazmart.store.index') }}" class="i-btn btn--sm light circle">
                <i class="bi bi-arrow-left"></i> {{ translate('Back') }}
            </a>
        </div>
        <div class="card-body">
            <p class="text-muted">{{ translate('Your store will be powered by Nazmart. We will prepare the website, theme and dashboard for you automatically.') }}</p>

            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($themeError)
                <div class="alert alert-warning">{{ $themeError }}</div>
            @endif

            <form method="POST" action="{{ route('user.nazmart.store.store') }}" id="nazmartStoreForm">
                @csrf
                <div class="mb-3">
                    <label class="form-label">{{ translate('Store / Business name') }} <span class="text-danger">*</span></label>
                    <input type="text" name="store_name" id="store_name" value="{{ old('store_name') }}" class="form-control" maxlength="100" required />
                </div>

                <div class="mb-3">
                    <label class="form-label">{{ translate('Store address (subdomain)') }} <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="text" name="subdomain" id="subdomain" value="{{ old('subdomain') }}" class="form-control" pattern="[a-z0-9](?:[a-z0-9-]*[a-z0-9])?" minlength="3" maxlength="50" required />
                        <span class="input-group-text" id="domainSuffix">{{ parse_url(config('nazmart.base_url') ?? '', PHP_URL_HOST) ? '.' . parse_url(config('nazmart.base_url'), PHP_URL_HOST) : '' }}</span>
                    </div>
                    <small class="text-muted">{{ translate('Lowercase letters, numbers and hyphens only. This cannot be changed easily later.') }}</small>
                </div>

                <div class="mb-3">
                    <label class="form-label">{{ translate('Theme') }}</label>
                    @if(count($themes) > 0)
                        <select name="theme" class="form-select">
                            <option value="">{{ translate('Default theme') }}</option>
                            @foreach($themes as $theme)
                                <option value="{{ $theme->slug }}" @selected(old('theme') === $theme->slug)>{{ $theme->title ?: $theme->slug }}</option>
                            @endforeach
                        </select>
                    @else
                        <input type="text" name="theme" value="{{ old('theme') }}" class="form-control" placeholder="{{ translate('Theme unavailable — leave empty for default') }}" />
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
            // Live slug preview from the store name + guard against double submits.
            var name = document.getElementById('store_name');
            var sub = document.getElementById('subdomain');
            var touched = false;

            if (sub) {
                sub.addEventListener('input', function () { touched = true; });
            }

            if (name && sub) {
                name.addEventListener('input', function () {
                    if (touched) return;
                    sub.value = name.value.toLowerCase().trim()
                        .replace(/[^a-z0-9\s-]/g, '')
                        .replace(/[\s-]+/g, '-')
                        .replace(/^-+|-+$/g, '')
                        .slice(0, 50);
                });
            }

            var form = document.getElementById('nazmartStoreForm');
            var submit = document.getElementById('nazmartStoreSubmit');
            if (form && submit) {
                form.addEventListener('submit', function () {
                    submit.disabled = true;
                    submit.innerHTML = '{{ translate("Provisioning…") }}';
                });
            }
        })();
    </script>
@endpush
