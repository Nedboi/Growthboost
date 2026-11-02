@extends('onboarding.layout')

@section('title', 'Choose your brand personality')

@push('styles')
<style>
    .fade-in {
        animation: fadeIn 0.8s ease-out;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(30px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .personality-mood {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        margin-top: 24px;
    }

    .personality-bubble {
        background: #f8fafc;
        border: 1px solid #e5e7eb;
        border-radius: 20px;
        padding: 12px 18px;
        cursor: pointer;
        transition: all 0.2s ease;
        flex: 1;
        min-width: 120px;
        text-align: center;
    }

    .personality-bubble:hover {
        background: #e0f2fe;
        border-color: #7f56d9;
    }

    .personality-bubble.selected {
        background: linear-gradient(135deg, #7f56d9 0%, #553c9a 100%);
        color: white;
        border-color: #7f56d9;
    }

    .personality-bubble.selected:hover {
        background: linear-gradient(135deg, #7f56d9 0%, #553c9a 100%);
    }

    .personality-label {
        font-size: 20px;
        font-weight: 600;
        margin-bottom: 4px;
    }

    .personality-desc {
        font-size: 12px;
        opacity: 0.8;
    }
</style>
@endpush

@section('content')
<div class="screen-card fade-in">
    <h1 class="screen-title">Choose your brand personality</h1>
    <p class="screen-subtitle">
        Select the tone and style that best represents your brand. You can choose multiple.
    </p>

    <div class="personality-mood">
        <div class="personality-bubble" data-personality="friendly">
            <div class="personality-label">Friendly</div>
            <div class="personality-desc">Warm & approachable</div>
        </div>
        <div class="personality-bubble" data-personality="luxury">
            <div class="personality-label">Luxury</div>
            <div class="personality-desc">Premium & exclusive</div>
        </div>
        <div class="personality-bubble" data-personality="professional">
            <div class="personality-label">Professional</div>
            <div class="personality-desc">Authoritative & trustworthy</div>
        </div>
        <div class="personality-bubble" data-personality="youthful">
            <div class="personality-label">Youthful</div>
            <div class="personality-desc">Energetic & trendy</div>
        </div>
        <div class="personality-bubble" data-personality="funny">
            <div class="personality-label">Funny</div>
            <div class="personality-desc">Humorous & entertaining</div>
        </div>
        <div class="personality-bubble" data-personality="minimal">
            <div class="personality-label">Minimal</div>
            <div class="personality-desc">Clean & simple</div>
        </div>
        <div class="personality-bubble" data-personality="premium">
            <div class="personality-label">Premium</div>
            <div class="personality-desc">High-quality & sophisticated</div>
        </div>
        <div class="personality-bubble" data-personality="modern">
            <div class="personality-label">Modern</div>
            <div class="personality-desc">Contemporary & innovative</div>
        </div>
        <div class="personality-bubble" data-personality="bold">
            <div class="personality-label">Bold</div>
            <div class="personality-desc">Confident & assertive</div>
        </div>
    </div>

    <button class="btn-ai" id="nextBtn">
        <i class="bi bi-arrow-right"></i> Continue
    </button>
</div>

@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        let selectedPersonalities = ['professional'];

        $('.personality-bubble').each(function() {
            const p = $(this).data('personality');
            if (selectedPersonalities.includes(p)) {
                $(this).addClass('selected');
            }
        });

        $('.personality-bubble').on('click', function() {
            const personality = $(this).data('personality');

            if ($(this).hasClass('selected')) {
                $(this).removeClass('selected');
                selectedPersonalities = selectedPersonalities.filter(p => p !== personality);
            } else {
                $(this).addClass('selected');
                if (!selectedPersonalities.includes(personality)) {
                    selectedPersonalities.push(personality);
                }
            }
        });

        $('#nextBtn').on('click', function() {
            if (selectedPersonalities.length === 0) {
                alert('Please select at least one personality');
                return;
            }

            const token = $('meta[name="csrf-token"]').attr('content');

            showLoading();

            $.post({
                url: '{{ route('api.onboarding.brand-personality') }}',
                data: { personalities: selectedPersonalities, _token: token },
                success: function(response) {
                    nextStep('{{ route('api.onboarding.connect-accounts') }}');
                },
                error: function() {
                    hideLoading();
                    alert('Error saving brand personality');
                }
            });
        });
    });
</script>
@endpush