<?php

namespace App\Services\AI\Workers;

use App\Models\Tenant;
use App\Models\SocialPost;
use Illuminate\Support\Collection;

class SmoWorker extends AIWorker
{
    protected string $workerName = 'smo';

    public function handle(Tenant $tenant, array $data = []): array
    {
        $this->tenant = $tenant;
        
        $actions = [
            'hashtags' => $this->generateHashtags($tenant),
            'captions' => $this->optimizeCaptions($tenant),
            'scheduling' => $this->optimizeSchedule($tenant),
            'trends' => $this->analyzeTrends($tenant),
            'engagement' => $this->analyzeEngagement($tenant),
        ];

        $this->updateMemory('smo_last_analysis', now()->toDateTimeString());

        return [
            'status' => 'success',
            'actions' => $actions,
            'recommendations' => $this->generateRecommendations($tenant, $actions),
        ];
    }

    protected function generateHashtags(Tenant $tenant): array
    {
        $content = $this->getTenantContent($tenant);
        $allContent = $content->pluck('content')->implode(' ');
        
        $seoService = new \App\Services\SEOServices\SeoOptimizationService();
        $keywords = $seoService->extractKeywords($allContent, 15);
        
        $hashtags = [];
        foreach ($keywords as $keyword) {
            $hashtags[] = '#' . str_replace(' ', '', $keyword['keyword']);
        }

        $platformHashtags = [
            'instagram' => ['#business', '#marketing', '#growth', '#digitalmarketing'],
            'facebook' => ['#business', '#marketing', '#growth'],
            'linkedin' => ['#business', '#marketing', '#leadership'],
            'twitter' => ['#marketing', '#growth', '#digital'],
        ];

        return [
            'generated' => $hashtags,
            'by_platform' => $platformHashtags,
            'total' => count($hashtags),
        ];
    }

    protected function optimizeCaptions(Tenant $tenant): array
    {
        $posts = SocialPost::where('user_id', $tenant->users()->first()?->id)->get();
        $captions = [];

        foreach ($posts as $post) {
            $platforms = ['facebook', 'instagram', 'twitter', 'linkedin'];
            
            foreach ($platforms as $platform) {
                $caption = $this->generateCaption($post->content, $platform);
                $captions[] = [
                    'content_id' => $post->id,
                    'platform' => $platform,
                    'caption' => $caption,
                ];
            }
        }

        return ['captions' => $captions];
    }

    protected function generateCaption(string $content, string $platform): string
    {
        $templates = [
            'facebook' => "🚀 {$content} - Ready to grow your business? Learn more!",
            'instagram' => "✨ {$content}\n\nSwipe to discover how we're transforming businesses!\n#BusinessGrowth #MarketingTips #DigitalTransformation",
            'twitter' => "{$content} | Growth tip: Focus on quality over quantity. #Marketing #GrowthHacking",
            'linkedin' => "Industry insight: {$content}.\n\nHere's what you need to know about modern marketing strategies. [thread] #BusinessStrategy #Leadership",
        ];

        return $templates[$platform] ?? $content;
    }

    protected function optimizeSchedule(Tenant $tenant): array
    {
        $accounts = $tenant->socialAccounts()->where('is_connected', 1)->get();
        $schedule = [];

        foreach ($accounts as $account) {
            $platform = $account->platform->slug ?? 'unknown';
            $bestTimes = $this->getOptimalPostingTime($tenant, $platform);
            
            $schedule[] = [
                'platform' => $platform,
                'best_times' => $bestTimes,
                'recommended_frequency' => '3-5 times per week',
            ];
        }

        return ['schedule' => $schedule];
    }

    protected function analyzeTrends(Tenant $tenant): array
    {
        $trends = [
            'hashtags' => ['#BusinessGrowth', '#DigitalMarketing', '#AI', '#MarketingTips'],
            'topics' => ['AI in marketing', 'content strategy', 'social commerce', 'customer retention'],
            'platforms_trending' => ['tiktok', 'instagram', 'linkedin'],
        ];

        $this->updateMemory('smo_trends', $trends);

        return [
            'current_trends' => $trends,
            'opportunities' => $this->identifyTrendOpportunities($trends),
        ];
    }

    protected function identifyTrendOpportunities(array $trends): array
    {
        $opportunities = [];

        foreach ($trends['topics'] as $topic) {
            $opportunities[] = [
                'topic' => $topic,
                'content_type' => 'blog-post',
                'keywords' => explode(' ', $topic),
            ];
        }

        return $opportunities;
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
            'top_performing' => $this->getTopPerformingContent($tenant, 5),
        ];
    }

    protected function generateRecommendations(Tenant $tenant, array $actions): array
    {
        $recommendations = [];

        $engagement = $actions['engagement'] ?? [];
        if (($engagement['engagement_rate'] ?? 0) < 3) {
            $recommendations[] = 'Improve engagement rate by adding more visuals and CTAs';
        }

        $recommendations[] = 'Post consistently across all connected platforms';
        $recommendations[] = 'Use trending hashtags to increase reach';
        $recommendations[] = 'Engage with comments within first hour of posting';
        $recommendations[] = 'Create platform-specific content variations';

        return $recommendations;
    }
}