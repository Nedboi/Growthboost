<?php

namespace App\Services;

use App\Models\AnalyticsEvent;
use App\Models\EngagementMetric;
use App\Models\PostAnalytic;
use Illuminate\Support\Collection;

class AnalyticsService
{
    public function recordEvent(
        int $tenantId,
        string $eventType,
        int $value = 1,
        ?string $platform = null,
        ?int $userId = null,
        ?int $resourceId = null,
        ?string $resourceType = null,
        array $metadata = []
    ): AnalyticsEvent {
        return AnalyticsEvent::create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'event_type' => $eventType,
            'platform' => $platform,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'value' => $value,
            'metadata' => $metadata,
            'recorded_at' => now(),
        ]);
    }

    public function recordPostAnalytics(
        int $tenantId,
        string $platform,
        int $impressions = 0,
        int $likes = 0,
        int $shares = 0,
        int $comments = 0,
        int $clicks = 0
    ): PostAnalytic {
        return PostAnalytic::create([
            'tenant_id' => $tenantId,
            'platform' => $platform,
            'impressions' => $impressions,
            'likes' => $likes,
            'shares' => $shares,
            'comments' => $comments,
            'clicks' => $clicks,
            'analytics_date' => now(),
        ]);
    }

    public function getPostsPublished(int $tenantId, int $days = 30): int
    {
        return AnalyticsEvent::where('tenant_id', $tenantId)
            ->where('event_type', 'post_published')
            ->where('recorded_at', '>=', now()->subDays($days))
            ->sum('value');
    }

    public function getClicks(int $tenantId, int $days = 30): int
    {
        return AnalyticsEvent::where('tenant_id', $tenantId)
            ->where('event_type', 'click')
            ->where('recorded_at', '>=', now()->subDays($days))
            ->sum('value');
    }

    public function getEngagement(int $tenantId, int $days = 30): array
    {
        $analytics = PostAnalytic::where('tenant_id', $tenantId)
            ->where('analytics_date', '>=', now()->subDays($days))
            ->get();

        return [
            'total_likes' => $analytics->sum('likes'),
            'total_shares' => $analytics->sum('shares'),
            'total_comments' => $analytics->sum('comments'),
            'total_impressions' => $analytics->sum('impressions'),
            'engagement_rate' => $this->calculateEngagementRate($analytics),
        ];
    }

    public function getFollowersGrowth(int $tenantId, int $days = 30): Collection
    {
        return EngagementMetric::where('tenant_id', $tenantId)
            ->where('metric_type', 'followers_growth')
            ->where('metric_date', '>=', now()->subDays($days))
            ->orderBy('metric_date')
            ->get();
    }

    public function getTopPerformingContent(int $tenantId, int $limit = 10): Collection
    {
        return PostAnalytic::where('tenant_id', $tenantId)
            ->orderByDesc('likes')
            ->orderByDesc('shares')
            ->limit($limit)
            ->get();
    }

    public function getBestPostingTime(int $tenantId): array
    {
        $analytics = PostAnalytic::where('tenant_id', $tenantId)
            ->whereNotNull('analytics_date')
            ->get();

        $hourlyEngagement = [];

        foreach ($analytics as $analytic) {
            $hour = $analytic->created_at->hour;
            $hourlyEngagement[$hour] = ($hourlyEngagement[$hour] ?? 0) + $analytic->likes + $analytic->shares;
        }

        arsort($hourlyEngagement);

        return array_slice($hourlyEngagement, 0, 5, true);
    }

    protected function calculateEngagementRate(Collection $analytics): float
    {
        $totalImpressions = $analytics->sum('impressions');
        $totalEngagements = $analytics->sum('likes') + $analytics->sum('shares') + $analytics->sum('comments');

        return $totalImpressions > 0 ? round(($totalEngagements / $totalImpressions) * 100, 2) : 0;
    }

    public function getDashboardStats(int $tenantId): array
    {
        return [
            'posts_published' => $this->getPostsPublished($tenantId),
            'total_clicks' => $this->getClicks($tenantId),
            'engagement' => $this->getEngagement($tenantId),
            'followers_growth' => $this->getFollowersGrowth($tenantId),
            'top_content' => $this->getTopPerformingContent($tenantId),
            'best_posting_time' => $this->getBestPostingTime($tenantId),
        ];
    }
}
