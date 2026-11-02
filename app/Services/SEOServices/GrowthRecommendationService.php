<?php

namespace App\Services\SEOServices;

use App\Models\Tenant;
use Illuminate\Support\Collection;

class GrowthRecommendationService
{
    protected SeoOptimizationService $seoService;
    protected ContentCalendarService $calendarService;
    protected CompetitorIntelligenceService $competitorService;
    protected ContentPerformanceAnalyzer $performanceAnalyzer;

    public function __construct(
        SeoOptimizationService $seoService,
        ContentCalendarService $calendarService,
        CompetitorIntelligenceService $competitorService,
        ContentPerformanceAnalyzer $performanceAnalyzer
    ) {
        $this->seoService = $seoService;
        $this->calendarService = $calendarService;
        $this->competitorService = $competitorService;
        $this->performanceAnalyzer = $performanceAnalyzer;
    }

    public function generateGrowthReport(Tenant $tenant): array
    {
        $seoAudit = $this->seoService->performSeoAudit($tenant);
        $contentPerformance = $this->performanceAnalyzer->analyzeContentPerformance($tenant);
        $competitorAnalysis = $this->competitorService->generateCompetitiveReport($tenant);
        $contentGaps = $this->performanceAnalyzer->generateContentGapAnalysis($tenant);
        
        $calendar = $this->calendarService->generateOptimizedCalendar($tenant, 2);

        $report = [
            'tenant_id' => $tenant->id,
            'generated_at' => now()->toDateTimeString(),
            'executive_summary' => $this->generateExecutiveSummary($seoAudit, $contentPerformance, $competitorAnalysis),
            'seo_audit' => $seoAudit,
            'content_performance' => $contentPerformance,
            'competitor_analysis' => $competitorAnalysis,
            'content_gaps' => [
                'high_priority' => $contentGaps->take(5)->toArray(),
                'medium_priority' => $contentGaps->take(10, 5)->toArray(),
            ],
            'content_calendar' => [
                'next_30_days' => $calendar->take(10)->toArray(),
                'estimated_impact' => $this->estimateCalendarImpact($calendar),
            ],
            'action_plan' => $this->generateActionPlan($seoAudit, $contentPerformance, $competitorAnalysis, $contentGaps),
            'growth_forecast' => $this->performanceAnalyzer->generateGrowthForecast($tenant),
        ];

        return $report;
    }

    protected function generateExecutiveSummary(array $seoAudit, array $performance, array $competitors): array
    {
        $score = $seoAudit['overall_score'] ?? 0;
        $contentCount = $performance['content_metrics']['total_content'] ?? 0;
        $engagement = $performance['social_metrics']['total_engagement'] ?? 0;
        
        $healthScore = round(($score + min(100, $contentCount * 10) + min(100, $engagement / 10)) / 3);

        return [
            'health_score' => $healthScore,
            'status' => $healthScore >= 80 ? 'excellent' : ($healthScore >= 50 ? 'good' : 'needs_improvement'),
            'key_metrics' => [
                'seo_score' => $score,
                'content_count' => $contentCount,
                'total_engagement' => $engagement,
                'competitors_analyzed' => $competitors['summary']['total_competitors_analyzed'] ?? 0,
            ],
            'quick_wins' => $this->identifyQuickWins($seoAudit, $performance),
        ];
    }

    protected function identifyQuickWins(array $seoAudit, array $performance): Collection
    {
        $wins = collect();

        if (($seoAudit['overall_score'] ?? 0) < 60) {
            $wins->push('Complete SEO audit and fix critical issues');
        }

        if (($performance['content_metrics']['total_content'] ?? 0) < 5) {
            $wins->push('Create 5 high-quality pieces of content');
        }

        if (($performance['social_metrics']['total_posts'] ?? 0) < 10) {
            $wins->push('Publish 10 social posts to establish presence');
        }

        $wins->push('Connect at least 2 social media accounts');
        $wins->push('Set up content calendar for next 30 days');

        return $wins->take(5);
    }

    protected function estimateCalendarImpact(Collection $calendar): array
    {
        $totalPosts = $calendar->count();
        $socialPosts = $calendar->filter(fn($item) => $item['type'] === 'social')->count();
        $blogPosts = $calendar->filter(fn($item) => $item['type'] === 'blog')->count();
        
        return [
            'total_posts_scheduled' => $totalPosts,
            'social_posts' => $socialPosts,
            'blog_posts' => $blogPosts,
            'estimated_reach' => $totalPosts * 500,
            'estimated_engagement' => $totalPosts * 50,
        ];
    }

    protected function generateActionPlan(array $seoAudit, array $performance, array $competitors, Collection $gaps): Collection
    {
        $actions = collect();

        foreach ($seoAudit['issues'] ?? [] as $issue) {
            $actions->push([
                'category' => 'seo',
                'task' => $issue,
                'priority' => 'high',
                'estimated_time' => '1-2 hours',
            ]);
        }

        foreach ($gaps->take(3) as $gap) {
            $actions->push([
                'category' => 'content',
                'task' => "Create content about: {$gap['keyword']}",
                'priority' => 'high',
                'estimated_time' => '4-8 hours',
                'keywords' => $gap['keyword'],
            ]);
        }

        foreach ($competitors['opportunities'] ?? [] as $opportunity) {
            if ($opportunity['priority'] === 'high') {
                $actions->push([
                    'category' => 'competitor',
                    'task' => $opportunity['description'],
                    'priority' => 'high',
                    'estimated_time' => '2-4 hours',
                ]);
            }
        }

        $actions = $actions->sortByDesc(fn($action) => $action['priority'] === 'high' ? 2 : ($action['priority'] === 'medium' ? 1 : 0));

        return $actions->take(15);
    }

    public function getDailyGrowthTasks(Tenant $tenant): Collection
    {
        $tasks = collect();
        
        $tasks->push([
            'category' => 'publishing',
            'task' => 'Publish 1-2 social media posts',
            'platforms' => ['facebook', 'twitter', 'linkedin'],
            'time_estimate' => '30 minutes',
        ]);

        $tasks->push([
            'category' => 'seo',
            'task' => 'Optimize meta tags for 1 piece of content',
            'time_estimate' => '15 minutes',
        ]);

        $competitorService = new CompetitorIntelligenceService();
        $competitors = $competitorService->analyzeCompetitors($tenant, 3);
        
        $tasks->push([
            'category' => 'competitor',
            'task' => 'Review top competitor content strategy',
            'competitor' => $competitors->first()['domain'] ?? null,
            'time_estimate' => '20 minutes',
        ]);

        $tasks->push([
            'category' => 'analytics',
            'task' => 'Review content performance and engagement',
            'time_estimate' => '15 minutes',
        ]);

        return $tasks;
    }

    public function getWeeklyGrowthGoals(Tenant $tenant): array
    {
        return [
            'posts_to_publish' => 7,
            'new_keywords_to_target' => 10,
            'backlinks_to_build' => 3,
            'engagement_to_achieve' => 350,
            'new_followers_to_gain' => 50,
            'content_pieces_to_create' => 2,
        ];
    }

    public function getMonthlyGrowthTargets(Tenant $tenant): array
    {
        return [
            'total_posts' => 30,
            'organic_traffic_increase' => 25,
            'engagement_rate_improvement' => 15,
            'new_backlinks' => 15,
            'keyword_rankings' => 10,
            'conversion_rate_improvement' => 10,
        ];
    }

    public function generateGrowthScore(Tenant $tenant): array
    {
        $report = $this->generateGrowthReport($tenant);
        
        $scores = [
            'seo' => $report['seo_audit']['overall_score'] ?? 0,
            'content' => min(100, ($report['content_performance']['content_metrics']['total_content'] ?? 0) * 10),
            'social' => min(100, ($report['social_metrics']['total_engagement'] ?? 0) / 10),
            'competitor' => 100 - ($report['competitor_analysis']['summary']['average_domain_authority'] ?? 50),
            'calendar' => min(100, ($report['content_calendar']['next_30_days']['total_posts_scheduled'] ?? 0) * 10),
        ];

        $overall = array_sum($scores) / count($scores);

        return [
            'scores' => $scores,
            'overall_score' => round($overall),
            'grade' => $overall >= 90 ? 'A+' : ($overall >= 80 ? 'A' : ($overall >= 70 ? 'B' : ($overall >= 60 ? 'C' : 'D'))),
            'improvement_areas' => $this->identifyImprovementAreas($scores),
        ];
    }

    protected function identifyImprovementAreas(array $scores): Collection
    {
        $areas = collect();
        
        foreach ($scores as $area => $score) {
            if ($score < 70) {
                $areas->push([
                    'area' => $area,
                    'current_score' => $score,
                    'target_score' => 70,
                    'gap' => 70 - $score,
                ]);
            }
        }

        return $areas->sortBy('gap');
    }
}