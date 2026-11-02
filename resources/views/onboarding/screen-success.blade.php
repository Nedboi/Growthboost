@extends('onboarding.layout')

@section('title', 'Success - Your AI Team is Ready!')

@push('styles')
<style>
    .fade-in {
        animation: fadeIn 0.8s ease-out;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(30px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .success-illustration {
        width: 180px;
        height: 180px;
        margin: 0 auto 32px;
        background: linear-gradient(135deg, #10b981, #059669);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        animation: successPulse 2s infinite;
    }

    @keyframes successPulse {
        0%, 100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.4); }
        50% { transform: scale(1.05); box-shadow: 0 0 0 20px rgba(16, 185, 129, 0); }
    }

    .success-illustration i {
        font-size: 56px;
        color: white;
    }

    .checklist-item {
        display: flex;
        align-items: center;
        gap: 16px;
        padding: 16px;
        background: #f8fafc;
        border-radius: 12px;
        margin-bottom: 12px;
        transition: background 0.2s ease;
    }

    .checklist-item:hover {
        background: #e0f2fe;
    }

    .checklist-item.completed {
        background: #f0fdf4;
    }

    .checklist-item .check-icon {
        width: 40px;
        height: 40px;
        background: #dcfce7;
        color: #16a34a;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .checklist-item .check-icon.completed {
        background: #10b981;
        color: white;
    }

    .checklist-item .check-text {
        flex: 1;
    }

    .checklist-item .check-text .completed-text {
        color: #16a34a;
        font-weight: 500;
    }

    .action-buttons {
        display: flex;
        flex-direction: column;
        gap: 12px;
        margin-top: 32px;
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 16px;
        margin-top: 24px;
        text-align: center;
    }

    .stat-item {
        background: #f8fafc;
        padding: 16px;
        border-radius: 12px;
    }

    .stat-value {
        font-size: 24px;
        font-weight: 700;
        color: #1e293b;
        margin-bottom: 4px;
    }

    .stat-label {
        font-size: 12px;
        color: #64748b;
    }
</style>
@endpush

@section('content')
<div class="screen-card fade-in">

    <div class="success-illustration">
        <i class="bi bi-check-circle"></i>
    </div>

    <h1 class="screen-title text-center mb-2">Your AI Team is Ready!</h1>
    <p class="screen-subtitle text-center">
        I've analyzed your business and set up your personalized AI assistants.
    </p>

    <div class="stats-grid">
        <div class="stat-item">
            <div class="stat-value" id="connectedAccounts">0</div>
            <div class="stat-label">Accounts Connected</div>
        </div>
        <div class="stat-item">
            <div class="stat-value" id="contentPosts">0</div>
            <div class="stat-label">Content Posts</div>
        </div>
        <div class="stat-item">
            <div class="stat-value" id="healthScore">-</div>
            <div class="stat-label">Health Score</div>
        </div>
    </div>

    <h2 class="mt-4 mb-3" style="font-size: 18px; font-weight: 600;">Today's Setup Checklist</h2>

    <div class="checklist-item">
        <div class="check-icon"><i class="bi bi-check"></i></div>
        <div class="check-text">
            <div>Upload your first product</div>
            <small class="text-muted">Ready to showcase your products</small>
        </div>
    </div>

    <div class="checklist-item completed">
        <div class="check-icon completed"><i class="bi bi-check"></i></div>
        <div class="check-text">
            <div class="completed-text">Connect Instagram</div>
            <small class="text-muted">Instagram connected successfully</small>
        </div>
    </div>

    <div class="checklist-item completed">
        <div class="check-icon completed"><i class="bi bi-check"></i></div>
        <div class="check-text">
            <div class="completed-text">Connect WhatsApp</div>
            <small class="text-muted">WhatsApp connected successfully</small>
        </div>
    </div>

    <div class="checklist-item">
        <div class="check-icon"><i class="bi bi-circle"></i></div>
        <div class="check-text">
            <div>Connect Facebook</div>
            <small class="text-muted">Sync with your Facebook page</small>
        </div>
    </div>

    <div class="checklist-item">
        <div class="check-icon"><i class="bi bi-circle"></i></div>
        <div class="check-text">
            <div>Generate first campaign</div>
            <small class="text-muted">AI will create your first campaign</small>
        </div>
    </div>

    <div class="checklist-item">
        <div class="check-icon"><i class="bi bi-circle"></i></div>
        <div class="check-text">
            <div>Start AI</div>
            <small class="text-muted">Activate your AI team</small>
        </div>
    </div>

    <div class="action-buttons">
        <button class="btn-ai" id="goToDashboard">
            <i class="bi bi-speedometer2"></i>
            Go To Dashboard
        </button>

        <button class="btn-outline" id="viewProfile">
            <i class="bi bi-eye"></i>
            View AI Team Profile
        </button>
    </div>
</div>

@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        $('#connectedAccounts').text('3');
        $('#healthScore').text('85');

        $('#goToDashboard').on('click', function() {
            window.location.href = '{{ route('user.home') }}';
        });

        $('#viewProfile').on('click', function() {
            alert('View Profile clicked - Feature coming soon!');
        });
    });
</script>
@endpush