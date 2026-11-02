@extends('onboarding.layout')

@section('title', 'AI Learning in Progress')

@push('styles')
<style>
    .fade-in {
        animation: fadeIn 0.8s ease-out;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(30px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .learning-container {
        text-align: center;
        padding: 40px 20px;
    }

    .ai-illustration {
        width: 200px;
        height: 200px;
        margin: 0 auto 32px;
        background: linear-gradient(135deg, #7f56d9, #553c9a);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        animation: pulse 2s infinite;
    }

    @keyframes pulse {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(1.05); }
    }

    .ai-illustration i {
        font-size: 64px;
        color: white;
    }

    .learning-step {
        background: #f8fafc;
        border-radius: 12px;
        padding: 16px 20px;
        margin: 12px 0;
            }

    .learning-step .step-icon {
        width: 40px;
        height: 40px;
        background: #7f56d9;
        color: white;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-right: 12px;
    }

    .learning-step.completed .step-icon {
        background: #10b981;
    }

    .learning-step .step-name {
        font-weight: 500;
        color: #1e293b;
    }

    .learning-step .step-desc {
        font-size: 13px;
        color: #64748b;
    }

    .progress-bar-horizontal {
        width: 100%;
        height: 8px;
        background: #e5e7eb;
        border-radius: 4px;
        overflow: hidden;
        margin: 24px 0;
    }

    .progress-fill-horizontal {
        height: 100%;
        background: linear-gradient(90deg, #7f56d9, #ffbf00);
        border-radius: 4px;
        animation: widthIncrease 2s ease-in-out;
    }

    @keyframes widthIncrease {
        from { width: 0%; }
        to { width: 100%; }
    }
</style>
@endpush

@section('content')
<div class="screen-card fade-in">
    <div class="learning-container">

        <div class="ai-illustration">
            <i class="bi bi-robot"></i>
        </div>

        <h1 class="screen-title mb-2">AI Learning in Progress</h1>
        <p class="screen-subtitle">
            I'm analyzing your business data and preparing your AI team.
        </p>

        <div class="progress-bar-horizontal">
            <div class="progress-fill-horizontal" id="progressFill"></div>
        </div>

        <div class="learning-step completed">
            <span class="step-icon"><i class="bi bi-check"></i></span>
            <span class="step-name">Business Profile Generated</span>
        </div>

        <div class="learning-step completed">
            <span class="step-icon"><i class="bi bi-check"></i></span>
            <span class="step-name">Brand Voice Created</span>
        </div>

        <div class="learning-step completed">
            <span class="step-icon"><i class="bi bi-check"></i></span>
            <span class="step-name">Initial SEO Profile Built</span>
        </div>

        <div class="learning-step">
            <span class="step-icon"><i class="bi bi-circle"></i></span>
            <span class="step-name">Content Strategy Developed</span>
        </div>

        <div class="learning-step">
            <span class="step-icon"><i class="bi bi-circle"></i></span>
            <span class="step-name">30-Day Content Calendar Generated</span>
        </div>

        <div class="learning-step">
            <span class="step-icon"><i class="bi bi-circle"></i></span>
            <span class="step-name">Hashtag Library Created</span>
        </div>

        <div class="learning-step">
            <span class="step-icon"><i class="bi bi-circle"></i></span>
            <span class="step-name">Target Audience Profile Built</span>
        </div>

        <div class="learning-step">
            <span class="step-icon"><i class="bi bi-circle"></i></span>
            <span class="step-name">Competitor Analysis Completed</span>
        </div>

        <div class="learning-step">
            <span class="step-icon"><i class="bi bi-circle"></i></span>
            <span class="step-name">Business Health Baseline Set</span>
        </div>

    </div>
</div>

@endsection

@push('scripts')
<script>
    let currentStep = 4;

    function updateProgress(percentage, step) {
        document.getElementById('progressFill').style.width = percentage + '%';

        for (let i = 4; i <= 10; i++) {
            const stepEl = document.querySelector(`.learning-step:nth-child(${i - 2})`);
            if (stepEl) {
                stepEl.classList.add('completed');
                stepEl.querySelector('.step-icon').innerHTML = '<i class="bi bi-check"></i>';
                stepEl.querySelector('.step-icon').classList.add('completed');
            }
        }
    }

    $(document).ready(function() {
        setTimeout(() => {
            updateProgress(50, 4);
        }, 500);

        setTimeout(() => {
            updateProgress(75, 5);
        }, 1500);

        setTimeout(() => {
            updateProgress(100, 6);
        }, 2500);

        setTimeout(() => {
            location.reload();
        }, 3000);
    });
</script>
@endpush