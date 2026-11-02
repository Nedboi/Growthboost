<?php

namespace App\Services\AI;

use App\Models\AI\AiMemoryEntry;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Collection;

class TenantAIContextBuilder
{
    protected array $segments = [];

    public function __construct(
        protected readonly Tenant $tenant
    ) {}

    public function build(): array
    {
        return [
            'tenant_id' => $this->tenant->id,
            'tenant_name' => $this->tenant->company_name,
            'timezone' => $this->tenant->timezone,
            'locale' => $this->tenant->locale,
            'colors' => [
                'primary' => $this->tenant->primary_color,
                'secondary' => $this->tenant->secondary_color,
            ],
            'business_profile' => $this->getBusinessProfile(),
            'recent_products' => $this->getRecentProducts(),
            'top_customers' => $this->getTopCustomers(),
            'recent_analytics' => $this->getRecentAnalytics(),
            'memory_entries' => $this->getMemoryEntries(),
            'sle_preferences' => $this->tenant->slePreferences->toArray() ?? [],
        ];
    }

    public function withCustomer(int $customerId): self
    {
        $this->segments['customer_id'] = $customerId;
        return $this;
    }

    public function withProduct(int $productId): self
    {
        $this->segments['product_id'] = $productId;
        return $this;
    }

    public function withEvent(string $eventType): self
    {
        $this->segments['event_type'] = $eventType;
        return $this;
    }

    public function buildForCustomer(int $customerId): array
    {
        $context = $this->withCustomer($customerId)->build();
        $context['customer_profile'] = $this->getCustomerProfile($customerId);
        return $context;
    }

    public function buildForProduct(int $productId): array
    {
        $context = $this->withProduct($productId)->build();
        $context['product_intel'] = $this->getProductIntel($productId);
        return $context;
    }

    public function store(string $category, string $key, array $data, int $ttlDays = 30): AiMemoryEntry
    {
        return AiMemoryEntry::create([
            'tenant_id' => $this->tenant->id,
            'category' => $category,
            'key' => $key,
            'value' => $data,
            'ttl_days' => $ttlDays,
        ]);
    }

    public function retrieve(string $category, string $key): ?array
    {
        $cacheKey = "ai_memory_{$this->tenant->id}_{$category}_{$key}";
        
        $cached = Cache::get($cacheKey);
        if ($cached) {
            return $cached;
        }

        $entry = AiMemoryEntry::where('tenant_id', $this->tenant->id)
            ->where('category', $category)
            ->where('key', $key)
            ->first();

        if ($entry) {
            $data = $entry->value;
            Cache::put($cacheKey, $data, now()->addHours(1));
            return $data;
        }

        return null;
    }

    public function delete(string $category, string $key): bool
    {
        $cacheKey = "ai_memory_{$this->tenant->id}_{$category}_{$key}";
        Cache::forget($cacheKey);

        return AiMemoryEntry::where('tenant_id', $this->tenant->id)
            ->where('category', $category)
            ->where('key', $key)
            ->delete() > 0;
    }

    public function list(string $category): Collection
    {
        return AiMemoryEntry::where('tenant_id', $this->tenant->id)
            ->where('category', $category)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    protected function getBusinessProfile(): array
    {
        $profile = $this->tenant->businessProfiles()->first();
        
        if (!$profile) {
            return [];
        }

        return [
            'name' => $profile->business_name,
            'type' => $profile->business_type,
            'industry' => $profile->industry,
            'goals' => $profile->business_goals,
            'languages' => $profile->target_audiences,
            'personality' => $profile->brand_personality,
            'voice' => $profile->brand_voice,
        ];
    }

    protected function getRecentProducts(): Collection
    {
        return \App\Models\Product::where('tenant_id', $this->tenant->id)
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get()
            ->map(fn($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'price' => $p->price,
                'views' => $p->views,
            ]);
    }

    protected function getTopCustomers(): Collection
    {
        return User::where('tenant_id', $this->tenant->id)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
            ]);
    }

    protected function getRecentAnalytics(): array
    {
        $analytics = \App\Models\AnalyticsEvent::where('tenant_id', $this->tenant->id)
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

        return $analytics->groupBy('event_type')->map(fn($items) => [
            'count' => $items->count(),
            'last_occurred' => $items->max('created_at'),
        ])->toArray();
    }

    protected function getMemoryEntries(): Collection
    {
        return AiMemoryEntry::where('tenant_id', $this->tenant->id)
            ->where('expires_at', '>', now())
            ->get()
            ->groupBy('category')
            ->map(fn($items) => $items->pluck('value', 'key'));
    }

    protected function getCustomerProfile(int $customerId): array
    {
        return $this->retrieve('customer_insights', "profile_{$customerId}") ?? [];
    }

    protected function getProductIntel(int $productId): array
    {
        return $this->retrieve('product_memory', "intel_{$productId}") ?? [];
    }
}