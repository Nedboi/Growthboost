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
    <h1 class="screen-title">What type of business are you?</h1>
    <p class="screen-subtitle">
        Select your business type so I can provide the best recommendations.
    </p>

    <div class="card-grid">
        <div class="card-option" data-type="supermarket">
            <i class="bi bi-house-door"></i>
            <span>Supermarket</span>
        </div>
        <div class="card-option" data-type="restaurant">
            <i class="bi bi-store"></i>
            <span>Restaurant</span>
        </div>
        <div class="card-option" data-type="boutique">
            <i class="bi bi-shop"></i>
            <span>Boutique</span>
        </div>
        <div class="card-option" data-type="pharmacy">
            <i class="bi bi-heart-pulse"></i>
            <span>Pharmacy</span>
        </div>
        <div class="card-option" data-type="electronics">
            <i class="bi bi-device-tablet"></i>
            <span>Electronics</span>
        </div>
        <div class="card-option" data-type="fashion">
            <i class="bi bi-shuttle-row"></i>
            <span>Fashion</span>
        </div>
        <div class="card-option" data-type="beauty">
            <i class="bi bi-brush"></i>
            <span>Beauty</span>
        </div>
        <div class="card-option" data-type="furniture">
            <i class="bi bi-chair"></i>
            <span>Furniture</span>
        </div>
        <div class="card-option" data-type="services">
            <i class="bi bi-briefcase"></i>
            <span>Services</span>
        </div>
        <div class="card-option" data-type="other">
            <i class="bi bi-plus-square"></i>
            <span>Other</span>
        </div>
    </div>

    <button class="btn-ai" id="nextBtn" disabled>
        <i class="bi bi-arrow-right"></i> Continue
    </button>
</div>

@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        let selectedType = null;

        $('.card-option').on('click', function() {
            $('.card-option').removeClass('selected');
            $(this).addClass('selected');
            selectedType = $(this).data('type');
            $('#nextBtn').prop('disabled', false);
        });

        $('#nextBtn').on('click', function() {
            if (!selectedType) return;

            const token = $('meta[name="csrf-token"]').attr('content');

            $.post({
                url: '{{ route('api.onboarding.business-type') }}',
                data: { type: selectedType, _token: token },
                success: function(response) {
                    nextStep('{{ route('api.onboarding.business-info') }}');
                },
                error: function() {
                    alert('Error saving business type');
                }
            });
        });
    });
</script>
@endpush