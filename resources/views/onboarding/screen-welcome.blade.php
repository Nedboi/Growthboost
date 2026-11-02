@extends('onboarding.layout')

@section('title', 'Welcome to GrowthBoost AI')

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
    <div class="avatar-container">
        <svg class="avatar-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 2L2 7l10 5 10-5-10-5z"/>
            <path d="M2 17l10 5 10-5"/>
            <path d="M2 12l10 5 10-5"/>
            <circle cx="12" cy="9" r="2"/>
        </svg>
    </div>

    <h1 class="screen-title">Hello! I'm your AI Business Manager.</h1>
    <p class="screen-subtitle">
        I'll help you grow your business, attract customers, and increase sales.<br>
        Let me learn about your business first.
    </p>

    <div class="mt-4">
        <button class="btn-ai" id="startBtn">
            <i class="bi bi-arrow-right"></i>
            Let's Begin
        </button>
    </div>
</div>

@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        $('#startBtn').on('click', function() {
            const token = $('meta[name="csrf-token"]').attr('content');

            $.post({
                url: '{{ route('api.onboarding.welcome') }}',
                data: { accepted: true, _token: token },
                success: function(response) {
                    nextStep('{{ route('api.onboarding.business-type') }}');
                },
                error: function() {
                    nextStep('{{ route('api.onboarding.business-type') }}');
                }
            });
        });
    });
</script>
@endpush