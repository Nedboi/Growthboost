<?php

namespace App\Services\SEOServices;

use App\Enums\PostStatus;
use App\Models\Content;
use App\Models\SocialPost;
use App\Models\PostAnalytic;
use App\Models\Tenant;
use Illuminate\Support\Collection;

class ContentPerformanceAnalyzer
{
    protected SeoOptimizationService $seoService;

    public function __construct(SeoOptimizationService $seoService)
    {
        $this->seoService = $seoService;
    }

    public function analyzeContentPerformance(Tenant $tenant, int $days = 30): array
    {
        $content = $tenant->contents()->where('status', 'published')->get();
        $posts = $tenant->socialPosts()->where('status', strval(PostStatus::SUCCESS->value))->get();
        
        $contentMetrics = $this->calculateContentMetrics($content);
        $socialMetrics = $this->calculateSocialMetrics($posts);
        
        $topContent = $this->identifyTopPerformingContent($content, $socialMetrics);
        $underperforming = $this->identifyUnderperformingContent($content, $socialMetrics);
        
        $recommendations = $this->generateRecommendations($content, $socialMetrics);

        return [
            'tenant_id' => $tenant->id,
            'period_days' => $days,
            'analysis_date' => now()->toDateTimeString(),
            'content_metrics' => $contentMetrics,
            'social_metrics' => $socialMetrics,
            'top_performing' => $topContent,
            'underperforming' => $underperforming,
            'recommendations' => $recommendations,
        ];
    }

    protected function calculateContentMetrics(Collection $content): array
    {
        if ($content->isEmpty()) {
            return [
                'total_content' => 0,
                'total_words' => 0,
                'avg_word_count' => 0,
                'content_types' => [],
            ];
        }

        $totalWords = $content->sum(fn($c) => str_word_count(strip_tags($c->content ?? '')));
        
        $types = $content->groupBy('type')->map(fn($items) => [
            'count' => $items->count(),
            'avg_words' => $items->avg(fn($c) => str_word_count(strip_tags($c->content ?? ''))),
        ]);

        return [
            'total_content' => $content->count(),
            'total_words' => $totalWords,
            'avg_word_count' => $content->count() > 0 ? round($totalWords / $content->count()) : 0,
            'content_types' => $types->toArray(),
        ];
    }

    protected function calculateSocialMetrics(Collection $posts): array
    {
        if ($posts->isEmpty()) {
            return [
                'total_posts' => 0,
                'total_engagement' => 0,
                'avg_engagement' => 0,
                'engagement_by_platform' => [],
            ];
        }

        $analytics = PostAnalytic::whereIn('post_id', $posts->pluck('id'))
            ->where('analytics_date', '>=', now()->subDays(30))
            ->get();

        $totalEngagement = $analytics->sum('likes') + $analytics->sum('shares') + $analytics->sum('comments');
        $avgEngagement = $posts->count() > 0 ? $totalEngagement / $posts->count() : 0;

        $platformEngagement = $posts->groupBy('platform')->mapWithKeys(function ($items, $platform) use ($analytics) {
            $platformAnalytics = $analytics->whereIn('post_id', $items->pluck('id'));
            return [
                $platform => [
                    'posts' => $items->count(),
                    'total_engagement' => $platformAnalytics->sum('likes') + $platformAnalytics->sum('shares') + $platformAnalytics->sum('comments'),
                    'avg_engagement' => $items->count() > 0 
                        ? ($platformAnalytics->sum('likes') + $platformAnalytics->sum('shares') + $platformAnalytics->sum('comments')) / $items->count()
                        : 0,
                    'impressions' => $platformAnalytics->sum('impressions'),
                ]
            ];
        });

        return [
            'total_posts' => $posts->count(),
            'total_engagement' => $totalEngagement,
            'avg_engagement' => round($avgEngagement, 2),
            'engagement_by_platform' => $platformEngagement->toArray(),
        ];
    }

    protected function identifyTopPerformingContent(Collection $content, array $socialMetrics): Collection
    {
        $topContent = collect();
        
        $analytics = PostAnalytic::whereIn('content_id', $content->pluck('id'))
            ->where('analytics_date', '>=', now()->subDays(30))
            ->get();

        $contentWithAnalytics = $content->map(function($item) use ($analytics) {
            $itemAnalytics = $analytics->where('content_id', $item->id);
            $item->engagement = $itemAnalytics->sum('likes') + $itemAnalytics->sum('shares') + $itemAnalytics->sum('comments');
            $item->impressions = $itemAnalytics->sum('impressions');
            $item->ctr = $item->impressions > 0 ? round(($item->engagement / $item->impressions) * 100, 2) : 0;
            return $item;
        });

        return $contentWithAnalytics
            ->sortByDesc('engagement')
            ->take(5)
            ->map(fn($item) => [
                'title' => $item->title,
                'type' => $item->type,
                'engagement' => $item->engagement,
                'impressions' => $item->impressions,
                'ctr' => $item->ctr,
            ]);
    }

    protected function identifyUnderperformingContent(Collection $content, array $socialMetrics): Collection
    {
        $underperforming = collect();
        
        $analytics = PostAnalytic::whereIn('content_id', $content->pluck('id'))
            ->where('analytics_date', '>=', now()->subDays(30))
            ->get();

        $contentWithAnalytics = $content->map(function($item) use ($analytics) {
            $itemAnalytics = $analytics->where('content_id', $item->id);
            $item->engagement = $itemAnalytics->sum('likes') + $itemAnalytics->sum('shares') + $itemAnalytics->sum('comments');
            $item->impressions = $itemAnalytics->sum('impressions');
            return $item;
        });

        $avgEngagement = $contentWithAnalytics->avg('engagement');
        
        return $contentWithAnalytics
            ->filter(fn($item) => $item->engagement < $avgEngagement * 0.5)
            ->sortBy('engagement')
            ->take(5)
            ->map(fn($item) => [
                'title' => $item->title,
                'type' => $item->type,
                'engagement' => $item->engagement,
                'impressions' => $item->impressions,
                'issues' => $this->identifyContentIssues($item),
            ]);
    }

    protected function identifyContentIssues(Content $content): array
    {
        $issues = [];
        
        $wordCount = str_word_count(strip_tags($content->content ?? ''));
        if ($wordCount < 300) {
            $issues[] = 'Content is too short (< 300 words)';
        }
        
        if (!preg_match('/<h[2-6]/', $content->content)) {
            $issues[] = 'Missing subheadings (H2-H3)';
        }
        
        if (!preg_match('/\b(links?|resources)\b/i', $content->content)) {
            $issues[] = 'No internal or external links';
        }
        
        if (empty($content->tags)) {
            $issues[] = 'No tags/keywords added';
        }

        return $issues;
    }

    protected function generateRecommendations(Collection $content, array $socialMetrics): Collection
    {
        $recommendations = collect();

        $seoService = $this->seoService;
        
        foreach ($content as $item) {
            $optimization = $seoService->optimizeContentForSeo($item);
            
            if (!empty($optimization['suggested_modifications'])) {
                foreach ($optimization['suggested_modifications'] as $suggestion) {
                    $recommendations->push([
                        'content_id' => $item->id,
                        'content_title' => $item->title,
                        'recommendation' => $suggestion,
                        'priority' => 'high',
                    ]);
                }
            }
        }

        $lowEngagementPlatforms = collect($socialMetrics['engagement_by_platform'] ?? [])
            ->filter(fn($data) => $data['avg_engagement'] < 50)
            ->keys()
            ->toArray();

        if (!empty($lowEngagementPlatforms)) {
            $recommendations->push([
                'content_id' => null,
                'content_title' => 'Platform Optimization',
                'recommendation' => 'Improve engagement on: ' . implode(', ', $lowEngagementPlatforms) . ' with better content format',
                'priority' => 'medium',
            ]);
        }

        return $recommendations->sortByDesc('priority');
    }

    public function generateContentGapAnalysis(Tenant $tenant): Collection
    {
        $competitorService = new CompetitorIntelligenceService();
        $competitorOpportunities = $competitorService->identifyContentGaps($tenant);
        
        $contentGaps = collect();
        
        foreach ($competitorOpportunities as $opportunity) {
            $contentGaps->push([
                'keyword' => $opportunity['keyword'],
                'content_type' => $opportunity['recommended_content_type'],
                'traffic_potential' => $opportunity['estimated_traffic_potential'],
                'opportunity_score' => $opportunity['opportunity_score'],
                'seo_title_suggestion' => $this->generateTitleSuggestion($opportunity['keyword']),
                'meta_description_suggestion' => $this->generateMetaDescriptionSuggestion($opportunity['keyword']),
            ]);
        }

        return $contentGaps->sortByDesc('opportunity_score');
    }

    protected function generateTitleSuggestion(string $keyword): string
    {
        return "How to Master " . $keyword . " in 2024: Complete Guide";
    }

    protected function generateMetaDescriptionSuggestion(string $keyword): string
    {
        return "Learn expert strategies for " . $keyword . ". Discover proven techniques to grow your business and improve results. Start today!";
    }

    public function generateGrowthForecast(Tenant $tenant, int $days = 90): array
    {
        $currentMetrics = $this->analyzeContentPerformance($tenant);
        
        $currentPosts = $currentMetrics['social_metrics']['total_posts'] ?? 0;
        $currentEngagement = $currentMetrics['social_metrics']['total_engagement'] ?? 0;
        
        $projectedPosts = $currentPosts * 1.5;
        $projectedEngagement = $currentEngagement * 2.0;
        
        return [
            'tenant_id' => $tenant->id,
            'forecast_period_days' => $days,
            'current_metrics' => [
                'posts' => $currentPosts,
                'engagement' => $currentEngagement,
            ],
            'projected_metrics' => [
                'posts' => round($projectedPosts),
                'engagement' => round($projectedEngagement),
            ],
            'growth_targets' => [
                'increase_posts_by' => 50,
                'increase_engagement_by' => 100,
            ],
            'recommendations' => [
                'Post 3-5 times per week across all platforms',
                'Focus on high-performing content types',
                'Engage with audience within first hour of posting',
                'Use trending hashtags and topics',
            ],
        ];
    }
}