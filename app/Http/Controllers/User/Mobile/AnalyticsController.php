<?php

namespace App\Http\Controllers\User\Mobile;

use App\Http\Controllers\Controller;
use App\Models\PostAnalytic;
use App\Models\Product;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Mobile\MobileDashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Screen 4 — Analytics (mobile).
 *
 * All figures come from real tenant records: PostAnalytic rows for channel
 * performance, SocialPost rows for top content, products for product
 * performance. Likes/impressions are never presented as sales, and the
 * "revenue from social media" card only shows a number when tracked
 * attribution data exists — otherwise an explicit not-tracked state.
 */
class AnalyticsController extends Controller
{
    public function index(Request $request): View
    {
        $user     = auth_user('web');
        $tid      = (int) $user->tenant_id;
        $range    = MobileDashboardService::normalizeRange($request->input('range'));
        $days     = MobileDashboardService::RANGES[$range];
        $from     = \Carbon\Carbon::today()->subDays($days - 1);
        $to       = \Carbon\Carbon::today();
        $platform = (string) $request->input('platform', '');

        // ---- Channel performance (PostAnalytic rows for the range) ----
        $analyticsQuery = PostAnalytic::where('tenant_id', $tid)
            ->whereNotNull('analytics_date')
            ->whereDate('analytics_date', '>=', $from->toDateString())
            ->whereDate('analytics_date', '<=', $to->toDateString());

        if ($platform !== '') {
            $analyticsQuery->where('platform', $platform);
        }

        $channels = $analyticsQuery
            ->selectRaw('platform, SUM(impressions) impressions, SUM(reach) reach, SUM(likes) likes,
                SUM(shares) shares, SUM(comments) comments, SUM(clicks) clicks, COUNT(*) posts')
            ->groupBy('platform')
            ->get()
            ->map(function ($row) {
                $engagements  = (int) $row->likes + (int) $row->shares + (int) $row->comments;
                $row->engagement_rate = (int) $row->impressions > 0
                    ? round(($engagements / (int) $row->impressions) * 100, 2)
                    : 0;

                return $row;
            });

        $totals = [
            'impressions' => (int) $channels->sum('impressions'),
            'reach'       => (int) $channels->sum('reach'),
            'engagements' => (int) $channels->sum('likes') + (int) $channels->sum('shares') + (int) $channels->sum('comments'),
            'clicks'      => (int) $channels->sum('clicks'),
            'posts'       => (int) $channels->sum('posts'),
        ];
        $totals['engagement_rate'] = $totals['impressions'] > 0
            ? round(($totals['engagements'] / $totals['impressions']) * 100, 2)
            : null;

        // ---- Connected platforms (filter chips + disconnect states) ----
        $connected = SocialAccount::where('user_id', $user->id)
            ->with('platform')
            ->get()
            ->unique(fn ($a) => strtolower((string) ($a->platform->slug ?? '')))
            ->values();

        $trackedRevenue = $this->trackedSocialRevenue($tid, $from);

        $topContent = SocialPost::with(['postAnalytic', 'account.platform'])
            ->where('tenant_id', $tid)
            ->success()
            ->whereBetween('created_at', [$from->copy()->startOfDay(), \Carbon\Carbon::now()])
            ->get()
            ->sortByDesc(fn ($post) => $this->engagementOf($post))
            ->take(5)
            ->values();

        $topProducts = Product::forTenant($tid)->active()
            ->orderByDesc('total_sold')
            ->take(5)
            ->get();

        $campaigns = \App\Models\Growth\JointCampaign::withCount('members')
            ->where('created_by', $user->id)
            ->latest()
            ->take(5)
            ->get();

        $storeRevenue = null;
        try {
            $tenant = $user->tenant;
            if ($tenant) {
                $storeRevenue = (new MobileDashboardService($tenant, $days))->build()['kpis']['revenue']['display'] ?? null;
            }
        } catch (\Throwable $e) {
            $storeRevenue = null;
        }

        return view('user.app.analytics', [
            'meta_data'      => ['title' => translate('Analytics')],
            'range'          => $range,
            'ranges'         => array_keys(MobileDashboardService::RANGES),
            'days'           => $days,
            'platform'       => $platform,
            'channels'       => $channels,
            'totals'         => $totals,
            'connected'      => $connected,
            'trackedRevenue' => $trackedRevenue,
            'storeRevenue'   => $storeRevenue,
            'topContent'     => $topContent,
            'topProducts'    => $topProducts,
            'campaigns'      => $campaigns,
            'money'          => static fn ($v) => MobileDashboardService::formatMoney((float) $v),
        ]);
    }

    /**
     * Social-attributed revenue actually tracked in analytics_events.
     * Returns null when nothing has been tracked (honest empty state).
     */
    protected function trackedSocialRevenue(int $tenantId, \Carbon\Carbon $from): ?array
    {
        try {
            $rows = \App\Models\AnalyticsEvent::where('tenant_id', $tenantId)
                ->whereIn('event_type', ['social_revenue', 'revenue', 'purchase', 'conversion'])
                ->whereNotNull('amount')
                ->whereBetween('recorded_at', [$from->copy()->startOfDay(), \Carbon\Carbon::now()])
                ->get(['amount', 'platform']);

            if ($rows->isEmpty()) {
                return null;
            }

            return [
                'total'     => round((float) $rows->sum('amount'), 2),
                'platforms' => $rows->groupBy('platform')->map(fn ($g) => round((float) $g->sum('amount'), 2)),
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function engagementOf(SocialPost $post): int
    {
        $a = $post->postAnalytic;
        if (!$a) {
            return 0;
        }

        return (int) $a->likes + (int) $a->shares + (int) $a->comments;
    }
}
