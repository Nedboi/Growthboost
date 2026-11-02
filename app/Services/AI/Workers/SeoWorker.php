<?php

namespace App\Services\AI\Workers;

use App\Models\Tenant;
use App\Services\SEOServices\SeoOptimizationService;
use Illuminate\Support\Collection;

class SeoWorker extends AIWorker
{
    protected string $workerName = 'seo';
    protected SeoOptimizationService $seoService;

    public function __construct()
    {
        parent::__construct();
        $this->seoService = new SeoOptimizationService();
    }

    public function handle(Tenant $tenant, array $data = []): array
    {
        $this->tenant = $tenant;
        
        $actions = [
            'audit' => $this->performSeoAudit($tenant),
            'keywords' => $this->extractKeywords($tenant),
            'titles' => $this->optimizeTitles($tenant),
            'meta_descriptions' => $this->optimizeMetaDescriptions($tenant),
            'content_clusters' => $this->generateContentClusters($tenant),
            'faqs' => $this->generateFaqs($tenant),
        ];

        $this->updateMemory('seo_last_audit', now()->toDateTimeString());
        $this->updateMemory('seo_keywords', $actions['keywords']['keywords'] ?? []);

        return [
            'status' => 'success',
            'actions' => $actions,
            'recommendations' => $this->generateRecommendations($tenant, $actions),
        ];
    }

    protected function performSeoAudit(Tenant $tenant): array
    {
        $audit = $this->seoService->performSeoAudit($tenant);
        
        return [
            'overall_score' => $audit['overall_score'],
            'issues' => $audit['issues'],
            'strengths' => $audit['strengths'],
            'recommendations' => $audit['recommendations'],
        ];
    }

    protected function extractKeywords(Tenant $tenant): array
    {
        $content = $this->getTenantContent($tenant);
        $allContent = $content->pluck('content')->implode(' ');
        
        $keywords = $this->seoService->extractKeywords($allContent, 20);
        
        return [
            'keywords' => $keywords,
            'count' => count($keywords),
        ];
    }

    protected function optimizeTitles(Tenant $tenant): array
    {
        $content = $this->getTenantContent($tenant);
        $titles = [];

        foreach ($content as $item) {
            $optimized = $this->seoService->generateSeoTitle(
                $item->title,
                collect($item->tags ?? [])->take(5)->toArray()
            );
            
            $titles[] = [
                'original' => $item->title,
                'optimized' => $optimized,
            ];
        }

        return ['titles' => $titles];
    }

    protected function optimizeMetaDescriptions(Tenant $tenant): array
    {
        $content = $this->getTenantContent($tenant);
        $descriptions = [];

        foreach ($content as $item) {
            $optimized = $this->seoService->generateMetaDescription(
                $item->content,
                $item->tags ?? []
            );
            
            $descriptions[] = [
                'content_id' => $item->id,
                'description' => $optimized,
            ];
        }

        return ['descriptions' => $descriptions];
    }

    protected function generateContentClusters(Tenant $tenant): array
    {
        $keywords = $this->extractKeywords($tenant)['keywords'] ?? [];
        $clusters = [];

        foreach (collect($keywords)->take(5) as $keyword) {
            $cluster = $this->seoService->generateKeywordCluster(
                $keyword['keyword'],
                15
            );
            
            $clusters[] = [
                'seed' => $keyword['keyword'],
                'keywords' => $cluster->toArray(),
            ];
        }

        return ['clusters' => $clusters];
    }

    protected function generateFaqs(Tenant $tenant): array
    {
        $content = $this->getTenantContent($tenant);
        $allContent = $content->pluck('content')->implode(' ');
        
        $faqs = $this->seoService->generateFAQs($allContent, 10);
        
        return [
            'faqs' => $faqs->toArray(),
            'count' => $faqs->count(),
        ];
    }

    protected function generateRecommendations(Tenant $tenant, array $actions): array
    {
        $recommendations = [];

        if (($actions['audit']['overall_score'] ?? 0) < 70) {
            $recommendations[] = 'Complete SEO audit and fix critical issues';
        }

        if (empty($actions['keywords']['keywords'] ?? [])) {
            $recommendations[] = 'Create content to develop keyword portfolio';
        }

        $recommendations[] = 'Implement structured data markup for rich snippets';
        $recommendations[] = 'Build internal linking structure';
        $recommendations[] = 'Optimize images with ALT tags and compression';

        return $recommendations;
    }
}