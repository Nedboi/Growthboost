<?php

namespace App\Services\AI\Workers;

use App\Models\Tenant;

class QualityWorker extends AIWorker
{
    protected string $workerName = 'quality';

    public function handle(Tenant $tenant, array $data = []): array
    {
        $this->tenant = $tenant;

        $actions = [
            'content_quality' => $this->assessContentQuality($tenant),
            'seo_quality' => $this->assessSeoQuality($tenant),
            'engagement_quality' => $this->assessEngagementQuality($tenant),
            'improvements' => $this->identifyImprovements($tenant),
        ];

        $this->updateMemory('quality_last_assessment', now()->toDateTimeString());

        return [
            'status' => 'success',
            'actions' => $actions,
            'recommendations' => $this->generateRecommendations($tenant, $actions),
        ];
    }

    protected function assessContentQuality(Tenant $tenant): array
    {
        $contents = $tenant->contents()->get();
        $scores = [];
        $avgScore = 0;

        foreach ($contents as $content) {
            $wordCount = str_word_count(strip_tags($content->content));
            $score = min(100, $wordCount / 10);

            $scores[] = [
                'content_id' => $content->id,
                'title' => $content->title,
                'quality_score' => $score,
                'word_count' => $wordCount,
            ];

            $avgScore += $score;
        }

        $avgScore = $contents->count() > 0 ? $avgScore / $contents->count() : 0;

        return [
            'scores' => $scores,
            'average_quality' => round($avgScore, 2),
            'needs_improvement' => $avgScore < 70,
        ];
    }

    protected function assessSeoQuality(Tenant $tenant): array
    {
        $seoService = new \App\Services\SEOServices\SeoOptimizationService();
        $audit = $seoService->performSeoAudit($tenant);

        return [
            'overall_score' => $audit['overall_score'],
            'on_page_seo' => $audit['overall_score'] > 50 ? 'Good' : 'Needs Improvement',
            'technical_seo' => 'Pending analysis',
            'content_seo' => $audit['overall_score'] > 60 ? 'Good' : 'Needs Optimization',
        ];
    }

    protected function assessEngagementQuality(Tenant $tenant): array
    {
        $analytics = \App\Models\PostAnalytic::where('tenant_id', $tenant->id)
            ->where('analytics_date', '>=', now()->subDays(30))
            ->get();

        $totalImpressions = $analytics->sum('impressions');
        $totalEngagement = $analytics->sum('likes') + $analytics->sum('shares') + $analytics->sum('comments');

        $engagementRate = $totalImpressions > 0
            ? round(($totalEngagement / $totalImpressions) * 100, 2)
            : 0;

        return [
            'engagement_rate' => $engagementRate,
            'quality_score' => min(100, $engagementRate * 10),
            'rating' => $engagementRate > 5 ? 'High' : ($engagementRate > 2 ? 'Medium' : 'Low'),
        ];
    }

    protected function identifyImprovements(Tenant $tenant): array
    {
        $improvements = [];

        $contents = $tenant->contents()->count();
        if ($contents < 10) {
            $improvements[] = 'Create more content for better SEO';
        }

        $websites = $tenant->connectedWebsites()->connected()->count();
        if ($websites < 2) {
            $improvements[] = 'Connect more websites';
        }

        $accounts = $tenant->socialAccounts()->where('is_connected', 1)->count();
        if ($accounts < 3) {
            $improvements[] = 'Connect more social accounts';
        }

        $improvements[] = 'Improve content quality and length';
        $improvements[] = 'Optimize images and media';
        $improvements[] = 'Add internal linking';

        return $improvements;
    }

    protected function generateRecommendations(Tenant $tenant, array $actions): array
    {
        return [
            'Improve content quality with more detailed, valuable information',
            'Optimize meta tags and titles for SEO',
            'Add high-quality images and media to content',
            'Implement internal linking strategy',
            'Regular quality audits and updates',
        ];
    }
}