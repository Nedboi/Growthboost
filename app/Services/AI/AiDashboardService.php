<?php

namespace App\Services\AI;

use App\Models\AI\AiCustomerSegment;
use App\Models\AI\AiOpportunity;
use App\Models\AI\AiProductInsight;
use App\Models\AI\AiRecommendation;
use App\Models\AI\AiWorkerRun;
use App\Models\Product;
use App\Models\SeoScore;
use App\Models\SocialPost;
use App\Models\SocialScore;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class AiDashboardService
{
    protected Tenant $tenant;

    public function __construct(Tenant $tenant)
    {
        $this->tenant = $tenant;
    }

    /**
     * Build the full dashboard "What should I do next?" payload.
     */
    public function dashboard(): array
    {
        $cacheKey = "ai_dashboard_{$this->tenant->id}_".now()->format('Y-m-d-H');

        return Cache::remember($cacheKey, now()->addHour(), function () {
            return [
                'top_opportunity' => $this->topOpportunity(),
                'opportunities' => $this->opportunities(limit: 10),
                'recommendations' => $this->recommendations(limit: 10),
                'activity_feed' => $this->activityFeed(limit: 20),
                'performance' => $this->performance(),
                'customer_insights' => $this->customerInsights(),
                'product_insights' => $this->productInsights(limit: 10),
                'scores' => $this->scores(),
                'business_health' => $this->businessHealth(),
                'summary' => $this->summary(),
            ];
        });
    }

    /**
     * The single highest-priority actionable opportunity.
     */
    public function topOpportunity(): ?array
    {
        $opportunity = AiOpportunity::forTenant($this->tenant->id)
            ->where('status', AiOpportunity::STATUS_PENDING)
            ->orderBy('priority', 'desc')
            ->orderBy('confidence', 'desc')
            ->first();

        if (! $opportunity) {
            return null;
        }

        return $this->formatOpportunity($opportunity);
    }

    /**
     * Pending opportunities, tenant-scoped.
     */
    public function opportunities(int $limit = 25, string $status = AiOpportunity::STATUS_PENDING): Collection
    {
        return AiOpportunity::forTenant($this->tenant->id)
            ->where('status', $status)
            ->orderBy('priority', 'desc')
            ->orderBy('confidence', 'desc')
            ->limit($limit)
            ->get()
            ->map(fn ($o) => $this->formatOpportunity($o));
    }

    /**
     * Recent AI recommendations, tenant-scoped.
     */
    public function recommendations(int $limit = 25): Collection
    {
        return AiRecommendation::forTenant($this->tenant->id)
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'type' => $r->type,
                'title' => $r->title,
                'description' => $r->description,
                'priority' => $r->priority,
                'confidence' => (float) $r->confidence,
                'status' => $r->status,
                'created_at' => $r->created_at,
            ]);
    }

    /**
     * Live AI activity feed (what the AI team has been doing).
     */
    public function activityFeed(int $limit = 20): Collection
    {
        $workerRuns = AiWorkerRun::forTenant($this->tenant->id)
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get()
            ->map(fn ($run) => $this->formatActivity($run));

        // Merge in recent opportunities as feed items
        $opportunities = AiOpportunity::forTenant($this->tenant->id)
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get()
            ->map(fn ($o) => [
                'time' => $o->created_at->format('H:i'),
                'worker' => 'opportunity-engine',
                'message' => "AI identified opportunity: {$o->title}",
                'status' => $o->status,
                'type' => 'opportunity',
            ]);

        $combined = $opportunities->concat($workerRuns)
            ->sortByDesc('time')
            ->values()
            ->take($limit);

        return $combined;
    }

    /**
     * AI cost/performance summary.
     */
    public function performance(): array
    {
        $runs = AiWorkerRun::forTenant($this->tenant->id)
            ->where('created_at', '>=', now()->subDays(30))
            ->get();

        $total = $runs->count();
        $success = $runs->where('result_status', 'success')->count();
        $failed = $runs->where('result_status', 'failed')->count();
        $totalCost = $runs->sum('cost');
        $totalTokens = $runs->sum('tokens_used');
        $avgExecTime = $total > 0 ? $runs->avg('execution_time_ms') : 0;

        $mostActiveWorker = $runs->groupBy('worker')
            ->map(fn ($items) => $items->count())
            ->sortDesc()
            ->keys()
            ->first();

        return [
            'total_executions' => $total,
            'successful' => $success,
            'failed' => $failed,
            'success_rate' => $total > 0 ? round(($success / $total) * 100, 1) : 0,
            'total_cost' => (float) $totalCost,
            'total_tokens' => $totalTokens,
            'avg_execution_time_ms' => (int) $avgExecTime,
            'most_active_worker' => $mostActiveWorker,
            'worker_breakdown' => $runs->groupBy('worker')
                ->map(fn ($items) => [
                    'count' => $items->count(),
                    'success' => $items->where('result_status', 'success')->count(),
                    'failed' => $items->where('result_status', 'failed')->count(),
                    'cost' => (float) $items->sum('cost'),
                ]),
        ];
    }

    /**
     * Tenant-scoped customer insights from AI segments.
     */
    public function customerInsights(): array
    {
        $segments = AiCustomerSegment::forTenant($this->tenant->id)
            ->orderBy('member_count', 'desc')
            ->limit(10)
            ->get();

        $totalCustomers = $this->tenant->users()->count();
        $atRisk = $segments->where('segment_name', 'like', '%at_risk%')->first();
        $highValue = $segments->where('segment_name', 'like', '%high_value%')->first();

        return [
            'total_customers' => $totalCustomers,
            'segments_count' => $segments->count(),
            'segments' => $segments->map(fn ($s) => [
                'name' => $s->segment_name,
                'member_count' => $s->member_count,
                'criteria' => $s->criteria,
                'created_at' => $s->created_at,
            ]),
            'at_risk_customers' => $atRisk?->member_count ?? 0,
            'high_value_customers' => $highValue?->member_count ?? 0,
            'recent_customers_30d' => $this->tenant->users()
                ->where('created_at', '>=', now()->subDays(30))
                ->count(),
        ];
    }

    /**
     * Tenant-scoped product intelligence.
     */
    public function productInsights(int $limit = 10): array
    {
        $insights = AiProductInsight::forTenant($this->tenant->id)
            ->orderBy('trending_score', 'desc')
            ->limit($limit)
            ->get();

        $topSellers = Product::where('tenant_id', $this->tenant->id)
            ->orderBy('total_sold', 'desc')
            ->limit(5)
            ->get();

        $lowStock = Product::where('tenant_id', $this->tenant->id)
            ->lowStock(5)
            ->get();

        return [
            'tracked_products' => $insights->count(),
            'top_trending' => $insights->map(fn ($i) => [
                'product_id' => $i->product_id,
                'views' => $i->views,
                'conversion_rate' => (float) $i->conversion_rate,
                'trending_score' => $i->trending_score,
                'last_analyzed_at' => $i->last_analyzed_at,
            ]),
            'top_sellers' => $topSellers->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'total_sold' => $p->total_sold,
                'price' => (float) $p->price,
            ]),
            'low_stock_products' => $lowStock->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'stock' => $p->stock,
            ]),
            'total_products' => Product::where('tenant_id', $this->tenant->id)->count(),
        ];
    }

    /**
     * SEO, SMO and Growth scores.
     */
    public function scores(): array
    {
        $latestSeo = SeoScore::where('tenant_id', $this->tenant->id)
            ->orderBy('scored_at', 'desc')
            ->first();

        $latestSocial = SocialScore::where('tenant_id', $this->tenant->id)
            ->orderBy('scored_at', 'desc')
            ->first();

        return [
            'seo_score' => $latestSeo?->overall_score ?? 0,
            'smo_score' => $latestSocial?->engagement_score ?? 0,
            'visibility_score' => $latestSeo?->overall_score ?? 0,
            'growth_score' => $this->calculateGrowthScore($latestSeo?->overall_score, $latestSocial?->engagement_score),
            'last_seo_audit' => $latestSeo?->scored_at,
            'last_smo_audit' => $latestSocial?->scored_at,
        ];
    }

    /**
     * Business health summary (uses CommerceProvider abstraction; no orders table dependency).
     */
    public function businessHealth(): array
    {
        $orders = collect();
        try {
            $orders = \App\Services\Commerce\CommerceProvider::forTenant($this->tenant)
                ->getOrders(['status' => 'completed']);
        } catch (\Throwable $e) {
            // No commerce connection configured — return zeros
        }

        $revenue = $orders->sum('total_amount');
        $ordersCount = $orders->count();
        $avgOrderValue = $ordersCount > 0 ? $revenue / $ordersCount : 0;

        return [
            'health_score' => $this->tenant->getHealthScoreAttribute(),
            'total_revenue' => (float) $revenue,
            'total_orders' => $ordersCount,
            'avg_order_value' => (float) $avgOrderValue,
            'active_products' => Product::where('tenant_id', $this->tenant->id)->active()->count(),
            'social_posts' => SocialPost::where('tenant_id', $this->tenant->id)->count(),
        ];
    }

    /**
     * Compact summary for quick glance.
     */
    public function summary(): array
    {
        $pendingOpportunities = AiOpportunity::forTenant($this->tenant->id)
            ->where('status', AiOpportunity::STATUS_PENDING)
            ->count();

        $failedRuns = AiWorkerRun::forTenant($this->tenant->id)
            ->where('result_status', 'failed')
            ->where('created_at', '>=', now()->subDays(30))
            ->count();

        return [
            'pending_opportunities' => $pendingOpportunities,
            'ai_executions_30d' => AiWorkerRun::forTenant($this->tenant->id)
                ->where('created_at', '>=', now()->subDays(30))
                ->count(),
            'failed_ai_executions_30d' => $failedRuns,
            'ai_cost_30d' => (float) AiWorkerRun::forTenant($this->tenant->id)
                ->where('created_at', '>=', now()->subDays(30))
                ->sum('cost'),
        ];
    }

    protected function formatOpportunity(AiOpportunity $opportunity): array
    {
        return [
            'id' => $opportunity->id,
            'type' => $opportunity->type,
            'priority' => $opportunity->priority,
            'confidence' => (float) $opportunity->confidence,
            'title' => $opportunity->title,
            'description' => $opportunity->description,
            'reason' => $opportunity->reason,
            'recommended_action' => $opportunity->recommended_action,
            'estimated_impact' => (float) $opportunity->estimated_impact,
            'status' => $opportunity->status,
            'created_at' => $opportunity->created_at,
            'expires_at' => $opportunity->expires_at,
        ];
    }

    protected function formatActivity(AiWorkerRun $run): array
    {
        $message = match ($run->result_status) {
            'success' => "AI worker '{$run->worker}' completed task '{$run->task}'",
            'failed' => "AI worker '{$run->worker}' failed task '{$run->task}'",
            'pending' => "AI worker '{$run->worker}' started task '{$run->task}'",
            default => "AI worker '{$run->worker}' ran task '{$run->task}'",
        };

        return [
            'time' => $run->created_at->format('H:i'),
            'worker' => $run->worker,
            'message' => $message,
            'status' => $run->result_status,
            'execution_time_ms' => $run->execution_time_ms,
            'tokens_used' => $run->tokens_used,
            'cost' => (float) $run->cost,
            'type' => 'worker_run',
        ];
    }

    protected function calculateGrowthScore(?float $seoScore, ?float $smoScore): int
    {
        $base = $this->tenant->getHealthScoreAttribute();
        $seo = $seoScore ?? 0;
        $smo = $smoScore ?? 0;

        return (int) max(0, min(100, ($base * 0.4) + ($seo * 0.3) + ($smo * 0.3)));
    }
}
