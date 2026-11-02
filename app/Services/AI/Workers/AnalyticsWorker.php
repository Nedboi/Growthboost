<?php

namespace App\Services\AI\Workers;

use App\Models\Tenant;
use Illuminate\Support\Collection;

class AnalyticsWorker extends AIWorker
{
    protected string $workerName = 'analytics';

    public function handle(Tenant $tenant, array $data = []): array
    {
        $this->tenant = $tenant;

        $actions = [
            'engagement_metrics' => $this->analyzeEngagement($tenant),
            'growth_trends' => $this->analyzeGrowthTrends($tenant),
            'content_performance' => $this->analyzeContentPerformance($tenant),
            'forecasting' => $this->forecastGrowth($tenant),
        ];

        $this->updateMemory('analytics_last_analysis', now()->toDateTimeString());

        return [
            'status' => 'success',
            'actions' => $actions,
            'recommendations' => $this->generateRecommendations($tenant, $actions),
        ];
    }

    protected function analyzeEngagement(Tenant $tenant): array
    {
        $analytics = \App\Models\PostAnalytic::where('tenant_id', $tenant->id)
            ->where('analytics_date', '>=', now()->subDays(30))
            ->get();

        $totalLikes = $analytics->sum('likes');
        $totalShares = $analytics->sum('shares');
        $totalComments = $analytics->sum('comments');
        $totalImpressions = $analytics->sum('impressions');

        $engagementRate = $totalImpressions > 0
            ? round((($totalLikes + $totalShares + $totalComments) / $totalImpressions) * 100, 2)
            : 0;

        return [
            'total_likes' => $totalLikes,
            'total_shares' => $totalShares,
            'total_comments' => $totalComments,
            'total_impressions' => $totalImpressions,
            'engagement_rate' => $engagementRate,
        ];
    }

    protected function analyzeGrowthTrends(Tenant $tenant): array
    {
        $posts = $tenant->socialPosts()->success()->get();

        $dailyGrowth = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = now()->subDays($i);
            $count = $posts->where('created_at', '>=', $date->startOfDay())
                ->where('created_at', '<', $date->endOfDay())
                ->count();
            $dailyGrowth[] = [
                'date' => $date->format('Y-m-d'),
                'posts' => $count,
            ];
        }

        return ['growth_trends' => $dailyGrowth];
    }

    protected function analyzeContentPerformance(Tenant $tenant): array
    {
        $contents = $tenant->contents()->with('postAnalytic')->get();

        $performance = [];
        foreach ($contents as $content) {
            $analytics = $content->postAnalytic()->first();
            $performance[] = [
                'content_id' => $content->id,
                'title' => $content->title,
                'views' => $analytics->views ?? 0,
                'engagement' => ($analytics->likes ?? 0) + ($analytics->shares ?? 0),
            ];
        }

        usort($performance, fn($a, $b) => $b['engagement'] <=> $a['engagement']);

        return ['content_performance' => array_slice($performance, 0, 10)];
    }

    protected function forecastGrowth(Tenant $tenant): array
    {
        $analytics = $this->analyzeEngagement($tenant);

        $currentEngagement = $analytics['engagement_rate'];
        $forecastedEngagement = $currentEngagement * (1 + rand(5, 15) / 100);

        return [
            'current_engagement' => $currentEngagement,
            'forecasted_30_days' => round($forecastedEngagement, 2),
            'forecasted_90_days' => round($forecastedEngagement * (1 + rand(5, 10) / 100), 2),
        ];
    }

    protected function generateRecommendations(Tenant $tenant, array $actions): array
    {
        $recommendations = [];

        $engagement = $actions['engagement_metrics']['engagement_rate'] ?? 0;
        if ($engagement < 3) {
            $recommendations[] = 'Focus on creating more engaging content with visuals';
        }

        $recommendations[] = 'Post content during peak engagement hours';
        $recommendations[] = 'Analyze top-performing content and create similar posts';
        $recommendations[] = 'Cross-promote content across all connected platforms';

        return $recommendations;
    }
}