<div class="d-flex align-items-center justify-content-center">
    <div class="container" style="max-width: 400px;">
        <div class="card shadow">
            <div class="card-header">
                <h4 class="card-title mb-0">{{ translate('Sign Up with Google') }}</h4>
            </div>
            <div class="card-body">
                <div class="text-center mb-4">
                    <i class="bi bi-person-circle display-1 text-primary"></i>
                    <h5 class="mt-2">{{ translate('Create your GrowthBoost account') }}</h5>
                    <p class="text-muted">{{ translate('Continue with your Google account to get started instantly.') }}</p>
                </div>

                <a href="{{ route('social.signup.google') }}" class="btn btn-outline-danger w-100 mb-3">
                    <i class="bi bi-google me-2"></i>
                    <strong>{{ translate('Continue with Google') }}</strong>
                </a>

                <div class="text-center">
                    <a href="{{ route('auth.login') }}" class="link-style">
                        {{ translate('Already have an account?') }} <strong>{{ translate('Sign In') }}
                    </a>
                </div>
            </div>
        </div>

        <div class="text-center mt-3">
            <p class="text-muted small">
                {{ translate('By continuing, you agree to our Terms of Service and Privacy Policy.') }}
            </p>
        </div>
    </div>
</div>

<style>
.link-style {
    color: var(--bs-primary);
    text-decoration: none;
}
.link-style:hover {
    text-decoration: underline;
}
</style>