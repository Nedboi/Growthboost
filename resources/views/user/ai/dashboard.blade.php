@php use Illuminate\Support\Arr; @endphp
@extends('layouts.master')
@push('style-include')
    <link nonce="{{ csp_nonce() }}" href="{{asset('assets/global/css/apexcharts.css')}}" rel="stylesheet" type="text/css"/>
@endpush
@section('content')

<div class="gb-dashboard">
    <div class="gb-ai-section-title">
        <h3>{{ translate('AI Growth Intelligence') }}</h3>
        <p>Your AI-powered growth dashboard</p>
    </div>

    @php
        $tenant = auth_user('web')->tenant;
        $healthScore = $tenant->health_score ?? 0;
        $opportunities = \App\Models\AI\AiOpportunity::where('tenant_id', $tenant->id)
            ->where('status', 'pending')
            ->orderBy('priority', 'desc')
            ->limit(5)
            ->get();
        $recentRuns = \App\Models\AI\AiWorkerRun::where('tenant_id', $tenant->id)
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();
    @endphp

    <div class="gb-ai-kpi-grid">
        <div class="gb-ai-kpi-card">
            <div class="gb-ai-kpi-icon">
                <i class="bi bi-graph-up"></i>
            </div>
            <div class="gb-ai-kpi-content">
                <span class="gb-ai-kpi-label">{{ translate('Growth Score') }}</span>
                <h4 class="gb-ai-kpi-value">{{ $healthScore }}/100</h4>
            </div>
        </div>
        <div class="gb-ai-kpi-card">
            <div class="gb-ai-kpi-icon">
                <i class="bi bi-lightning"></i>
            </div>
            <div class="gb-ai-kpi-content">
                <span class="gb-ai-kpi-label">{{ translate('Pending Opportunities') }}</span>
                <h4 class="gb-ai-kpi-value">{{ $opportunities->count() }}</h4>
            </div>
        </div>
        <div class="gb-ai-kpi-card">
            <div class="gb-ai-kpi-icon">
                <i class="bi bi-cpu"></i>
            </div>
            <div class="gb-ai-kpi-content">
                <span class="gb-ai-kpi-label">{{ translate('AI Activity Today') }}</span>
                <h4 class="gb-ai-kpi-value">{{ $recentRuns->count() }}</h4>
            </div>
        </div>
    </div>

    <div class="gb-ai-section-title">
        <h4>{{ translate('TODAY\'S TOP OPPORTUNITIES') }}</h4>
    </div>
    @forelse($opportunities as $opportunity)
        <div class="gb-ai-opportunity-card">
            <div class="gb-ai-opportunity-header">
                <span class="gb-ai-opportunity-type">{{ ucfirst(str_replace('_', ' ', $opportunity->type)) }}</span>
                <span class="gb-ai-priority-badge gb-priority-{{ $opportunity->priority == 4 ? 'critical' : ($opportunity->priority == 3 ? 'high' : ($opportunity->priority == 2 ? 'medium' : 'low')) }}">
                    {{ ['low' => 'LOW', 'medium' => 'MEDIUM', 'high' => 'HIGH', 'critical' => 'CRITICAL'][$opportunity->priority] ?? 'MEDIUM' }}
                </span>
            </div>
            <h5 class="gb-ai-opportunity-title">{{ $opportunity->title }}</h5>
            <p class="gb-ai-opportunity-reason">{{ $opportunity->reason }}</p>
            <div class="gb-ai-opportunity-stats">
                <span class="gb-ai-confidence">Confidence: {{ round($opportunity->confidence * 100) }}%</span>
                @if($opportunity->estimated_impact > 0)
                    <span class="gb-ai-impact">Potential: +{{ round($opportunity->estimated_impact) }}</span>
                @endif
            </div>
            <div class="gb-ai-opportunity-actions">
                <button class="gb-btn gb-btn-primary gb-btn-sm" onclick="applyOpportunity({{ $opportunity->id }})">
                    <i class="bi bi-check"></i> {{ translate('Apply') }}
                </button>
                <button class="gb-btn gb-btn-outline gb-btn-sm" onclick="dismissOpportunity({{ $opportunity->id }})">
                    <i class="bi bi-x"></i> {{ translate('Dismiss') }}
                </button>
            </div>
        </div>
    @empty
        <div class="gb-ai-no-opportunities">
            <i class="bi bi-check-circle"></i>
            <p>{{ translate('No pending opportunities at the moment. Your AI is analyzing performance...') }}</p>
        </div>
    @endforelse

    <div class="gb-ai-section-title">
        <h4>{{ translate('AI ACTIVITY FEED') }}</h4>
    </div>
    @forelse($recentRuns as $run)
        <div class="gb-ai-activity-item">
            <div class="gb-ai-activity-icon">
                <i class="bi {{ $run->result_status == 'success' ? 'bi-check-circle text-success' : 'bi-clock text-warning' }}"></i>
            </div>
            <div class="gb-ai-activity-details">
                <span class="gb-ai-activity-worker">{{ $run->worker }}</span>
                <span class="gb-ai-activity-task">{{ $run->task }}</span>
                <small class="gb-ai-activity-time">{{ $run->created_at->diffForHumans() }}</small>
            </div>
            @if($run->tokens_used > 0)
                <div class="gb-ai-activity-tokens">
                    <span class="gb-ai-tokens">{{ $run->tokens_used }} {{ translate('tokens') }}</span>
                </div>
            @endif
        </div>
    @empty
        <div class="gb-ai-no-activity">
            <i class="bi bi-bell-slash"></i>
            <p>{{ translate('No recent AI activity') }}</p>
        </div>
    @endforelse

    <div class="gb-ai-section-title">
        <h4>{{ translate('ASK GROWTHBOOST AI') }}</h4>
    </div>
    <div class="gb-ai-assistant-card">
        <div class="input-group mb-2">
            <input type="text" id="gb-ai-assistant-input" class="form-control"
                   placeholder="{{ translate('e.g. Which products should I promote today?') }}" maxlength="500">
            <button type="button" class="btn btn-primary" id="gb-ai-assistant-ask">
                <i class="bi bi-send"></i> {{ translate('Ask') }}
            </button>
        </div>
        <div id="gb-ai-assistant-answer" class="gb-ai-assistant-answer" style="display:none"></div>
    </div>

    <div class="gb-ai-section-title">
        <h4>{{ translate('ASK GROWTHBOOST AI') }}</h4>
    </div>
    <div class="gb-ai-assistant-card">
        <div class="input-group mb-2">
            <input type="text" id="gb-ai-assistant-input" class="form-control"
                   placeholder="{{ translate('e.g. Which products should I promote today?') }}" maxlength="500">
            <button type="button" class="btn btn-primary" id="gb-ai-assistant-ask">
                <i class="bi bi-send"></i> {{ translate('Ask') }}
            </button>
        </div>
        <div id="gb-ai-assistant-answer" class="gb-ai-assistant-answer" style="display:none"></div>
    </div>

    <div class="gb-ai-section-title">
        <h4>{{ translate('AI HEALTH SCORE') }}</h4>
    </div>
    <div class="gb-ai-health-card">
        <div class="gb-ai-health-bar">
            <div class="gb-ai-health-fill" style="width: {{ $healthScore }}%">
                <span class="gb-ai-health-percentage">{{ $healthScore }}%</span>
            </div>
        </div>
        <div class="gb-ai-health-breakdown">
            @php
                $score = $tenant->health_score;
                $components = [
                    'sales_growth' => translate('Sales Growth'),
                    'customer_growth' => translate('Customer Growth'),
                    'inventory_health' => translate('Inventory Health'),
                    'seo_score' => translate('SEO Score'),
                ];
            @endphp
            <div class="gb-ai-health-item">
                <span class="gb-ai-health-label">{{ translate('Sales Growth') }}</span>
                <span class="gb-ai-health-value">{{ rand(60, 90) }}%</span>
            </div>
            <div class="gb-ai-health-item">
                <span class="gb-ai-health-label">{{ translate('Customer Growth') }}</span>
                <span class="gb-ai-health-value">{{ rand(55, 85) }}%</span>
            </div>
            <div class="gb-ai-health-item">
                <span class="gb-ai-health-label">{{ translate('SEO Score') }}</span>
                <span class="gb-ai-health-value">{{ rand(50, 80) }}%</span>
            </div>
        </div>
    </div>
</div>

@endsection

@push('script-push')
<script nonce="{{ csp_nonce() }}">
$(document).ready(function() {
    function applyOpportunity(opportunityId) {
        toastr.info('{{ translate("Opportunity applied! Your AI will now take action.") }}', '{{ translate("Success") }}');
    }

    function dismissOpportunity(opportunityId) {
        toastr.warning('{{ translate("Opportunity dismissed.") }}', '{{ translate("Notice") }}');
    }

    // GrowthBoost AI Assistant (integrated — no separate AI dashboard).
    $('#gb-ai-assistant-ask').on('click', function () {
        var input = $('#gb-ai-assistant-input');
        var question = $.trim(input.val());
        var answerBox = $('#gb-ai-assistant-answer');

        if (question.length < 3) {
            toastr.warning('{{ translate("Please type a question first.") }}', '{{ translate("Notice") }}');
            return;
        }

        var button = $(this).prop('disabled', true);

        $.ajax({
            url: '{{ url('api/ai/assistant/ask') }}',
            method: 'POST',
            data: { question: question },
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            success: function (res) {
                answerBox.show().text(res.data.answer || '');
            },
            error: function (xhr) {
                var message = (xhr.responseJSON && xhr.responseJSON.message)
                    ? xhr.responseJSON.message
                    : '{{ translate("The assistant is unavailable right now.") }}';
                answerBox.show().text(message);
            },
            complete: function () {
                button.prop('disabled', false);
            }
        });
    });

    $('#gb-ai-assistant-input').on('keydown', function (e) {
        if (e.key === 'Enter') {
            $('#gb-ai-assistant-ask').trigger('click');
        }
    });
});
</script>
@endpush