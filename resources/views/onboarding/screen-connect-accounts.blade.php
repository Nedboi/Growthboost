@extends('onboarding.layout')

@section('title', 'Connect your accounts')

@push('styles')
<style>
    .fade-in {
        animation: fadeIn 0.8s ease-out;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(30px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .account-card {
        background: #ffffff;
        border: 2px solid #e5e7eb;
        border-radius: 16px;
        padding: 20px;
        margin-bottom: 12px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        transition: all 0.2s ease;
    }

    .account-card:hover {
        border-color: #cbd5e1;
        transform: translateY(-2px);
    }

    .account-info {
        display: flex;
        align-items: center;
        gap: 16px;
        flex: 1;
    }

    .account-icon {
        width: 56px;
        height: 56px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        color: white;
        border-radius: 12px;
    }

    .account-name {
        font-size: 16px;
        font-weight: 600;
        color: #1e293b;
    }

    .account-desc {
        font-size: 13px;
        color: #64748b;
    }

    .account-actions {
        display: flex;
        gap: 8px;
    }

    .btn-outline-sm {
        font-size: 13px;
        padding: 8px 16px;
        border-radius: 8px;
    }
</style>
@endpush

@section('content')
<div class="screen-card fade-in">
    <h1 class="screen-title">Connect your accounts</h1>
    <p class="screen-subtitle screen-subtitle">
        Connect your social media accounts to let your AI team work for you. You can skip any you don't need.
    </p>

    <div class="card-grid">
        <div class="account-card" data-platform="whatsapp">
            <div class="account-info">
                <div class="account-icon" style="background: #25D366;">
                    <i class="bi bi-chat-left-text"></i>
                </div>
                <div>
                    <div class="account-name">WhatsApp Business</div>
                    <div class="account-desc">Get business opportunities via WhatsApp</div>
                </div>
            </div>
            <div class="account-actions">
                <button class="btn-outline btn-outline-sm connect-btn" data-platform="whatsapp">Connect</button>
                <button class="btn-outline btn-outline-sm skip-btn" data-platform="whatsapp">Skip</button>
            </div>
        </div>

        <div class="account-card" data-platform="instagram">
            <div class="account-info">
                <div class="account-icon" style="background: #E4405F;">
                    <i class="bi bi-instagram"></i>
                </div>
                <div>
                    <div class="account-name">Instagram</div>
                    <div class="account-desc">Manage and grow your Instagram presence</div>
                </div>
            </div>
            <div class="account-actions">
                <button class="btn-outline btn-outline-sm connect-btn" data-platform="instagram">Connect</button>
                <button class="btn-outline btn-outline-sm skip-btn" data-platform="instagram">Skip</button>
            </div>
        </div>

        <div class="account-card" data-platform="facebook">
            <div class="account-info">
                <div class="account-icon" style="background: #1877F2;">
                    <i class="bi bi-facebook"></i>
                </div>
                <div>
                    <div class="account-name">Facebook</div>
                    <div class="account-desc">Connect your Facebook Page</div>
                </div>
            </div>
            <div class="account-actions">
                <button class="btn-outline btn-outline-sm connect-btn" data-platform="facebook">Connect</button>
                <button class="btn-outline btn-outline-sm skip-btn" data-platform="facebook">Skip</button>
            </div>
        </div>

        <div class="account-card" data-platform="tiktok">
            <div class="account-info">
                <div class="account-icon" style="background: #69C9D0;">
                    <i class="bi bi-play-circle"></i>
                </div>
                <div>
                    <div class="account-name">TikTok</div>
                    <div class="account-desc">Manage your TikTok account</div>
                </div>
            </div>
            <div class="account-actions">
                <button class="btn-outline btn-outline-sm connect-btn" data-platform="tiktok">Connect</button>
                <button class="btn-outline btn-outline-sm skip-btn" data-platform="tiktok">Skip</button>
            </div>
        </div>

        <div class="account-card" data-platform="google">
            <div class="account-info">
                <div class="account-icon" style="background: #4285F4;">
                    <i class="bi bi-google"></i>
                </div>
                <div>
                    <div class="account-name">Google Business</div>
                    <div class="account-desc">Optimize your Google listing</div>
                </div>
            </div>
            <div class="account-actions">
                <button class="btn-outline btn-outline-sm connect-btn" data-platform="google">Connect</button>
                <button class="btn-outline btn-outline-sm skip-btn" data-platform="google">Skip</button>
            </div>
        </div>

        <div class="account-card" data-platform="website">
            <div class="account-info">
                <div class="account-icon" style="background: #000000;">
                    <i class="bi bi-globe"></i>
                </div>
                <div>
                    <div class="account-name">Website</div>
                    <div class="account-desc">Connect your website URL</div>
                </div>
            </div>
            <div class="account-actions">
                <button class="btn-outline btn-outline-sm connect-btn" data-platform="website">Connect</button>
                <button class="btn-outline btn-outline-sm skip-btn" data-platform="website">Skip</button>
            </div>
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
        let connectedAccounts = [];
        let skippedAccounts = [];

        $('.connect-btn').on('click', function(e) {
            const platform = $(this).data('platform');
            if (!connectedAccounts.includes(platform)) {
                connectedAccounts.push(platform);
            }
            $(this).closest('.account-card').find('.connect-btn').prop('disabled', true).text('Connected');
            $(this).closest('.account-card').find('.skip-btn').prop('disabled', true);
        });

        $('.skip-btn').on('click', function(e) {
            const platform = $(this).data('platform');
            if (!skippedAccounts.includes(platform)) {
                skippedAccounts.push(platform);
            }
            $(this).closest('.account-card').find('.connect-btn').prop('disabled', true);
            $(this).prop('disabled', true);
        });

        $('#nextBtn').on('click', function() {
            const token = $('meta[name="csrf-token"]').attr('content');
            const accounts = connectedAccounts.map(p => ({
                platform: p,
                connect: true,
                connected_at: new Date().toISOString()
            }));

            showLoading();

            $.post({
                url: '{{ route('api.onboarding.social-accounts') }}',
                data: { accounts: accounts, _token: token },
                success: function(response) {
                    nextStep('{{ route('api.onboarding.whatsapp-setup') }}');
                },
                error: function() {
                    hideLoading();
                    alert('Error saving social accounts');
                }
            });
        });
    });
</script>
@endpush