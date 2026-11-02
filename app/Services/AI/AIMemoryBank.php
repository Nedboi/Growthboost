<?php

namespace App\Services\AI;

use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AIMemoryBank
{
    protected Tenant $tenant;
    protected array $memory = [];
    protected string $prefix = 'ai_memory_';

    public function __construct(Tenant $tenant = null)
    {
        if ($tenant) {
            $this->setTenant($tenant);
        }
    }

    public function setTenant(Tenant $tenant): self
    {
        $this->tenant = $tenant;
        $this->memory = $this->loadMemory();
        return $this;
    }

    protected function loadMemory(): array
    {
        if (!isset($this->tenant)) {
            return [];
        }

        $key = $this->getKey();
        $stored = Cache::get($key);
        
        return $stored ? json_decode($stored, true) : [];
    }

    protected function getKey(): string
    {
        return $this->prefix . $this->tenant->id;
    }

    protected function saveMemory(): void
    {
        if (!isset($this->tenant)) {
            return;
        }

        Cache::put($this->getKey(), json_encode($this->memory), now()->addDays(90));
    }

    public function remember(string $key, $value = null, $ttl = null): mixed
    {
        if (func_num_args() === 1) {
            return $this->memory[$key] ?? null;
        }

        $this->memory[$key] = $value;
        $this->saveMemory();
        
        return $value;
    }

    public function forget(string $key): self
    {
        unset($this->memory[$key]);
        $this->saveMemory();
        
        return $this;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->memory);
    }

    public function get(string $key, $default = null): mixed
    {
        return $this->memory[$key] ?? $default;
    }

    public function set(string $key, $value): self
    {
        $this->memory[$key] = $value;
        $this->saveMemory();
        
        return $this;
    }

    public function increment(string $key, int $amount = 1): int
    {
        $current = $this->get($key, 0);
        $new = $current + $amount;
        $this->set($key, $new);
        
        return $new;
    }

    public function rememberWithCallback(string $key, callable $callback, $ttl = null): mixed
    {
        if ($this->has($key)) {
            return $this->get($key);
        }

        $value = $callback();
        $this->set($key, $value);
        
        return $value;
    }

    public function getAll(): array
    {
        return $this->memory;
    }

    public function clear(): void
    {
        $this->memory = [];
        $this->saveMemory();
    }

    public function merge(array $data): self
    {
        $this->memory = array_merge($this->memory, $data);
        $this->saveMemory();
        
        return $this;
    }

    public function updateTenantProfile(Tenant $tenant): void
    {
        $profile = [
            'company_name' => $tenant->company_name,
            'domain' => $tenant->domain,
            'subdomain' => $tenant->subdomain,
            'primary_color' => $tenant->primary_color,
            'secondary_color' => $tenant->secondary_color,
            'timezone' => $tenant->timezone,
            'locale' => $tenant->locale,
            'settings' => $tenant->settings,
        ];

        $this->set('tenant_profile', $profile);
    }

    public function updateWebsiteHistory(Tenant $tenant, array $websiteData): void
    {
        $key = 'website_history';
        $history = $this->get($key, []);
        
        $history[] = [
            'timestamp' => now()->toDateTimeString(),
            'data' => $websiteData,
        ];

        $this->set($key, array_slice($history, -100));
    }

    public function updateSeoHistory(Tenant $tenant, array $seoData): void
    {
        $key = 'seo_history';
        $history = $this->get($key, []);
        
        $history[] = [
            'timestamp' => now()->toDateTimeString(),
            'data' => $seoData,
        ];

        $this->set($key, array_slice($history, -50));
    }

    public function updateContentPerformance(Tenant $tenant, array $performance): void
    {
        $key = 'content_performance';
        $history = $this->get($key, []);
        
        $history[] = [
            'timestamp' => now()->toDateTimeString(),
            'data' => $performance,
        ];

        $this->set($key, array_slice($history, -100));
    }

    public function updateCompetitorData(Tenant $tenant, array $competitorData): void
    {
        $key = 'competitor_data';
        $data = $this->get($key, []);
        
        foreach ($competitorData as $domain => $info) {
            $data[$domain] = array_merge(
                $data[$domain] ?? [],
                $info,
                ['last_updated' => now()->toDateTimeString()]
            );
        }

        $this->set($key, $data);
    }

    public function updateEngagementPatterns(Tenant $tenant, array $patterns): void
    {
        $key = 'engagement_patterns';
        $existing = $this->get($key, []);
        
        foreach ($patterns as $platform => $data) {
            $existing[$platform] = $data;
        }

        $this->set($key, $existing);
    }

    public function updateSuccessfulCampaigns(Tenant $tenant, array $campaigns): void
    {
        $key = 'successful_campaigns';
        $history = $this->get($key, []);
        
        $history[] = [
            'timestamp' => now()->toDateTimeString(),
            'campaigns' => $campaigns,
        ];

        $this->set($key, array_slice($history, -20));
    }

    public function getTenantInsights(Tenant $tenant): array
    {
        return [
            'profile' => $this->get('tenant_profile', []),
            'seo_history' => $this->get('seo_history', []),
            'content_performance' => $this->get('content_performance', []),
            'engagement_patterns' => $this->get('engagement_patterns', []),
            'successful_campaigns' => $this->get('successful_campaigns', []),
            'competitor_data' => $this->get('competitor_data', []),
        ];
    }
}