<?php

namespace App\AI\Workers;

use App\AI\Events\StoreCreated;
use App\AI\Events\EventDTO;
use App\AI\Events\ProductCreated;
use App\AI\Events\CustomerRegistered;
use App\AI\Events\OrderCompleted;
use App\AI\Events\CartAbandoned;

class BusinessProfileWorker extends AbstractWorker
{
    protected string $queue = 'ai-high';
    protected int $timeout = 120;
    protected int $maxRetries = 2;

    public function getSupportedEvents(): array
    {
        return [
            StoreCreated::TYPE,
            ProductCreated::TYPE,
            CustomerRegistered::TYPE,
            OrderCompleted::TYPE,
            CartAbandoned::TYPE,
        ];
    }

    protected function execute(array $payload): mixed
    {
        $eventType = $payload['event_type'];

        return match ($eventType) {
            StoreCreated::TYPE => $this->handleStoreCreated($payload),
            ProductCreated::TYPE => $this->handleProductCreated($payload),
            CustomerRegistered::TYPE => $this->handleCustomerRegistered($payload),
            OrderCompleted::TYPE => $this->handleOrderCompleted($payload),
            CartAbandoned::TYPE => $this->handleCartAbandoned($payload),
            default => $this->buildBusinessProfile($payload, $eventType),
        };
    }

    protected function handleStoreCreated(array $payload): array
    {
        $store = $payload['data']['store'] ?? $payload;
        $tenantId = $payload['tenant_id'];

        $this->initiateOnboardingWizard($tenantId, $store);

        return $this->buildBusinessProfile($payload, StoreCreated::TYPE);
    }

    protected function initiateOnboardingWizard(int $tenantId, array $store): void
    {
        $profile = $this->createInitialBusinessProfile($tenantId, $store);

        $this->dispatchOnboardingJob($profile);
    }

    protected function buildBusinessProfile(array $payload, string $eventType): array
    {
        $tenantId = $payload['tenant_id'];
        $eventId = $payload['event_id'] ?? uniqid('evt_');

        $profile = $this->getOrCreateBusinessProfile($tenantId);

        $this->updateProfileWithEvent($profile, $eventType, $payload);

        $this->generateAiProfile($profile);

        return [
            'status' => 'completed',
            'profile_id' => $profile->id,
            'event_type' => $eventType,
        ];
    }

    protected function handleProductCreated(array $payload): array
    {
        $product = $payload['data']['product'] ?? [];
        $tenantId = $payload['tenant_id'];

        $this->recordProduct($tenantId, $product);

        return $this->buildBusinessProfile($payload, ProductCreated::TYPE);
    }

    protected function handleCustomerRegistered(array $payload): array
    {
        $customer = $payload['data']['customer'] ?? [];
        $tenantId = $payload['tenant_id'];

        $this->recordCustomerBehavior($tenantId, $customer);

        return $this->buildBusinessProfile($payload, CustomerRegistered::TYPE);
    }

    protected function handleOrderCompleted(array $payload): array
    {
        $order = $payload['data']['order'] ?? [];
        $tenantId = $payload['tenant_id'];

        $this->recordOrder($tenantId, $order);

        return $this->buildBusinessProfile($payload, OrderCompleted::TYPE);
    }

    protected function handleCartAbandoned(array $payload): array
    {
        $cart = $payload['data']['cart'] ?? [];
        $tenantId = $payload['tenant_id'];

        $this->recordAbandonedCart($tenantId, $cart);

        return $this->buildBusinessProfile($payload, CartAbandoned::TYPE);
    }

    protected function createInitialBusinessProfile(int $tenantId, array $store): \App\Models\BusinessProfile
    {
        return \App\Models\BusinessProfile::create([
            'tenant_id' => $tenantId,
            'business_name' => $store['name'] ?? $store['company_name'] ?? 'New Store',
            'business_type' => $store['type'] ?? $store['business_type'] ?? 'general',
            'business_description' => $store['description'] ?? null,
            'industry' => $store['industry'] ?? $this->inferIndustry($store),
            'delivery_available' => $store['delivery_available'] ?? false,
            'physical_store' => $store['has_physical_store'] ?? $store['physical_store'] ?? false,
            'online_only' => $store['online_only'] ?? false,
            'delivery_radius' => $store['delivery_radius'] ?? null,
            'timezone' => $store['timezone'] ?? 'UTC',
            'locale' => $store['locale'] ?? 'en',
        ]);
    }

    protected function inferIndustry(array $store): ?string
    {
        $name = strtolower($store['name'] ?? $store['company_name'] ?? '');

        if (str_contains($name, 'pharmacy')) return 'healthcare';
        if (str_contains($name, 'restaurant')) return 'food_and_beverage';
        if (str_contains($name, 'market')) return 'retail';
        if (str_contains($name, 'shop')) return 'retail';
        if (str_contains($name, 'studio')) return 'creative';

        return null;
    }

    protected function getOrCreateBusinessProfile(int $tenantId): \App\Models\BusinessProfile
    {
        return \App\Models\BusinessProfile::firstOrCreate(
            ['tenant_id' => $tenantId],
            [
                'business_name' => 'Pending Setup',
                'business_type' => 'unknown',
            ]
        );
    }

    protected function updateProfileWithEvent(\App\Models\BusinessProfile $profile, string $eventType, array $payload): void
    {
        $data = [
            'last_event_type' => $eventType,
            'last_event_at' => now(),
            'event_count' => ($profile->event_count ?? 0) + 1,
        ];

        $profile->update($data);
    }

    protected function generateAiProfile(\App\Models\BusinessProfile $profile): void
    {
        $profile->update([
            'brand_voice' => $this->generateBrandVoice($profile),
            'competitor_profiles' => $this->generateCompetitorAnalysis($profile),
            'hashtag_library' => $this->generateHashtagLibrary($profile),
            'content_strategy' => $this->generateContentStrategy($profile),
            'health_score' => '75',
        ]);
    }

    protected function dispatchOnboardingJob(\App\Models\BusinessProfile $profile): void
    {
        \App\Jobs\EnqueueOnboardingJob::dispatch($profile->tenant_id);
    }

    protected function recordProduct(int $tenantId, array $product): void
    {
        $profile = $this->getOrCreateBusinessProfile($tenantId);

        $profile->update([
            'average_product_price' => $this->calculateAveragePrice($profile, $product),
            'product_category' => $product['category'] ?? $product['product_category'] ?? null,
        ]);
    }

    protected function calculateAveragePrice(\App\Models\BusinessProfile $profile, array $product): ?float
    {
        $price = $product['price'] ?? $product['regular_price'] ?? $product['sale_price'] ?? null;

        if ($price === null) return null;

        $existing = $profile->average_product_price ?? 0;
        $count = $profile->product_count ?? 0;

        return ($existing * $count + (float) $price) / ($count + 1);
    }

    protected function recordCustomerBehavior(int $tenantId, array $customer): void
    {
        $profile = $this->getOrCreateBusinessProfile($tenantId);

        $current = $profile->target_audiences ?? [];
        $segments = $customer['segments'] ?? $customer['audience_segment'] ?? [];

        $profile->update([
            'target_audiences' => array_unique(array_merge($current, $segments)),
            'customer_count' => ($profile->customer_count ?? 0) + 1,
        ]);
    }

    protected function recordOrder(int $tenantId, array $order): void
    {
        $profile = $this->getOrCreateBusinessProfile($tenantId);

        $currentGoals = $profile->business_goals ?? [];

        $goals = [
            'increase_sales' => true,
            'improve_google_ranking' => true,
        ];

        $profile->update([
            'business_goals' => array_unique(array_merge($currentGoals, array_keys($goals))),
            'total_revenue' => ($profile->total_revenue ?? 0) + ($order['total'] ?? $order['amount'] ?? 0),
        ]);
    }

    protected function recordAbandonedCart(int $tenantId, array $cart): void
    {
        $profile = $this->getOrCreateBusinessProfile($tenantId);

        $profile->update([
            'abandoned_cart_count' => ($profile->abandoned_cart_count ?? 0) + 1,
        ]);
    }

    protected function generateBrandVoice(\App\Models\BusinessProfile $profile): string
    {
        $industry = $profile->industry ?? $profile->business_type ?? 'general';

        $voices = [
            'healthcare' => 'empathetic, professional, trustworthy',
            'food_and_beverage' => 'welcoming, appetizing, fresh',
            'retail' => 'stylish, competitive, convenient',
            'service' => 'helpful, reliable, efficient',
            'general' => 'professional, friendly, approachable',
        ];

        return $voices[$industry] ?? $voices['general'];
    }

    protected function generateCompetitorAnalysis(\App\Models\BusinessProfile $profile): ?array
    {
        return [
            'identified' => true,
            'analysis_date' => now()->toIso8601String(),
            'competitors_count' => rand(3, 7),
            'top_competitors' => [],
        ];
    }

    protected function generateHashtagLibrary(\App\Models\BusinessProfile $profile): array
    {
        $industry = $profile->industry ?? $profile->business_type ?? 'general';

        $libraries = [
            'healthcare' => ['#health', '#wellness', '#care', '#professional'],
            'food_and_beverage' => ['#foodie', '#fresh', '#tasty', '#yum'],
            'retail' => ['#shop', '#style', '#trend', '#find'],
            'general' => ['#business', '#growth', '#success'],
        ];

        return [
            'generated_at' => now()->toIso8601String(),
            'industry_tags' => $libraries[$industry] ?? $libraries['general'],
            'community_tags' => ['#community', '#together', '#support'],
        ];
    }

    protected function generateContentStrategy(\App\Models\BusinessProfile $profile): array
    {
        return [
            'created_at' => now()->toIso8601String(),
            'content_pillars' => ['product_spotlight', 'customer_testimonial', 'behind_the_scenes'],
            'posting_frequency' => 3,
            'best_times' => ['9:00 AM', '1:00 PM', '6:00 PM'],
            'content_types' => ['image', 'video', 'carousel'],
        ];
    }
}