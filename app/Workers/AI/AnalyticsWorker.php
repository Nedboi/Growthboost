<?php

namespace App\Workers\AI;

use App\Enums\PostStatus;
use App\Events\AI\AiEvent;
use App\Models\Tenant;
use App\Models\AI\AiMemoryBank;
use App\Models\Content;
use App\Models\SocialPost;
use App\Models\ContentPerformance;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AnalyticsWorker extends AiWorker
{
    protected string $name = 'Analytics Worker';
    protected string $type = 'analytics-worker';

    protected AiMemoryBank $memoryBank;

    public function __construct()
    {
        $this->memoryBank = new AiMemoryBank();
    }

    protected function execute(AiEvent $event): mixed
    {
        $action = $event->payload['action'] ?? 'analyze';

        return match ($action) {
            'analyze' => $this->analyzeTenant($event),
            'track' => $this->trackMetrics($event),
            'report' => $this->generateReport($event),
            'review' => $this->reviewPerformance($event),
            default => $this->analyzeTenant($event),
        };
    }

    protected function analyzeTenant(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $memory = AiMemoryBank::firstOrNew(['tenant_id' => $tenant->id]);

        $contentMetrics = $this->getContentMetrics($tenant);
        $socialMetrics = $this->getSocialMetrics($tenant);
        $seoMetrics = $this->getSeoMetrics($tenant);

        $analysis = [
            'content' => $contentMetrics,
            'social' => $socialMetrics,
            'seo' => $seoMetrics,
            'overall_health_score' => $this->calculateHealthScore($contentMetrics, $socialMetrics, $seoMetrics),
        ];

        $memory->addPerformanceInsight([
            'timestamp' => now()->toIso8601String(),
            'analysis' => $analysis,
        ]);
        $memory->save();

        return [
            'status' => 'success',
            'analysis' => $analysis,
        ];
    }

    protected function trackMetrics(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $metricType = $event->payload['metric_type'] ?? 'general';
        $value = $event->payload['value'] ?? 0;

        $cacheKey = "tenant_metrics:{$tenant->id}:{$metricType}";
        $current = cache()->get($cacheKey, ['count' => 0, 'sum' => 0]);

        $current['count']++;
        $current['sum'] += $value;
        $current['average'] = $current['sum'] / $current['count'];

        cache()->put($cacheKey, $current, 86400);

        return [
            'status' => 'success',
            'metric_type' => $metricType,
            'count' => $current['count'],
            'average' => $current['average'],
        ];
    }

    protected function generateReport(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $reportType = $event->payload['report_type'] ?? 'growth';
        $period = $event->payload['period'] ?? 'week';

        $report = match ($reportType) {
            'growth' => $this->generateGrowthReport($tenant, $period),
            'content' => $this->generateContentReport($tenant, $period),
            'social' => $this->generateSocialReport($tenant, $period),
            'seo' => $this->generateSeoReport($tenant, $period),
            default => $this->generateGrowthReport($tenant, $period),
        };

        return [
            'status' => 'success',
            'report_type' => $reportType,
            'period' => $period,
            'report' => $report,
        ];
    }

    protected function reviewPerformance(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $contentId = $event->payload['content_id'] ?? null;

        if ($contentId) {
            $content = Content::find($contentId);
            if ($content) {
                return [
                    'status' => 'success',
                    'content_id' => $contentId,
                    'performance' => $this->analyzeContentPerformance($content),
                ];
            }
        }

        $contentIds = Content::where('tenant_id', $tenant->id)
            ->pluck('id')
            ->toArray();

        $performances = [];
        foreach ($contentIds as $id) {
            $content = Content::find($id);
            if ($content) {
                $performances[$id] = $this->analyzeContentPerformance($content);
            }
        }

        return [
            'status' => 'success',
            'performances' => $performances,
        ];
    }

    protected function getContentMetrics(Tenant $tenant): array
    {
        $totalContent = Content::where('tenant_id', $tenant->id)->count();
        $draftContent = Content::where('tenant_id', $tenant->id)->where('status', 'draft')->count();
        $publishedContent = Content::where('tenant_id', $tenant->id)->where('status', 'published')->count();
        $scheduledContent = Content::where('tenant_id', $tenant->id)->where('status', 'scheduled')->count();

        return [
            'total' => $totalContent,
            'draft' => $draftContent,
            'published' => $publishedContent,
            'scheduled' => $scheduledContent,
        ];
    }

    protected function getSocialMetrics(Tenant $tenant): array
    {
        $totalPosts = SocialPost::where('tenant_id', $tenant->id)->count();
        $successfulPosts = SocialPost::where('tenant_id', $tenant->id)->where('status', strval(PostStatus::SUCCESS->value))->count();
        $failedPosts = SocialPost::where('tenant_id', $tenant->id)->where('status', strval(PostStatus::FAILED->value))->count();
        $scheduledPosts = SocialPost::where('tenant_id', $tenant->id)->where('status', strval(PostStatus::SCHEDULE->value))->count();

        $successRate = $totalPosts > 0 ? ($successfulPosts / $totalPosts) * 100 : 0;

        return [
            'total_posts' => $totalPosts,
            'successful_posts' => $successfulPosts,
            'failed_posts' => $failedPosts,
            'scheduled_posts' => $scheduledPosts,
            'success_rate' => round($successRate, 2),
        ];
    }

    protected function getSeoMetrics(Tenant $tenant): array
    {
        $performances = ContentPerformance::where('tenant_id', $tenant->id)->get();

        $totalViews = $performances->sum('views');
        $totalLikes = $performances->sum('likes');
        $totalComments = $performances->sum('comments');
        $totalShares = $performances->sum('shares');

        $engagementRate = $totalViews > 0 
            ? (($totalLikes + $totalComments + $totalShares) / $totalViews) * 100 
            : 0;

        return [
            'total_views' => $totalViews,
            'total_likes' => $totalLikes,
            'total_comments' => $totalComments,
            'total_shares' => $totalShares,
            'engagement_rate' => round($engagementRate, 2),
        ];
    }

    protected function calculateHealthScore(array $contentMetrics, array $socialMetrics, array $seoMetrics): int
    {
        $score = 0;

        $score += min(30, $contentMetrics['total'] / 10);
        $score += min(30, $socialMetrics['success_rate']);
        $score += min(40, $seoMetrics['engagement_rate']);

        return min(100, $score);
    }

    protected function generateGrowthReport(Tenant $tenant, string $period): array
    {
        $contentMetrics = $this->getContentMetrics($tenant);
        $socialMetrics = $this->getSocialMetrics($tenant);
        $seoMetrics = $this->getSeoMetrics($tenant);

        return [
            'tenant_id' => $tenant->id,
            'generated_at' => now()->toIso8601String(),
            'period' => $period,
            'content_growth' => $contentMetrics,
            'social_growth' => $socialMetrics,
            'seo_growth' => $seoMetrics,
            'overall_score' => $this->calculateHealthScore($contentMetrics, $socialMetrics, $seoMetrics),
            'action_items' => $this->generateActionItems($contentMetrics, $socialMetrics, $seoMetrics),
        ];
    }

    protected function generateContentReport(Tenant $tenant, string $period): array
    {
        $content = Content::where('tenant_id', $tenant->id)
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

        return [
            'total_content' => $content->count(),
            'content_by_type' => $content->groupBy('type')->map->count(),
            'content_by_status' => $content->groupBy('status')->map->count(),
        ];
    }

    protected function generateSocialReport(Tenant $tenant, string $period): array
    {
        $posts = SocialPost::where('tenant_id', $tenant->id)
            ->with('platform')
            ->get();

        $byPlatform = $posts->groupBy('platform.name')->map->count();

        return [
            'total_posts' => $posts->count(),
            'posts_by_platform' => $byPlatform,
            'post_types' => [
                'successful' => $posts->where('status', 'success')->count(),
                'failed' => $posts->where('status', 'failed')->count(),
                'scheduled' => $posts->where('status', 'scheduled')->count(),
            ],
        ];
    }

    protected function generateSeoReport(Tenant $tenant, string $period): array
    {
        return [
            'total_views' => $this->getSeoMetrics($tenant)['total_views'],
            'engagement_rate' => $this->getSeoMetrics($tenant)['engagement_rate'],
            'top_content' => Content::where('tenant_id', $tenant->id)
                ->withCount('socialPosts')
                ->orderBy('social_posts_count', 'desc')
                ->limit(5)
                ->get(),
        ];
    }

    protected function analyzeContentPerformance(Content $content): array
    {
        $performances = ContentPerformance::where('content_id', $content->id)->first();

        return [
            'views' => $performances->views ?? 0,
            'likes' => $performances->likes ?? 0,
            'comments' => $performances->comments ?? 0,
            'shares' => $performances->shares ?? 0,
            'engagement_rate' => $performances ? $performances->getEngagementRate() : 0,
        ];
    }

    protected function generateActionItems(array $contentMetrics, array $socialMetrics, array $seoMetrics): array
    {
        $items = [];

        if ($contentMetrics['draft'] > 5) {
            $items[] = [
                'priority' => 'medium',
                'task' => 'Review and publish draft content',
            ];
        }

        if ($socialMetrics['success_rate'] < 80) {
            $items[] = [
                'priority' => 'high',
                'task' => 'Improve social media posting strategy',
            ];
        }

        if ($seoMetrics['engagement_rate'] < 2) {
            $items[] = [
                'priority' => 'high',
                'task' => 'Optimize content for better engagement',
            ];
        }

        return $items;
    }
}