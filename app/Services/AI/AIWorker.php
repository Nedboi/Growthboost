<?php

namespace App\Services\AI\Workers;

use App\Models\Tenant;

abstract class AIWorker
{
    protected Tenant $tenant;
    protected array $memory;
    protected string $workerName;

    abstract public function handle(Tenant $tenant, array $data = []): array;

    public function __construct()
    {
        $this->memory = $this->loadMemory();
    }

    protected function loadMemory(): array
    {
        $tenantId = $this->tenant->id ?? 1;
        $stored = Cache::get("ai_memory_{$tenantId}");
        
        return $stored ? json_decode($stored, true) : [];
    }

    protected function saveMemory(array $data): void
    {
        if (isset($this->tenant)) {
            Cache::put("ai_memory_{$this->tenant->id}", $data, now()->addDays(90));
        }
    }

    protected function updateMemory(string $key, $value): void
    {
        $this->memory[$key] = $value;
        $this->saveMemory($this->memory);
    }

    protected function getMemory(string $key, $default = null)
    {
        return $this->memory[$key] ?? $default;
    }

    protected function getTenantProfile(Tenant $tenant): array
    {
        return [
            'company_name' => $tenant->company_name,
            'subdomain' => $tenant->subdomain,
            'domain' => $tenant->domain,
            'primary_color' => $tenant->primary_color,
            'secondary_color' => $tenant->secondary_color,
            'timezone' => $tenant->timezone,
            'locale' => $tenant->locale,
            'settings' => $tenant->settings,
        ];
    }

    protected function getTenantProducts(Tenant $tenant): Collection
    {
        return $tenant->connectedWebsites()->connected()->get()
            ->flatMap(fn($site) => $site->syncProducts());
    }

    protected function getTenantContent(Tenant $tenant): Collection
    {
        return $tenant->contents()->latest()->take(50)->get();
    }

    protected function getTenantAnalytics(Tenant $tenant): array
    {
        return [
            'social_posts' => $tenant->socialPosts()->success()->count(),
            'website_connections' => $tenant->connectedWebsites()->connected()->count(),
            'social_accounts' => $tenant->socialAccounts()->where('is_connected', 1)->count(),
            'content_created' => $tenant->contents()->count(),
        ];
    }

    protected function getTenantCompetitors(Tenant $tenant): Collection
    {
        $content = $this->getTenantContent($tenant);
        $keywords = collect($content->pluck('title', 'content')->implode(' '))->unique();
        
        return $keywords->take(10);
    }

    protected function getWebsiteHealth(Tenant $tenant): array
    {
        $websites = $tenant->connectedWebsites()->connected()->get();
        
        $health = [];
        foreach ($websites as $website) {
            $health[] = [
                'name' => $website->name,
                'status' => $website->status,
                'last_sync' => $website->last_sync_at,
                'has_error' => $website->hasError(),
            ];
        }
        
        return $health;
    }

    protected function getSocialAccountHealth(Tenant $tenant): array
    {
        $accounts = $tenant->socialAccounts()->where('is_connected', 1)->get();
        
        return $accounts->map(fn($account) => [
            'platform' => $account->platform->name ?? 'Unknown',
            'username' => $account->username ?? $account->platform_id,
            'is_connected' => $account->is_connected,
            'last_post' => $account->last_post_at,
        ])->toArray();
    }

    protected function calculateEngagementRate(array $analytics): float
    {
        $totalImpressions = $analytics['impressions'] ?? 0;
        $totalEngagement = ($analytics['likes'] ?? 0) + ($analytics['shares'] ?? 0) + ($analytics['comments'] ?? 0);
        
        return $totalImpressions > 0 ? round(($totalEngagement / $totalImpressions) * 100, 2) : 0;
    }

    protected function getOptimalPostingTime(Tenant $tenant, string $platform): array
    {
        $analytics = \App\Models\PostAnalytic::where('tenant_id', $tenant->id)
            ->where('platform', $platform)
            ->get();

        $hourlyEngagement = [];
        foreach ($analytics as $analytic) {
            $hour = $analytic->created_at->hour;
            $hourlyEngagement[$hour] = ($hourlyEngagement[$hour] ?? 0) + 
                ($analytic->likes ?? 0) + 
                ($analytic->shares ?? 0);
        }

        arsort($hourlyEngagement);
        
        return array_slice($hourlyEngagement, 0, 5, true);
    }

    protected function getTopPerformingContent(Tenant $tenant, int $limit = 10): Collection
    {
        return \App\Models\PostAnalytic::where('tenant_id', $tenant->id)
            ->orderByDesc('likes')
            ->orderByDesc('shares')
            ->limit($limit)
            ->get();
    }

    protected function generateHashtags(string $content, int $count = 10): array
    {
        $seoService = new \App\Services\SEOServices\SeoOptimizationService();
        $keywords = $seoService->extractKeywords($content, $count);
        
        $hashtags = [];
        foreach ($keywords as $keyword) {
            $hashtags[] = '#' . str_replace(' ', '', $keyword['keyword']);
        }
        
        return array_slice($hashtags, 0, $count);
    }

    protected function generateSeoTitle(string $title, array $keywords = []): string
    {
        $seoService = new \App\Services\SEOServices\SeoOptimizationService();
        return $seoService->generateSeoTitle($title, $keywords);
    }

    protected function generateMetaDescription(string $content, array $keywords = []): string
    {
        $seoService = new \App\Services\SEOServices\SeoOptimizationService();
        return $seoService->generateMetaDescription($content, $keywords);
    }
}