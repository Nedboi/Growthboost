@extends('onboarding.layout')

@section('title', 'WhatsApp Business Setup')

@push('styles')
<style>
    .fade-in {
        animation: fadeIn 0.8s ease-out;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(30px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .whatsapp-preview {
        background: #f8fafc;
        border-radius: 16px;
        padding: 24px;
        margin-top: 24px;
        border-left: 4px solid #25D366;
    }

    .preview-header {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 16px;
    }

    .whatsapp-avatar {
        width: 48px;
        height: 48px;
        background: #25D366;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 20px;
    }

    .preview-message {
        background: #25D366;
        color: white;
        padding: 12px 16px;
        border-radius: 16px 16px 4px 16px;
        max-width: 80%;
        font-size: 14px;
        line-height: 1.5;
    }
</style>
@endpush

@section('content')
<div class="screen-card fade-in">
    <h1 class="screen-title">WhatsApp Business Setup</h1>
    <p class="screen-subtitle screen-subtitle">
        Connect your WhatsApp Business number to receive notifications and customer messages.
    </p>

    <div class="input-group">
        <label for="businessNumber" class="form-label fw-medium">Business Number</label>
        <div style="display: flex; gap: 8px;">
            <span class="input-group-text" style="background: #f1f5f9;">+1</span>
            <input type="tel" id="businessNumber" name="business_number" class="form-control-enhanced flex-grow-1" placeholder="555-123-4567" required>
        </div>
    </div>

    <div class="input-group">
        <label for="displayName" class="form-label fw-medium">Display Name</label>
        <input type="text" id="displayName" name="display_name" class="form-control-enhanced" placeholder="Your Business Name">
    </div>

    <div class="input-group">
        <label for="preferredLanguage" class="form-label fw-medium">Preferred Notification Language</label>
        <select id="preferredLanguage" name="preferred_language" class="form-control enhanced" style="padding: 16px 20px;">
            <option value="en">English</option>
            <option value="es">Spanish</option>
            <option value="fr">French</option>
            <option value="de">German</option>
            <option value="it">Italian</option>
            <option value="pt">Portuguese</option>
            </option>
            <option value="nl">Dutch</option>
            <option value="ru">Russian</option>
            <option value="zh">Chinese</option>
            <option value="ja">Japanese</option>
            <option value="ko">Korean</option>
        </select>
    </div>

    <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" id="allowNotifications" name="allow_ai_notifications" checked>
        <label class="form-check-label" for="allowNotifications">
            Allow AI to send you important alerts and opportunities
        </label>
    </div>

    <p class="text-muted small" style="margin-bottom: 24px;">
        "I'll send you business opportunities, campaign ideas, and important alerts through WhatsApp."
    </p>

    <div class="whatsapp-preview">
        <div class="preview-header">
            <div class="whatsapp-avatar">
                <i class="bi bi-chat-quote"></i>
            </div>
            <div>
                <div class="fw-medium">GrowthBoost AI</div>
                <small class="text-muted">Your AI Business Manager</small>
            </div>
        </div>
        <div class="preview-message">
            Hi there! I've finished learning about your business. From today I'll help you find new customers, improve rankings, and increase sales!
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
        $('#nextBtn').on('click', function() {
            const token = $('meta[name="csrf-token"]').attr('content');
            const data = {
                business_number: $('#businessNumber').val(),
                display_name: $('#displayName').val() || 'GrowthBoost',
                preferred_language: $('#preferredLanguage').val(),
                allow_ai_notifications: $('#allowNotifications').is(':checked'),
                _token: token
            };

            showLoading();

            $.post({
                url: '{{ route('api.onboarding.whatsapp-setup') }}',
                data: data,
                success: function(response) {
                    nextStep('{{ route('api.onboarding.ai-team') }}');
                },
                error: function() {
                    hideLoading();
                    alert('Error saving WhatsApp settings');
                }
            });
        });
    });
</script>
@endpush