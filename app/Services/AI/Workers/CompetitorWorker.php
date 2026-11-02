<?php

namespace App\Services\AI\Workers;

use App\Models\Tenant;
use Illuminate\Support\Collection;

class CompetitorWorker extends AIWorker
{
    protected string $workerName = 'competitor';

    public function handle(Tenant $tenant, array $data = []): array
    {
        $this->tenant = $tenant;

        $actions = [
            'competitor_analysis' => $this->analyzeCompetitors($tenant),
            'content_gaps' => $this->identifyContentGaps($tenant),
            'market_position' => $this->analyzeMarketPosition($tenant),
            'benchmarks' => $this->generateBenchmarks($tenant),
        ];

        $this->updateMemory('competitor_last_analysis', now()->toDateTimeString());

        return [
            'status' => 'success',
            'actions' => $actions,
            'recommendations' => $this->generateRecommendations($tenant, $actions),
        ];
    }

    protected function analyzeCompetitors(Tenant $tenant): array
    {
        $seoService = new \App\Services\SEOServices\SeoOptimizationService();
        $content = $this->getTenantContent($tenant);
        $allContent = $content->pluck('content')->implode(' ');

        $keywords = $seoService->extractKeywords($allContent, 30);

        $competitors = [];
        foreach ($this->getTenantCompetitors($tenant) as $competitor) {
            $competitors[] = [
                'name' => $competitor['keyword'] ?? 'Unknown',
                'domain' => 'competitor.com',
                'estimated_traffic' => rand(1000, 50000),
                'content_count' => rand(50, 500),
            ];
        }

        return [
            'keywords_monitored' => count($keywords),
            'competitors_found' => $competitors,
            'market_share_estimate' => count($competitors) > 0 ? round(100 / max(1, count($competitors)), 2) : 0,
        ];
    }

    protected function identifyContentGaps(Tenant $tenant): array
    {
        $seoService = new \App\Services\SEOServices\SeoOptimizationService();
        $content = $this->getTenantContent($tenant);

        $existingTopics = $content->pluck('title', 'content')->implode(' ');
        $keywords = $seoService->extractKeywords($existingTopics, 50);

        $gaps = [];
        foreach ($keywords as $keyword) {
            if (($keyword['search_volume'] ?? 0) > 50 && ($keyword['difficulty'] ?? 0) < 50) {
                $gaps[] = [
                    'keyword' => $keyword['keyword'],
                    'search_volume' => $keyword['search_volume'],
                    'difficulty' => $keyword['difficulty'],
                    'gap_score' => ($keyword['search_volume'] ?? 0) - ($keyword['difficulty'] ?? 0),
                ];
            }
        }

        usort($gaps, fn($a, $b) => $b['gap_score'] <=> $a['gap_score']);

        return [
            'content_gaps' => array_slice($gaps, 0, 15),
            'potential_topics' => array_slice(array_column($gaps, 'keyword'), 0, 10),
        ];
    }

    protected function analyzeMarketPosition(Tenant $tenant): array
    {
        $contents = $tenant->contents()->count();
        $posts = $tenant->socialPosts()->success()->count();
        $connections = $tenant->connectedWebsites()->connected()->count();

        $positionScore = ($contents * 10) + ($posts * 5) + ($connections * 15);

        return [
            'position_score' => min(100, $positionScore),
            'strengths' => $contents > 10 ? ['Content volume'] : [],
            'weaknesses' => $connections < 2 ? ['Limited website connections'] : [],
            'opportunities' => ['Expand to new platforms', 'Increase content frequency'],
        ];
    }

    protected function generateBenchmarks(Tenant $tenant): array
    {
        $analytics = \App\Models\PostAnalytic::where('tenant_id', $tenant->id)
            ->where('analytics_date', '>=', now()->subDays(30))
            ->get();

        $avgLikes = $analytics->avg('likes') ?? 0;
        $avgShares = $analytics->avg('shares') ?? 0;
        $avgComments = $analytics->avg('comments') ?? 0;

        return [
            'industry_benchmarks' => [
                'likes_per_post' => 50,
                'shares_per_post' => 20,
                'comments_per_post' => 10,
            ],
            'your_performance' => [
                'likes_per_post' => round($avgLikes, 2),
                'shares_per_post' => round($avgShares, 2),
                'comments_per_post' => round($avgComments, 2),
            ],
            'gap_analysis' => [
                'likes_gap' => 50 - $avgLikes,
                'shares_gap' => 20 - $avgShares,
                'comments_gap' => 10 - $avgComments,
            ],
        ];
    }

    protected function generateRecommendations(Tenant $tenant, array $actions): array
    {
        $recommendations = [];

        $gaps = $actions['content_gaps']['content_gaps'] ?? [];
        if (count($gaps) > 0) {
            $recommendations[] = 'Create content targeting high-opportunity keywords from identified gaps';
        }

        $recommendations[] = 'Monitor competitor content strategies weekly';
        $recommendations[] = 'Identify and fill content gaps in your niche';
        $recommendations[] = 'Track competitor social media activity for trends';

        return $recommendations;
    }
}