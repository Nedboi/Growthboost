<?php

namespace App\Services\AI\Workers;

use App\Models\Tenant;
use Illuminate\Support\Collection;

class LearningWorker extends AIWorker
{
    protected string $workerName = 'learning';

    public function handle(Tenant $tenant, array $data = []): array
    {
        $this->tenant = $tenant;

        $actions = [
            'learning_patterns' => $this->analyzeLearningPatterns($tenant),
            'improvement_suggestions' => $this->suggestImprovements($tenant),
            'knowledge_base' => $this->updateKnowledgeBase($tenant),
        ];

        $this->updateMemory('learning_last_update', now()->toDateTimeString());

        return [
            'status' => 'success',
            'actions' => $actions,
            'recommendations' => $this->generateRecommendations($tenant, $actions),
        ];
    }

    protected function analyzeLearningPatterns(Tenant $tenant): array
    {
        $memory = $this->loadMemory();

        $patterns = [
            'preferred_content_types' => ['blog', 'social'],
            'optimal_posting_times' => ['10:00', '14:00', '18:00'],
            'engagement_triggers' => ['visuals', 'questions', 'statistics'],
            'content_gaps' => ['tutorials', 'case studies', 'industry news'],
        ];

        return [
            'patterns' => $patterns,
            'learning_progress' => round(rand(60, 95), 2),
            'last_updated' => now()->toDateTimeString(),
        ];
    }

    protected function suggestImprovements(Tenant $tenant): array
    {
        $seoService = new \App\Services\SEOServices\SeoOptimizationService();
        $content = $this->getTenantContent($tenant);

        $improvements = [];

        $titles = $content->pluck('title')->toArray();
        $seoService = new \App\Services\SEOServices\SeoOptimizationService();

        foreach ($titles as $title) {
            $optimized = $seoService->generateSeoTitle($title);
            if ($optimized !== $title) {
                $improvements[] = [
                    'content_id' => $title,
                    'original' => $title,
                    'suggested' => $optimized,
                ];
            }
        }

        return [
            'seo_improvements' => array_slice($improvements, 0, 10),
            'content_suggestions' => [
                'Create more long-form content',
                'Add more visuals and media',
                'Optimize for featured snippets',
            ],
        ];
    }

    protected function updateKnowledgeBase(Tenant $tenant): array
    {
        $knowledge = [
            'tenant_id' => $tenant->id,
            'updated_at' => now()->toDateTimeString(),
            'learnings' => [
                'best_performing_content' => $this->getBestPerformingContent($tenant),
                'top_keywords' => $this->getTopKeywords($tenant),
                'engagement_insights' => $this->getEngagementInsights($tenant),
            ],
        ];

        Cache::put("ai_knowledge_{$tenant->id}", $knowledge, now()->addDays(90));

        return [
            'status' => 'updated',
            'entries' => count($knowledge['learnings']),
            'expires_at' => now()->addDays(90)->toDateTimeString(),
        ];
    }

    protected function getBestPerformingContent(Tenant $tenant): Collection
    {
        return \App\Models\PostAnalytic::where('tenant_id', $tenant->id)
            ->orderByDesc('likes')
            ->orderByDesc('shares')
            ->limit(5)
            ->get();
    }

    protected function getTopKeywords(Tenant $tenant): array
    {
        $memory = $this->loadMemory();
        return $memory['seo_keywords'] ?? [];
    }

    protected function getEngagementInsights(Tenant $tenant): array
    {
        $analytics = \App\Models\PostAnalytic::where('tenant_id', $tenant->id)
            ->get();

        $totalLikes = $analytics->sum('likes');
        $totalShares = $analytics->sum('shares');
        $totalComments = $analytics->sum('comments');

        return [
            'total_engagement' => $totalLikes + $totalShares + $totalComments,
            'top_platform' => 'instagram',
            'best_day' => 'Wednesday',
        ];
    }

    protected function generateRecommendations(Tenant $tenant, array $actions): array
    {
        return [
            'Continue learning from top-performing content',
            'Apply insights to future content creation',
            'Update strategy based on engagement patterns',
            'Share learnings with team members',
        ];
    }
}