@extends('onboarding.layout')

@section('title', 'Meet Your AI Team')

@push('styles')
<style>
    .fade-in {
        animation: fadeIn 0.8s ease-out;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(30px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .ai-team-grid {
        display: grid;
        gap: 20px;
        margin-top: 24px;
    }

    .ai-member {
        background: #f8fafc;
        border-radius: 16px;
        padding: 24px;
        border-left: 4px solid #7f56d9;
        animation: slideUp 0.5s ease-out;
    }

    @keyframes slideUp {
        from { opacity: 0; transform: translateY(30px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .ai-member:nth-child(1) { animation-delay: 0.1s; }
    .ai-member:nth-child(2) { animation-delay: 0.2s; }
    .ai-member:nth-child(3) { animation-delay: 0.3s; }
    .ai-member:nth-child(4) { animation-delay: 0.4s; }
    .ai-member:nth-child(5) { animation-delay: 0.5s; }
    .ai-member:nth-child(6) { animation-delay: 0.6s; }
    .ai-member:nth-child(7) { animation-delay: 0.7s; }
    .ai-member:nth-child(8) { animation-delay: 0.8s; }
    .ai-member:nth-child(9) { animation-delay: 0.9s; }
    .ai-member:nth-child(10) { animation-delay: 1.0s; }

    .ai-header {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 16px;
    }

    .ai-avatar {
        width: 60px;
        height: 60px;
        background: linear-gradient(135deg, #7f56d9, #553c9a);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 28px;
    }

    .ai-name {
        font-size: 18px;
        font-weight: 600;
        color: #1e293b;
    }

    .ai-role {
        font-size: 13px;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .ai-description {
        font-size: 14px;
        color: #64748b;
        line-height: 1.5;
    }

    .progress-indicator {
        display: flex;
        justify-content: center;
        gap: 8px;
        margin-top: 24px;
    }

    .progress-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: #cbd5e1;
    }

    .progress-dot.active {
        background: #7f56d9;
    }
</style>
@endpush

@section('content')
<div class="screen-card fade-in">
    <h1 class="screen-title">Meet Your AI Team</h1>
    <p class="screen-subtitle">
        Your AI team is ready to help grow your business. Each specialist has unique capabilities.
    </p>

    <div class="ai-team-grid">
        <div class="ai-member">
            <div class="ai-header">
                <div class="ai-avatar">
                    <i class="bi bi-briefcase"></i>
                </div>
                <div>
                    <div class="ai-name">Business Advisor</div>
                    <div class="ai-role">Strategic Planning</div>
                </div>
            </div>
            <p class="ai-description">Provides business insights and strategic recommendations based on your industry and goals.</p>
        </div>

        <div class="ai-member">
            <div class="ai-header">
                <div class="ai-avatar">
                    <i class="bi bi-megaphone"></i>
                </div>
                <div>
                    <div class="ai-name">Marketing Manager</div>
                    <div class="ai-role">Campaign Strategy</div>
                </div>
            </div>
            <p class="ai-description">Creates marketing campaigns tailored to your target audience and business objectives.</p>
        </div>

        <div class="ai-member">
            <div class="ai-header">
                <div class="ai-avatar">
                    <i class="bi bi-search"></i>
                </div>
                <div>
                    <div class="ai-name">SEO Specialist</div>
                    <div class="ai-role">Search Optimization</div>
                </div>
            </div>
            <p class="ai-description">Optimizes your online presence for Google and improves your search rankings.</p>
        </div>

        <div class="ai-member">
            <div class="ai-header">
                <div class="ai-avatar">
                    <i class="bi bi-camera"></i>
                </div>
                <div>
                    <div class="ai-name">Social Media Manager</div>
                    <div class="ai-role">Content Strategy</div>
                </div>
            </div>
            <p class="ai-description">Manages your social media accounts and creates engaging content for each platform.</p>
        </div>

        <div class="ai-member">
            <div class="ai-header">
                <div class="ai-avatar">
                    <i class="bi bi-graph-up"></i>
                </div>
                <div>
                    <div class="ai-name">Sales Assistant</div>
                    <div class="ai-role">Lead Generation</div>
                </div>
            </div>
            <p class="ai-description">Helps identify potential customers and creates sales funnel strategies.</p>
        </div>

        <div class="ai-member">
            <div class="ai-header">
                <div class="ai-avatar">
                    <i class="bi bi-chat-dots"></i>
                </div>
                <div>
                    <div class="ai-name">Customer Support AI</div>
                    <div class="ai-role">Customer Service</div>
                </div>
            </div>
            <p class="ai-description">Answers customer questions and provides support through automated responses.</p>
        </div>

        <div class="ai-member">
            <div class="ai-header">
                <div class="ai-avatar">
                    <i class="bi bi-box-seed"></i>
                </div>
                <div>
                    <div class="ai-name">Inventory Manager</div>
                    <div class="ai-role">Stock Optimization</div>
                </div>
            </div>
            <p class="ai-description">Monitors inventory levels and recommends restocking strategies.</p>
        </div>

        <div class="ai-member">
            <div class="ai-header">
                <div class="ai-avatar">
                    <i class="bi bi-graph"></i>
                </div>
                <div>
                    <div class="ai-name">Trend Analyst</div>
                    <div class="ai-role">Market Intelligence</div>
                </div>
            </div>
            <p class="ai-description">Analyzes market trends and competitor performance to identify opportunities.</p>
        </div>

        <div class="ai-member">
            <div class="ai-header">
                <div class="ai-avatar">
                    <i class="bi bi-star"></i>
                </div>
                <div>
                    <div class="ai-name">Recommendation AI</div>
                    <div class="ai-role">Product Suggestions</div>
                </div>
            </div>
            <p class="ai-description">Recommends products and services to customers based on their preferences.</p>
        </div>

        <div class="ai-member">
            <div class="ai-header">
                <div class="ai-avatar">
                    <i class="bi bi-calendar-event"></i>
                </div>
                <div>
                    <div class="ai-name">Campaign Planner</div>
                    <div class="ai-role">Automation Planning</div>
                </div>
            </div>
            <p class="ai-description">Designs and schedules automated marketing campaigns across all platforms.</p>
        </div>
    </div>

    <div class="progress-indicator">
        <div class="progress-dot active"></div>
        <div class="progress-dot active"></div>
        <div class="progress-dot active"></div>
        <div class="progress-dot active"></div>
        <div class="progress-dot active"></div>
        <div class="progress-dot active"></div>
        <div class="progress-dot active"></div>
        <div class="progress-dot active"></div>
        <div class="progress-dot active"></div>
        <div class="progress-dot active"></div>
        <div class="progress-dot"></div>
        <div class="progress-dot"></div>
    </div>

    <button class="btn-ai mt-4" id="nextBtn">
        <i class="bi bi-play"></i>
        Start AI Learning
    </button>
</div>

@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        $('#nextBtn').on('click', function() {
            showLoading();

            const token = $('meta[name="csrf-token"]').attr('content');

            $.post({
                url: '{{ route('api.onboarding.ai-learning') }}',
                data: { _token: token },
                success: function(response) {
                    nextStep('{{ route('api.onboarding.success') }}');
                },
                error: function() {
                    hideLoading();
                    alert('Error starting AI learning');
                }
            });
        });
    });
</script>
@endpush