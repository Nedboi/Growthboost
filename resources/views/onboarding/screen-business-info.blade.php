@extends('onboarding.layout')

@section('title', 'Tell us about your business')

@push('styles')
<style>
    .fade-in {
        animation: fadeIn 0.8s ease-out;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(30px); }
        to { opacity: 1; transform: translateY(0); }
    }
</style>
@endpush

@section('content')
<div class="screen-card fade-in">
    <h1 class="screen-title">Tell us about your business</h1>
    <p class="screen-subtitle">
        This information will help your AI team create personalized strategies.
    </p>

    <div class="input-group">
        <label for="businessName" class="form-label fw-medium">Business Name</label>
        <input type="text" id="businessName" name="name" class="form-control-enhanced" placeholder="Your company name" required>
    </div>

    <div class="input-group">
        <label for="businessDescription" class="form-label fw-medium">Business Description</label>
        <textarea id="businessDescription" name="description" class="form-control-enhanced" rows="4" placeholder="Describe what you do in a few sentences..."></textarea>
    </div>

    <button class="btn-ai" id="nextBtn">
        <i class="bi bi-arrow-right"></i> Continue
    </button>
</div>

@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        $('#nextBtn').on('click', function() {
            const token = $('meta[name="csrf-token"]').attr('content');
            const name = $('#businessName').val();
            const description = $('#businessDescription').val();

            if (!name) {
                alert('Business name is required');
                return;
            }

            showLoading();

            $.post({
                url: '{{ route('api.onboarding.business-info') }}',
                data: { name: name, description: description, _token: token },
                success: function(response) {
                    nextStep('{{ route('api.onboarding.target-audience') }}');
                },
                error: function() {
                    hideLoading();
                    alert('Error saving business info');
                }
            });
        });
    });
</script>
@endpush