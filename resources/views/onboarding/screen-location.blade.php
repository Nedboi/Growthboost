@extends('onboarding.layout')

@section('title', 'Where do you operate?')

@push('styles')
<style>
    .fade-in {
        animation: fadeIn 0.8s ease-out;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(30px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .location-card {
        background: #f8fafc;
        border-radius: 12px;
        padding: 16px;
        margin-bottom: 12px;
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .toggle-switch {
        position: relative;
        display: inline-block;
        width: 40px;
        height: 24px;
    }

    .toggle-switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }

    .slider {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #ccc;
        transition: .4s;
        border-radius: 24px;
    }

    .slider:before {
        position: absolute;
        content: "";
        height: 16px;
        width: 16px;
        left: 4px;
        bottom: 4px;
        background-color: white;
        transition: .4s;
        border-radius: 50%;
    }

    input:checked + .slider {
        background-color: #7f56d9;
    }

    input:checked + .slider:before {
        transform: translateX(16px);
    }
</style>
@endpush

@section('content')
<div class="screen-card fade-in">
    <h1 class="screen-title">Where do you operate?</h1>
    <p class="screen-subtitle">
        Tell us where your business serves customers.
    </p>

    <div class="input-group">
        <label for="country" class="form-label fw-medium">Country</label>
        <input type="text" id="country" name="country" class="form-control-enhanced" placeholder="United States" required>
    </div>

    <div class="input-group">
        <label for="state" class="form-label fw-medium">State / Province</label>
        <input type="text" id="state" name="state" class="form-control-enhanced" placeholder="California">
    </div>

    <div class="input-group">
        <label for="city" class="form-label fw-medium">City</label>
        <input type="text" id="city" name="city" class="form-control-enhanced" placeholder="San Francisco">
    </div>

    <div class="form-check mb-3 mt-3">
        <div class="location-card">
            <span class="form-check-label">Delivery Available</span>
            <label class="toggle-switch">
                <input type="checkbox" id="deliveryAvailable" name="delivery_available" checked>
                <span class="slider"></span>
            </label>
        </div>
    </div>

    <div class="form-check mb-3">
        <div class="location-card">
            <span class="form-check-label">Physical Store</span>
            <label class="toggle-switch">
                <input type="checkbox" id="physicalStore" name="physical_store">
                <span class="slider"></span>
            </label>
        </div>
    </div>

    <div class="form-check mb-3">
        <div class="location-card">
            <span class="form-check-label">Online Only</span>
            <label class="toggle-switch">
                <input type="checkbox" id="onlineOnly" name="online_only">
                <span class="slider"></span>
            </label>
        </div>
    </div>

    <div class="input-group">
        <label for="deliveryRadius" class="form-label fw-medium">Delivery Radius (km)</label>
        <input type="number" id="deliveryRadius" name="delivery_radius" class="form-control-enhanced" placeholder="50" min="1" max="1000">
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
            const data = {
                country: $('#country').val(),
                state: $('#state').val(),
                city: $('#city').val(),
                delivery_available: $('#deliveryAvailable').is(':checked'),
                physical_store: $('#physicalStore').is(':checked'),
                online_only: $('#onlineOnly').is(':checked'),
                delivery_radius: $('#deliveryRadius').val(),
                _token: token
            };

            showLoading();

            $.post({
                url: '{{ route('api.onboarding.location') }}',
                data: data,
                success: function(response) {
                    nextStep('{{ route('api.onboarding.goals') }}');
                },
                error: function() {
                    hideLoading();
                    alert('Error saving location');
                }
            });
        });
    });
</script>
@endpush