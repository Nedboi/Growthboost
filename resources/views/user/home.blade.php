@php use Illuminate\Support\Arr; @endphp
@extends('layouts.master')
@push('style-include')
    <link nonce="{{ csp_nonce() }}" href="{{asset('assets/global/css/datepicker/daterangepicker.css')}}" rel="stylesheet" type="text/css"/>
@endpush
@section('content')

@php
    $user = auth_user('web')->load(['runningSubscription','runningSubscription.package']);
    $subscription = $user->runningSubscription;
    $remainingToken = $subscription ? $subscription->remaining_word_balance : 0;
    $remainingProfile = $subscription ? $subscription->total_profile : 0;
    $remainingPost = $subscription ? $subscription->remaining_post_balance : 0;
    $accessPlatforms = (array) ($subscription ? @$subscription->package->social_access->platform_access : []);
    $platforms = get_platform()
                    ->whereIn('id', $accessPlatforms)
                    ->where("status", App\Enums\StatusEnum::true->status())
                    ->where("is_integrated", App\Enums\StatusEnum::true->status());
    $platform = $platforms->first();

    $hour = date('H');
    if ($hour >= 5 && $hour < 12) {
        $greeting = translate('Good Morning');
    } elseif ($hour >= 12 && $hour < 17) {
        $greeting = translate('Good Afternoon');
    } elseif ($hour >= 17 && $hour < 21) {
        $greeting = translate('Good Evening');
    } else {
        $greeting = translate('Good Night');
    }

    $data['total_revenue'] = $data['total_revenue'] ?? 0;
    $data['today_orders'] = $data['today_orders'] ?? 0;
    $data['new_customers'] = $data['new_customers'] ?? 0;
@endphp

<div class="gb-dashboard">
    {{-- PWA / mobile app install banner --}}
    <div class="gb-install-row" data-gb-pwa-install role="button" tabindex="0" aria-label="{{ translate('Install GrowthBoost mobile app') }}">
        <i class="bi bi-download"></i>
        <span>{{ translate('Install GrowthBoost App') }}</span>
        <small>{{ translate('Add to home screen for full-screen, offline and push notifications') }}</small>
    </div>

    <div class="gb-store-header">
        <div class="gb-store-logo">
            <img src="{{asset('assets/images/default/default.jpg')}}" alt="{{$platform->name ?? translate('Store')}}" class="gb-store-img-placeholder">
        </div>
        <div class="gb-store-info">
            <h4 class="gb-store-name">{{$platform->name ?? site_settings('site_name')}}</h4>
            <span class="gb-store-badge">{{translate('Connected')}}</span>
        </div>
        <a href="{{route('user.social.account.list')}}" class="gb-view-store-btn">{{translate('View Store')}}</a>
    </div>

    <div class="gb-greeting-section">
        <h2 class="gb-greeting">{{$greeting}}, {{auth_user('web')->name}} 👋</h2>
        <p class="gb-greeting-sub">Your AI Business Assistant is already working for you.</p>
    </div>

    @php
        $aiDash = $data['ai_dashboard'] ?? null;
        $topOpp = $aiDash['top_opportunity'] ?? null;
        $oppList = $aiDash['opportunities'] ?? collect();
    @endphp

    <div class="gb-opportunity-card">
        <div class="gb-opportunity-content">
            @if($topOpp)
                <div class="gb-opportunity-badge">🎯 {{translate('TODAY\'S TOP OPPORTUNITY')}}</div>
                <h3 class="gb-opportunity-title">{{$topOpp['title'] ?? translate('Boost Your Sales Now')}}</h3>
                <p class="gb-opportunity-reason">{{$topOpp['description'] ?? translate('Based on your recent performance, we recommend focusing on this strategy.')}}</p>
                @if(!empty($topOpp['recommended_action']))
                    <p class="gb-opportunity-reason gb-opportunity-action-reason">
                        <strong>{{translate('Recommended')}}:</strong> {{$topOpp['recommended_action']}}
                    </p>
                @endif
                <div class="gb-opportunity-stats">
                    <span class="gb-stat-line">{{translate('Confidence')}}: <strong>{{$topOpp['confidence'] ? round($topOpp['confidence'] * 100, 0) . '%' : 'N/A'}}</strong></span>
                    <span class="gb-stat-sales">{{translate('Priority')}}: <strong>{{$topOpp['priority'] ?? '-'}}/4</strong></span>
                </div>
            @else
                <div class="gb-opportunity-badge">{{$data['opportunity_badge'] ?? translate('Best Opportunity')}}</div>
                <h3 class="gb-opportunity-title">{{$data['opportunity_title'] ?? translate('Boost Your Sales Now')}}</h3>
                <p class="gb-opportunity-reason">{{$data['opportunity_reason'] ?? translate('Based on your recent performance, we recommend focusing on this strategy.')}}</p>
                <div class="gb-opportunity-stats">
                    <span class="gb-stat-line">{{translate('Estimated Reach')}}: <strong>{{$data['estimated_reach'] ?? '1,250+'}}</strong></span>
                    <span class="gb-stat-sales">{{translate('Expected Sales Lift')}}: <strong>{{$data['sales_lift'] ?? '+18%'}}</strong></span>
                </div>
            @endif
            <div class="gb-opportunity-actions">
                <a href="{{route('user.social.post.create')}}" class="gb-btn gb-btn-primary gb-btn-lg">
                    <i class="bi bi-plus-lg"></i> {{translate('POST NOW')}}
                </a>
                <a href="javascript:void(0)" class="gb-btn gb-btn-outline" onclick="showOpportunityDetails()">
                    {{translate('View Details')}}
                </a>
            </div>
        </div>
        <div class="gb-opportunity-image">
            <img src="{{asset('assets/images/default/default.jpg')}}" alt="{{translate('Opportunity Image')}}" class="gb-opportunity-img-placeholder">
        </div>
    </div>

    <div class="gb-section-title">
        <h3>{{translate('AI Priorities')}} @if($aiDash && (($aiDash['summary']['pending_opportunities'] ?? 0) > 0)) <span class="gb-priority-count">{{$aiDash['summary']['pending_opportunities']}}</span> @endif</h3>
    </div>
    <div class="gb-priority-grid">
        @if($oppList && count($oppList) > 0)
            @foreach($oppList->take(6) as $opp)
                @php
                    $iconMap = [
                        'product_opportunity' => 'bi bi-box-seam',
                        'seo_opportunity' => 'bi bi-search',
                        'cross_sell_opportunity' => 'bi bi-cart-plus',
                        'upsell_opportunity' => 'bi bi-graph-up-arrow',
                        'retention_opportunity' => 'bi bi-person-circle',
                        'inventory_opportunity' => 'bi bi-box',
                        'campaign_opportunity' => 'bi bi-bullseye',
                        'content_opportunity' => 'bi bi-stickies',
                        'social_opportunity' => 'bi bi-share',
                        'customer_opportunity' => 'bi bi-people',
                    ];
                    $icon = $iconMap[$opp['type']] ?? 'bi bi-lightbulb';
                @endphp
                <a href="javascript:void(0)" class="gb-priority-card js-opportunity-detail" data-opp-id="{{$opp['id']}}">
                    <div class="gb-priority-icon">
                        <i class="{{$icon}}"></i>
                    </div>
                    <h4 class="gb-priority-title">{{$opp['title']}}</h4>
                    <p class="gb-priority-desc">{{$opp['description']}}</p>
                    <div class="gb-priority-meta">
                        <span class="gb-priority-confidence">{{$opp['confidence'] ? round($opp['confidence'] * 100, 0) . '%' : ''}}</span>
                        <i class="bi bi-chevron-right gb-priority-chevron"></i>
                    </div>
                </a>
            @endforeach
        @else
            @php
            $priorities = [
                ['icon' => 'bi bi-box-seam', 'title' => translate('Inventory Alert'), 'desc' => translate('Low stock items need attention'), 'href' => route('user.growth-network.pods.index')],
                ['icon' => 'bi bi-bullseye', 'title' => translate('Campaign Ready'), 'desc' => translate('Launch a joint campaign with partner merchants'), 'href' => route('user.growth-network.campaigns.index')],
                ['icon' => 'bi bi-cart', 'title' => translate('Abandoned Carts'), 'desc' => translate('Recover carts with a targeted campaign post'), 'href' => route('user.social.post.create')],
                ['icon' => 'bi bi-graph-up-arrow', 'title' => translate('Trending Opportunity'), 'desc' => translate('Discover trending merchants to collaborate with'), 'href' => route('user.growth-network.discovery.index')],
                ['icon' => 'bi bi-person-circle', 'title' => translate('Customer Follow-up'), 'desc' => translate('Follow up with customers using AI content'), 'href' => route('user.ai.content.list')],
                ['icon' => 'bi bi-currency-dollar', 'title' => translate('Price Recommendation'), 'desc' => translate('Optimize pricing with AI-generated content'), 'href' => route('user.ai.content.create')],
            ];
            @endphp
            @foreach($priorities as $priority)
                <a href="{{$priority['href']}}" class="gb-priority-card">
                    <div class="gb-priority-icon">
                        <i class="{{$priority['icon']}}"></i>
                    </div>
                    <h4 class="gb-priority-title">{{$priority['title']}}</h4>
                    <p class="gb-priority-desc">{{$priority['desc']}}</p>
                    <i class="bi bi-chevron-right gb-priority-chevron"></i>
                </a>
            @endforeach
        @endif
    </div>

    <div class="gb-section-title gb-section-title-kpi">
        <h3>{{translate('Today at a Glance')}}</h3>
    </div>
    <div class="gb-kpi-grid">
        <div class="gb-kpi-card gb-kpi-card-success">
            <div class="gb-kpi-icon">
                <i class="bi bi-currency-dollar"></i>
            </div>
            <div class="gb-kpi-content">
                <span class="gb-kpi-label">{{translate('Revenue')}}</span>
                <h4 class="gb-kpi-value">$ {{number_format($data['total_revenue'] ?? 0, 2)}}</h4>
                <span class="gb-kpi-change gb-positive">+12%</span>
            </div>
        </div>
        <div class="gb-kpi-card">
            <div class="gb-kpi-icon">
                <i class="bi bi-basket"></i>
            </div>
            <div class="gb-kpi-content">
                <span class="gb-kpi-label">{{translate('Orders')}}</span>
                <h4 class="gb-kpi-value">{{$data['today_orders'] ?? 0}}</h4>
                <span class="gb-kpi-change gb-positive">+8%</span>
            </div>
        </div>
        <div class="gb-kpi-card">
            <div class="gb-kpi-icon">
                <i class="bi bi-people"></i>
            </div>
            <div class="gb-kpi-content">
                <span class="gb-kpi-label">{{translate('New Customers')}}</span>
                <h4 class="gb-kpi-value">{{$data['new_customers'] ?? 0}}</h4>
                <span class="gb-kpi-change gb-positive">+15%</span>
            </div>
        </div>
    </div>

    @if($aiDash && ($aiDash['activity_feed'] ?? collect())->count() > 0)
    <div class="gb-section-title">
        <h3>{{translate('AI Activity Feed')}}</h3>
    </div>
    <div class="gb-ai-activity-feed">
        @foreach($aiDash['activity_feed']->take(8) as $activity)
            <div class="gb-activity-item">
                <div class="gb-activity-time">{{$activity['time'] ?? ''}}</div>
                <div class="gb-activity-content">
                    <span class="gb-activity-worker">{{$activity['worker'] ?? ''}}</span>
                    <p class="gb-activity-message">{{$activity['message'] ?? ''}}</p>
                </div>
                @if(($activity['status'] ?? '') === 'success')
                    <span class="gb-activity-status gb-status-success">{{translate('Success')}}</span>
                @elseif(($activity['status'] ?? '') === 'failed')
                    <span class="gb-activity-status gb-status-failed">{{translate('Failed')}}</span>
                @else
                    <span class="gb-activity-status gb-status-pending">{{translate('Pending')}}</span>
                @endif
            </div>
        @endforeach
    </div>
    @endif

    @include('user.components.growth-network-section')

    <div class="gb-section-title">
        <h3>{{translate('Quick Actions')}}</h3>
    </div>
    <div class="gb-actions-scroll">
        @php
        $quickActions = [
            ['icon' => 'bi bi-cart', 'label' => translate('Add Product'), 'href' => route('user.ai.content.create')],
            ['icon' => 'bi bi-instagram', 'label' => translate('Import from Social'), 'href' => route('user.social-import.index')],
            ['icon' => 'bi bi-stickies', 'label' => translate('Create Post'), 'href' => route('user.social.post.create')],
            ['icon' => 'bi bi-bullseye', 'label' => translate('Campaign'), 'href' => route('user.growth-network.campaigns.index')],
            ['icon' => 'bi bi-robot', 'label' => translate('Generate SEO'), 'href' => route('user.ai.content.create')],
            ['icon' => 'bi bi-pen', 'label' => translate('Generate Blog'), 'href' => route('user.ai.content.create')],
            ['icon' => 'bi bi-gift', 'label' => translate('Create Offer'), 'href' => route('user.social.post.create')],
            ['icon' => 'bi bi-chat-dots', 'label' => translate('WhatsApp Campaign'), 'href' => route('user.social.post.create')],
            ['icon' => 'bi bi-image', 'label' => translate('AI Image'), 'href' => route('user.ai.content.image.create')],
            ['icon' => 'bi bi-envelope', 'label' => translate('Email Campaign'), 'href' => route('user.social.post.create')],
        ];
        @endphp
        <div class="gb-actions-grid">
            @foreach($quickActions as $action)
                <a href="{{$action['href']}}" class="gb-action-item">
                    <div class="gb-action-icon">
                        <i class="{{$action['icon']}}"></i>
                    </div>
                    <span class="gb-action-label">{{$action['label']}}</span>
                </a>
            @endforeach
        </div>
    </div>

    <div class="gb-section-title">
        <h3>{{translate('AI Assistant')}}</h3>
    </div>
    <div class="gb-ai-assistant-card" onclick="openAiAssistant()">
        <div class="gb-ai-assistant-content">
            <i class="bi bi-robot gb-ai-icon"></i>
            <input type="text" class="gb-ai-input" placeholder="{{translate('What should I post today?')}}" readonly>
            <div class="gb-ai-actions">
                <button class="gb-ai-action-btn gb-voice-btn" onclick="startVoiceInput()">
                    <i class="bi bi-mic"></i>
                </button>
                <button class="gb-ai-action-btn gb-chat-btn" onclick="openAiAssistant()">
                    <i class="bi bi-chat"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<div class="gb-sidebar-overlay"></div>

@endsection

@push('script-include')
    <script src="{{asset('assets/global/js/apexcharts.js')}}"></script>
    <script nonce="{{ csp_nonce() }}" src="{{asset('assets/global/js/datepicker/moment.min.js')}}"></script>
    <script nonce="{{ csp_nonce() }}" src="{{asset('assets/global/js/datepicker/daterangepicker.min.js')}}"></script>
    <script nonce="{{ csp_nonce() }}" src="{{asset('assets/global/js/datepicker/init.js')}}"></script>
@endpush

@push('script-push')
<script nonce="{{ csp_nonce() }}">
$(document).ready(function() {
    $('.gb-menu-btn').on('click', function() {
        $('.aside').addClass('gb-menu-open');
        $('.gb-sidebar-overlay').addClass('gb-overlay-show');
    });

    $('.gb-sidebar-overlay').on('click', function() {
        $('.aside').removeClass('gb-menu-open');
        $('.gb-sidebar-overlay').removeClass('gb-overlay-show');
    });

    @if($subscription)
    var subscriptionValues = @json(array_values($subscriptionDetails));
    var subscriptionLabel = @json(array_keys($subscriptionDetails));
    var options = {
        series: subscriptionValues,
        chart: {
            type: "donut",
            width: "100%",
            nonce: "{{ csp_nonce() }}",
        },
        colors: ["var(--color-primary)", "var(--color-secondary)", "var(--color-warning)", "var(--color-info)", "var(--color-danger)"],
        labels: subscriptionLabel,
        plotOptions: {
            pie: { startAngle: -90, endAngle: 270 }
        },
        dataLabels: { enabled: false },
        legend: { fontSize: '12px', position: 'bottom' },
    };
    var chart = new ApexCharts(document.querySelector("#subscriptionChart"), options);
    chart.render();
    @endif

    var swiper = new Swiper(".latest-post-slider", {
        pagination: { el: ".latest-post-pagination", clickable: true },
        autoplay: { delay: 2500, disableOnInteraction: false },
        effect: 'fade',
        fadeEffect: { crossFade: true },
    });

    $(".select2").select2({});
});

function showOpportunityDetails() {
    toastr.info('{{translate("Check the AI Priorities below for actionable opportunities.")}}', '{{translate("Info")}}');
}

// Opportunity detail cards: show full details on click
$(document).on('click', '.js-opportunity-detail', function(e) {
    e.preventDefault();
    var card = $(this);
    var title = card.find('.gb-priority-title').text().trim();
    var desc = card.find('.gb-priority-desc').text().trim();
    var confidence = card.find('.gb-priority-confidence').text().trim();
    toastr.info(
        '<strong>' + title + '</strong><br/>' + desc + (confidence ? '<br/><em>Confidence: ' + confidence + '</em>' : ''),
        '{{translate("Opportunity Details")}}',
        { timeOut: 8000, closeButton: true, escapeHtml: false }
    );
});

function openAiAssistant() {
    if (document.getElementById('aiAssistantModal')) {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('aiAssistantModal')).show();
        return;
    }
    var modalHtml = '<div class="modal fade gb-ai-modal" id="aiAssistantModal" tabindex="-1"> \
        <div class="modal-dialog modal-lg"> \
            <div class="modal-content"> \
                <div class="modal-header"> \
                    <h5 class="modal-title">{{translate("AI Assistant")}}</h5> \
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button> \
                </div> \
                <div class="modal-body"> \
                    <div class="gb-ai-chat"> \
                        <div class="gb-chat-messages" id="gbAiMessages"> \
                            <div class="gb-chat-message gb-message-system"> \
                                <div class="gb-chat-content"> \
                                    <p>{{translate("How can I help you grow your business today?")}}</p> \
                                </div> \
                            </div> \
                        </div> \
                        <div class="gb-chat-input-area d-flex gap-2"> \
                            <input type="text" id="gbAiInput" class="form-control" placeholder="{{translate('Ask me anything about growing your business...')}}"> \
                            <button class="btn btn-primary" id="gbAiSend">{{translate("Send")}}</button> \
                        </div> \
                    </div> \
                </div> \
            </div> \
        </div> \
    </div>';
    $('body').append(modalHtml);
    var modal = new bootstrap.Modal(document.getElementById('aiAssistantModal'));
    modal.show();
    document.getElementById('aiAssistantModal').addEventListener('hidden.bs.modal', function() {
        document.getElementById('aiAssistantModal').remove();
    });
    function gbAiAppend(role, text) {
        var box = document.getElementById('gbAiMessages');
        if (!box) return;
        var div = document.createElement('div');
        div.className = 'gb-chat-message gb-message-' + role;
        div.innerHTML = '<div class="gb-chat-content"><p></p></div>';
        div.querySelector('p').textContent = text;
        box.appendChild(div);
        box.scrollTop = box.scrollHeight;
    }
    async function gbAiAsk() {
        var input = document.getElementById('gbAiInput');
        var q = (input.value || '').trim();
        if (!q) return;
        input.value = '';
        gbAiAppend('user', q);
        gbAiAppend('system', '{{translate("Thinking...")}}');
        try {
            var token = document.querySelector('meta[name="csrf-token"]');
            var res = await fetch('/user/ai/assistant/ask', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(token ? {'X-CSRF-TOKEN': token.content} : {}),
                },
                credentials: 'same-origin',
                body: JSON.stringify({ question: q }),
            });
            var box = document.getElementById('gbAiMessages');
            if (box && box.lastElementChild) box.lastElementChild.remove();
            if (!res.ok) {
                gbAiAppend('system', '{{translate("The assistant is unavailable right now. Please try again shortly.")}}');
                return;
            }
            var json = await res.json();
            gbAiAppend('system', (json.data && json.data.answer) || '{{translate("I analyzed your store data.")}}');
        } catch (e) {
            var box2 = document.getElementById('gbAiMessages');
            if (box2 && box2.lastElementChild) box2.lastElementChild.remove();
            gbAiAppend('system', '{{translate("The assistant is unavailable right now. Please try again shortly.")}}');
        }
    }
    document.getElementById('gbAiSend').addEventListener('click', gbAiAsk);
    document.getElementById('gbAiInput').addEventListener('keydown', function(e) {
        if (e.key === 'Enter') gbAiAsk();
    });
}

function startVoiceInput() {
    if ('webkitSpeechRecognition' in window || 'SpeechRecognition' in window) {
        var recognition = new (window.SpeechRecognition || window.webkitSpeechRecognition)();
        recognition.lang = 'en-US';
        recognition.onresult = function(event) {
            var transcript = event.results[0][0].transcript;
            $('.gb-ai-input').val(transcript);
            $('.gb-ai-input').attr('placeholder', transcript);
        };
        recognition.start();
        toastr.info('{{translate("Voice input activated. Start speaking...")}}', '{{translate("Listening")}}');
    } else {
        toastr.warning('{{translate("Voice recognition not supported in this browser")}}', '{{translate("Error")}}');
    }
}
</script>
@endpush