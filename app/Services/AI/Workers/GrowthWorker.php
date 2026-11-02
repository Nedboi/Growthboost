<?php

namespace App\Services\AI\Workers;

use App\Models\Tenant;
use App\Models\SeoAudit;
use App\Models\GrowthReport;
use Illuminate\Support\Collection;

class GrowthWorker extends AIWorker
{
    protected string $workerName = 'growth';

    public function handle(Tenant $tenant, array $data = []): array
    {
        $this->tenant = $tenant;

        $actions = [
            'growth_analysis' => $this->analyzeGrowth($tenant),
            'opportunities' => $this->identifyOpportunities($tenant),
            'strategy' => $this->generateStrategy($tenant),
            'report' => $this->generateReport($tenant),
        ];

        $this->updateMemory('growth_last_analysis', now()->toDateTimeString());

        return [
            'status' => 'success',
            'actions' => $actions,
            'recommendations' => $this->generateRecommendations($tenant, $actions),
        ];
    }

    protected function analyzeGrowth(Tenant $tenant): array
    {
        $contents = $tenant->contents()->count();
        $posts = $tenant->socialPosts()->success()->count();
        $connections = $tenant->connectedWebsites()->connected()->count();
        $accounts = $tenant->socialAccounts()->where('is_connected', 1)->count();

        $score = ($contents * 10) + ($posts * 5) + ($connections * 15) + ($accounts * 10);
        $maxScore = 1000;

        return [
            'score' => min(100, round(($score / $maxScore) * 100)),
            'metrics' => [
                'contents' => $contents,
                'social_posts' => $posts,
                'website_connections' => $connections,
                'social_accounts' => $accounts,
            ],
        ];
    }

    protected function identifyOpportunities(Tenant $tenant): array
    {
        $seoService = new \App\Services\SEOServices\SeoOptimizationService();
        $content = $this->getTenantContent($tenant);
        $allContent = $content->pluck('content')->implode(' ');

        $keywords = $seoService->extractKeywords($allContent, 20);
        $competitors = $this->getTenantCompetitors($tenant);

        $opportunities = [];
        foreach ($keywords as $keyword) {
            $opportunities[] = [
                'keyword' => $keyword['keyword'],
                'search_volume' => $keyword['search_volume'],
                'difficulty' => $keyword['difficulty'],
                'opportunity_score' => $keyword['search_volume'] - $keyword['difficulty'],
            ];
        }

        usort($opportunities, fn($a, $b) => $b['opportunity_score'] <=> $a['opportunity_score']);

        return [
            'keyword_opportunities' => array_slice($opportunities, 0, 10),
            'competitor_insights' => $competitors->take(5)->toArray(),
        ];
    }

    protected function generateStrategy(Tenant $tenant): array
    {
        $seoService = new \App\Services\SEOServices\SeoOptimizationService();
        $calendar = $seoService->generateContentCalendar(4);

        $strategy = [
            'content_strategy' => $calendar->take(10)->toArray(),
            'growth_hacks' => [
                'Repurpose top content into different formats',
                'Leverage user-generated content',
                'Create content clusters around trending topics',
                'Optimize for featured snippets',
            ],
            'automation_opportunities' => [
                'Schedule social media posts',
                'Automate email newsletters',
                'Set up content recycling rules',
            ],
        ];

        return $strategy;
    }

    protected function generateReport(Tenant $tenant): array
    {
        $growth = $this->analyzeGrowth($tenant);
        $opportunities = $this->identifyOpportunities($tenant);

        $report = GrowthReport::create([
            'tenant_id' => $tenant->id,
            'report_date' => now(),
            'growth_score' => $growth['score'],
            'metrics' => json_encode($growth['metrics']),
            'recommendations' => json_encode([]),
        ]);

        return [
            'report_id' => $report->id,
            'growth_score' => $growth['score'],
            'generated_at' => now()->toDateTimeString(),
        ];
    }

    protected function generateRecommendations(Tenant $tenant, array $actions): array
    {
        $recommendations = [];

        $growth = $actions['growth_analysis']['score'] ?? 0;
        if ($growth < 50) {
            $recommendations[] = 'Focus on basic setup: connect websites, add social accounts, and publish content';
        }

        $recommendations[] = 'Create a 30-day content plan based on keyword opportunities';
        $recommendations[] = 'Focus on 3-5 core topics for content clustering';
        $recommendations[] = 'Track and optimize top-performing content weekly';

        return $recommendations;
    }
}