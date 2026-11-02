@extends('onboarding.layout')

@section('title', 'What are your business goals?')

@push('styles')
<style>
    .fade-in {
        animation: fadeIn 0.8s ease-out;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(30px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .goal-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 16px;
        border: 2px solid #e5e7eb;
        border-radius: 12px;
        cursor: pointer;
        transition: all 0.2s ease;
        background: #ffffff;
    }

    .goal-item:hover {
        border-color: #cbd5e1;
        transform: translateY(-2px);
    }

    .goal-item.selected {
        background: linear-gradient(135deg, #7f56d9 0%, #553c9a 100%);
        border-color: #7f56d9;
        color: white;
    }

    .goal-item.selected .badge {
        background: rgba(255, 255, 255, 0.2);
        color: white;
    }

    .badge {
        font-size: 12px;
        padding: 4px 8px;
        border-radius: 6px;
        background: #e5e7eb;
        color: #475569;
    }
</style>
@endpush

@section('content')
<div class="screen-card fade-in">
    <h1 class="screen-title">What are your business goals?</h1>
    <p class="screen-subtitle">
        Select what you want to achieve. You can choose multiple goals.
    </p>

    <div class="row g-3">
        <div class="col-12">
            <div class="goal-item" data-goal="increase_sales">
                <i class="bi bi-currency-dollar fs-4"></i>
                <div>
                    <div class="fw-medium">Increase Sales</div>
                    <small class="opacity-75">Boost your revenue and sales conversions</small>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="goal-item" data-goal="get_more_customers">
                <i class="bi bi-people fs-4"></i>
                <div>
                    <div class="fw-medium">Get More Customers</div>
                    <small class="opacity-75">Attract new customers to your business</small>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="goal-item" data-goal="grow_instagram">
                <i class="bi bi-instagram fs-4"></i>
                <div>
                    <div class="fw-medium">Grow Instagram</div>
                    <small class="opacity-75">Build your Instagram following and engagement</small>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="goal-item" data-goal="improve_google_ranking">
                <i class="bi bi-google fs-4"></i>
                <div>
                    <div class="fw-medium">Improve Google Ranking</div>
                    <small class="opacity-75">Rank higher in Google search results</small>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="goal-item" data-goal="increase_repeat_customers">
                <i class="bi bi-arrow-clockwise fs-4"></i>
                <div>
                    <div class="fw-medium">Increase Repeat Customers</div>
                    <small class="opacity-75">Build customer loyalty and retention</small>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="goal-item" data-goal="reduce_dead_stock">
                <i class="bi bi-box fs-4"></i>
                <div>
                    <div class="fw-medium">Reduce Dead Stock</div>
                    <small class="opacity-75">Move slow-selling inventory</small>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="goal-item" data-goal="sell_faster">
                <i class="bi bi-speedometer2 fs-4"></i>
                <div>
                    <div class="fw-medium">Sell Faster</div>
                    <small class="opacity-75">Accelerate your product turnover</small>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="goal-item" data-goal="expand_locations">
                <i class="bi bi-geo-alt fs-4"></i>
                <div>
                    <div class="fw-medium">Expand Locations</div>
                    <small class="opacity-75">Grow to new markets and locations</small>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="goal-item" data-goal="increase_website_traffic">
                <i class="bi bi-bar-chart-line fs-4"></i>
                <div>
                    <div class="fw-medium">Increase Website Traffic</div>
                    <small class="opacity-75">Drive more visitors to your website</small>
                </div>
            </div>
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
        let selectedGoals = [];

        $('.goal-item').on('click', function() {
            const goal = $(this).data('goal');

            if ($(this).hasClass('selected')) {
                $(this).removeClass('selected');
                selectedGoals = selectedGoals.filter(g => g !== goal);
            } else {
                $(this).addClass('selected');
                if (!selectedGoals.includes(goal)) {
                    selectedGoals.push(goal);
                }
            }
        });

        $('#nextBtn').on('click', function() {
            if (selectedGoals.length === 0) {
                alert('Please select at least one goal');
                return;
            }

            const token = $('meta[name="csrf-token"]').attr('content');
            const goals = selectedGoals.map(g => ({
                title: g.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase()),
                priority: selectedGoals.indexOf(g) + 1,
                is_custom: false
            }));

            showLoading();

            $.post({
                url: '{{ route('api.onboarding.goals') }}',
                data: { goals: goals, _token: token },
                success: function(response) {
                    nextStep('{{ route('api.onboarding.brand-personality') }}');
                },
                error: function() {
                    hideLoading();
                    alert('Error saving goals');
                }
            });
        });
    });
</script>
@endpush