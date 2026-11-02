<?php

namespace App\Http\Controllers\User\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\AI\AiDashboardService;
use App\Services\AnalyticsService;
use App\Services\Mobile\MobileDashboardService;
use Illuminate\View\View;

/**
 * Screen 7 — AI Growth Copilot (mobile).
 *
 * Recommendation cards are built from real tenant data (AI opportunities /
 * recommendations, low-stock scans, best posting times, order trends).
 * The chat input posts to the existing AiAssistantController (web route)
 * which dispatches the configured AI orchestrator — no canned answers.
 */
class CopilotController extends Controller
{
    public function index(): View
    {
        $user   = auth_user('web');
        $tenant = $user->tenant;
        $tid    = (int) $user->tenant_id;

        $cards = [];

        // 1) AI-generated opportunities/recommendations (tenant-scoped).
        try {
            if ($tenant) {
                $ai = (new AiDashboardService($tenant))->dashboard();

                foreach (array_slice($ai['opportunities'] ?? [], 0, 5) as $opportunity) {
                    $cards[] = [
                        'key'      => 'opportunity_'.$opportunity['id'],
                        'kind'     => 'opportunity',
                        'title'    => $opportunity['title'],
                        'text'     => $opportunity['description'],
                        'evidence' => trim((string) ($opportunity['reason'] ?? '')),
                        'action'   => $this->actionFor($opportunity['recommended_action'] ?? ''),
                        'priority' => (string) ($opportunity['priority'] ?? 'medium'),
                    ];
                }

                foreach (array_slice($ai['recommendations'] ?? [], 0, 5) as $recommendation) {
                    $cards[] = [
                        'key'      => 'rec_'.$recommendation['id'],
                        'kind'     => 'recommendation',
                        'title'    => $recommendation['title'],
                        'text'     => $recommendation['description'],
                        'evidence' => null,
                        'action'   => $this->actionFor($recommendation['type'] ?? ''),
                        'priority' => (string) ($recommendation['priority'] ?? 'medium'),
                    ];
                }
            }
        } catch (\Throwable $e) {
            // AI dashboard unavailable — fall through to data-derived cards.
        }

        // 2) Low stock alert (real inventory scan).
        $lowStock = Product::forTenant($tid)->active()
            ->where('stock', '<=', 10)
            ->orderBy('stock')
            ->take(5)
            ->get();
        if ($lowStock->isNotEmpty()) {
            $cards[] = [
                'key'      => 'low_stock',
                'kind'     => 'warning',
                'title'    => translate('Low Stock Alert'),
                'text'     => $lowStock->count().' '.translate('products are at or below 10 units').': '
                    .$lowStock->pluck('name')->take(3)->implode(', '),
                'evidence' => translate('Based on current inventory levels.'),
                'action'   => ['label' => translate('View Products'), 'url' => route('user.store.index', ['filter' => 'low-stock'])],
                'priority' => 'high',
            ];
        }

        // 3) Best posting time (derived from real engagement analytics).
        try {
            $bestTimes = app(AnalyticsService::class)->getBestPostingTime($tid);
            if ($bestTimes) {
                $hours = collect(array_keys($bestTimes))->take(3)
                    ->map(fn ($h) => sprintf('%02d:00', $h))->implode(', ');
                $cards[] = [
                    'key'      => 'posting_time',
                    'kind'     => 'insight',
                    'title'    => translate('Suggested Posting Times'),
                    'text'     => translate('Your audience engages most around').' '.$hours.'.',
                    'evidence' => translate('Derived from your own historical engagement data.'),
                    'action'   => ['label' => translate('Schedule Content'), 'url' => route('user.create.post')],
                    'priority' => 'medium',
                ];
            }
        } catch (\Throwable $e) {
            // No analytics rows yet — card is simply omitted.
        }

        // 4) Store growth insight (real order trend).
        try {
            if ($tenant) {
                $kpis = (new MobileDashboardService($tenant, 30))->build()['kpis'];
                if (($kpis['revenue']['delta'] ?? null) !== null) {
                    $direction = ($kpis['revenue']['trend'] ?? 'flat') === 'up'
                        ? translate('grew') : translate('declined');
                    $cards[] = [
                        'key'      => 'revenue_trend',
                        'kind'     => 'insight',
                        'title'    => translate('Store Growth Insight'),
                        'text'     => translate('Revenue').' '.$direction.' by '.abs($kpis['revenue']['delta']).'% '
                            .translate('vs the previous 30 days').' ('.$kpis['revenue']['display'].').',
                        'evidence' => translate('Computed from your paid orders.'),
                        'action'   => ['label' => translate('View Analytics'), 'url' => route('user.analytics.index')],
                        'priority' => 'medium',
                    ];
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return view('user.app.copilot', [
            'meta_data' => ['title' => translate('AI Growth Copilot')],
            'cards'     => $cards,
        ]);
    }

    /** Map an AI-recommended action to the matching workflow URL. */
    protected function actionFor(string $recommendation): array
    {
        $key = strtolower($recommendation);

        if (str_contains($key, 'campaign') || str_contains($key, 'promo')) {
            return ['label' => translate('Create Campaign'), 'url' => route('user.create.campaign')];
        }
        if (str_contains($key, 'post') || str_contains($key, 'content') || str_contains($key, 'schedule')) {
            return ['label' => translate('Schedule Content'), 'url' => route('user.create.post')];
        }
        if (str_contains($key, 'product') || str_contains($key, 'stock') || str_contains($key, 'inventory')) {
            return ['label' => translate('View Product'), 'url' => route('user.store.index')];
        }
        if (str_contains($key, 'analytic') || str_contains($key, 'report')) {
            return ['label' => translate('View Analytics'), 'url' => route('user.analytics.index')];
        }

        return ['label' => translate('Open Workspace'), 'url' => route('user.create.index')];
    }
}
