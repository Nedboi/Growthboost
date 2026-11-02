<?php

namespace App\Services\AI\Workers;

use App\Models\Tenant;

class ContentWorker extends AIWorker
{
    protected string $workerName = 'content';

    public function handle(Tenant $tenant, array $data = []): array
    {
        $this->tenant = $tenant;

        $actions = [
            'generated_content' => $this->generateContent($tenant, $data),
            'content_optimization' => $this->optimizeContent($tenant),
            'content_planning' => $this->planContent($tenant),
        ];

        $this->updateMemory('content_last_generated', now()->toDateTimeString());

        return [
            'status' => 'success',
            'actions' => $actions,
            'recommendations' => $this->generateRecommendations($tenant, $actions),
        ];
    }

    protected function generateContent(Tenant $tenant, array $data): array
    {
        $content = $this->getTenantContent($tenant);
        $allContent = $content->pluck('content')->implode(' ');

        $seoService = new \App\Services\SEOServices\SeoOptimizationService();
        $keywords = $seoService->extractKeywords($allContent, 10);

        $topics = $data['topics'] ?? ['marketing', 'growth', 'strategy'];
        $generated = [];

        foreach ($topics as $topic) {
            $generated[] = [
                'topic' => $topic,
                'title' => "Mastering {$topic}: A Complete Guide",
                'content' => "This comprehensive guide covers everything you need to know about {$topic}...",
                'keywords' => $keywords,
            ];
        }

        return [
            'generated' => $generated,
            'count' => count($generated),
        ];
    }

    protected function optimizeContent(Tenant $tenant): array
    {
        $contents = $tenant->contents()->where('status', 'draft')->get();
        $optimized = [];

        foreach ($contents as $content) {
            $seoService = new \App\Services\SEOServices\SeoOptimizationService();
            $optimization = $seoService->optimizeContentForSeo($content);

            $optimized[] = [
                'content_id' => $content->id,
                'optimizations' => $optimization,
            ];
        }

        return ['optimized' => $optimized];
    }

    protected function planContent(Tenant $tenant): array
    {
        $seoService = new \App\Services\SEOServices\SeoOptimizationService();
        $topics = ['marketing strategy', 'content marketing', 'social media growth', 'SEO optimization'];

        $calendar = $seoService->generateContentCalendar(4, $topics);

        $plan = [];
        foreach ($calendar as $item) {
            $plan[] = [
                'date' => $item['date'],
                'topic' => $item['topic'],
                'type' => $item['type'],
                'keywords' => $item['keywords'],
            ];
        }

        return ['plan' => $plan];
    }

    protected function generateRecommendations(Tenant $tenant, array $actions): array
    {
        return [
            'Create a content calendar for the next 30 days',
            'Repurpose top-performing content into different formats',
            'Focus on content clusters around core topics',
            'Schedule content during peak engagement hours',
        ];
    }
}