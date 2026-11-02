@extends('onboarding.layout')

@section('title', 'Who are your ideal customers?')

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
    <h1 class="screen-title">Who are your ideal customers?</h1>
    <p class="screen-subtitle">
        Select all that apply. You can choose multiple audiences.
    </p>

    <div class="checkbox-option" data-audience="parents">
        <input type="checkbox">
        <span>Parents</span>
    </div>

    <div class="checkbox-option" data-audience="students">
        <input type="checkbox">
        <span>Students</span>
    </div>

    <div class="checkbox-option" data-audience="professionals">
        <input type="checkbox">
        <span>Professionals</span>
    </div>

    <div class="checkbox-option" data-audience="businesses">
        <input type="checkbox">
        <span>Businesses</span>
    </div>

    <div class="checkbox-option" data-audience="gamers">
        <input type="checkbox">
        <span>Gamers</span>
    </div>

    <div class="checkbox-option" data-audience="gym_learners">
        <input type="checkbox">
        <span>Gym Lovers</span>
    </div>

    <div class="checkbox-option" data-audience="young_adults">
        <input type="checkbox">
        <span>Young Adults</span>
    </div>

    <div class="checkbox-option" data-audience="families">
        <input type="checkbox">
        <span>Families</span>
    </div>

    <div class="checkbox-option" data-audience="corporate">
        <input type="checkbox">
        <span>Corporate</span>
    </div>

    <div class="checkbox-option" data-audience="custom">
        <input type="checkbox">
        <span>Custom Audience</span>
    </div>

    <div class="input-group mt-3">
        <input type="text" class="form-control-enhanced" placeholder="Add custom audience (optional)">
    </div>

    <button class="btn-ai" id="nextBtn">
        <i class="bi bi-arrow-right"></i> Continue
    </button>
</div>

@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        let selectedAudiences = [];

        $('.checkbox-option input').on('change', function() {
            const option = $(this).closest('.checkbox-option');
            const audience = option.data('audience');

            if ($(this).is(':checked')) {
                if (!selectedAudiences.includes(audience)) {
                    selectedAudiences.push(audience);
                }
                option.addClass('selected');
            } else {
                const index = selectedAudiences.indexOf(audience);
                if (index > -1) {
                    selectedAudiences.splice(index, 1);
                }
                option.removeClass('selected');
            }
        });

        $('#nextBtn').on('click', function() {
            if (selectedAudiences.length === 0) {
                alert('Please select at least one audience');
                return;
            }

            const token = $('meta[name="csrf-token"]').attr('content');

            showLoading();

            $.post({
                url: '{{ route('api.onboarding.target-audience') }}',
                data: { audiences: selectedAudiences, _token: token },
                success: function(response) {
                    nextStep('{{ route('api.onboarding.location') }}');
                },
                error: function() {
                    hideLoading();
                    alert('Error saving target audience');
                }
            });
        });
    });
</script>
@endpush