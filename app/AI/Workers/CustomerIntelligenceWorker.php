<?php

namespace App\AI\Workers;

use App\Models\Product;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CustomerIntelligenceWorker extends AbstractWorker
{
    protected string $queue = 'ai-high';
    protected int $timeout = 180;
    protected int $maxRetries = 3;

    public function getSupportedEvents(): array
    {
        return [
            'customer.activity',
            'order.completed',
            'review.submitted',
            'chat.ended',
            'wishlist.added',
            'purchase.featured',
            'schedule.hourly',
            'schedule.daily',
            'customer.profile.requested',
        ];
    }

    protected function execute(array $payload): mixed
    {
        $customerId = $payload['customer_id'] ?? $payload['user_id'] ?? null;

        if (!$customerId) {
            return ['status' => 'skipped', 'reason' => 'customer_not_found'];
        }

        $tenantId = $payload['tenant_id'] ?? 1;

        $profile = $this->buildCustomerProfile($customerId, $tenantId);
        $predictions = $this->makePredictions($profile);
        $embeddings = $this->generateEmbeddings($profile);

        $this->storeProfile($customerId, $profile);
        $this->storePredictions($customerId, $predictions);
        $this->storeEmbeddings($customerId, $embeddings);

        return [
            'status' => 'completed',
            'customer_id' => $customerId,
            'profile_id' => $profile['id'] ?? null,
            'predictions' => $predictions,
        ];
    }

    public function buildCustomerProfile(int $customerId, int $tenantId = 1): array
    {
        $activity = $this->gatherCustomerActivity($customerId, $tenantId);
        $purchases = $this->getPurchaseHistory($customerId, $tenantId);
        $engagement = $this->getEngagementMetrics($customerId, $tenantId);
        $preferences = $this->inferPreferences($activity, $purchases, $engagement);
        $lifetimeValue = $this->calculateLifetimeValue($purchases);

        return [
            'id' => $customerId,
            'tenant_id' => $tenantId,
            'created_at' => now(),
            'last_updated' => now(),
            'activity' => $activity,
            'purchases' => $purchases,
            'engagement' => $engagement,
            'preferences' => $preferences,
            'lifetime_value' => $lifetimeValue,
            'segment' => $this->determineSegment($lifetimeValue, $engagement),
            'profile_vector' => [],
        ];
    }

    protected function gatherCustomerActivity(int $customerId, int $tenantId): array
    {
        return [
            'total_orders' => $this->getOrderCount($customerId, $tenantId),
            'total_views' => $this->getViewCount($customerId, $tenantId),
            'total_clicks' => $this->getClickCount($customerId, $tenantId),
            'total_searches' => $this->getSearchCount($customerId, $tenantId),
            'wishlist_count' => $this->getWishlistCount($customerId, $tenantId),
            'chats_started' => $this->getChatCount($customerId, $tenantId),
            'whatsapp_interactions' => $this->getWhatsAppInteractionCount($customerId, $tenantId),
            'reviews_submitted' => $this->getReviewCount($customerId, $tenantId),
            'ratings_given' => $this->getRatingCount($customerId, $tenantId),
            'last_activity' => $this->getLastActivity($customerId, $tenantId),
        ];
    }

    protected function getPurchaseHistory(int $customerId, int $tenantId): Collection
    {
        return DB::table('orders')
            ->where('user_id', $customerId)
            ->where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->orderBy('created_at', 'desc')
            ->get();
    }

    protected function getEngagementMetrics(int $customerId, int $tenantId): array
    {
        $purchases = $this->getPurchaseHistory($customerId, $tenantId);

        return [
            'days_active' => $this->getDaysActive($customerId, $tenantId),
            'avg_session_duration' => $this->getAvgSessionDuration($customerId, $tenantId),
            'engagement_rate' => $this->calculateEngagementRate($customerId, $tenantId),
            'response_rate' => $this->getResponseRate($customerId),
            'channel_preference' => $this->getChannelPreference($customerId),
            'preferred_categories' => $this->getTopCategories($purchases),
            'preferred_brands' => $this->getTopBrands($purchases),
            'preferred_locations' => $this->getPreferredLocations($customerId),
            'budget_preference' => $this->getBudgetPreference($purchases),
        ];
    }

    protected function inferPreferences(array $activity, Collection $purchases, array $engagement): array
    {
        $categories = $this->extractCategories($purchases);
        $brands = $this->extractBrands($purchases);
        $budgets = $purchases->pluck('total_amount')->toArray();

        return [
            'favorite_categories' => $this->getMostFrequent($categories, 3),
            'favorite_brands' => $this->getMostFrequent($brands, 3),
            'budget_range' => $this->calculateBudgetRange($budgets),
            'seasonal_preferences' => $this->getSeasonalPreferences(),
            'price_sensitivity' => $this->calculatePriceSensitivity($budgets),
            'brand_loyalty' => $this->calculateBrandLoyalty($brands),
            'category_loyalty' => $this->calculateCategoryLoyalty($categories),
        ];
    }

    public function makePredictions(array $profile): array
    {
        $nextPurchase = $this->predictNextPurchase($profile);
        $churn = $this->predictChurn($profile);
        $upsell = $this->identifyUpsellOpportunities($profile);
        $crossSell = $this->identifyCrossSellOpportunities($profile);

        return [
            'next_purchase' => $nextPurchase,
            'churn_likelihood' => $churn,
            'is_high_value' => $this->isHighValueCustomer($profile),
            'upsell_opportunities' => $upsell,
            'cross_sell_opportunities' => $crossSell,
            'predicted_lifetime_value' => $this->predictLifetimeValue($profile),
            'predicted_rfm_score' => $this->calculateRFMScore($profile),
        ];
    }

    protected function predictNextPurchase(array $profile): array
    {
        $purchases = collect($profile['purchases']);
        $daysSinceLast = $purchases->first()?->created_at?->diffInDays(now()) ?? 30;

        $avgPurchaseInterval = 14;
        $expectedNext = now()->addDays($avgPurchaseInterval - $daysSinceLast);

        $categories = $profile['preferences']['favorite_categories'] ?? [];
        $recommendedProducts = $this->findRecommendedProducts($categories);

        return [
            'predicted_days' => max(1, $avgPurchaseInterval - $daysSinceLast),
            'predicted_date' => $expectedNext,
            'confidence' => min(0.85, 0.5 + (1 - ($daysSinceLast / 60))),
            'recommended_products' => $recommendedProducts,
        ];
    }

    protected function predictChurn(array $profile): array
    {
        $lastActivity = $profile['activity']['last_activity'] ?? now();
        $daysSinceLastOrder = is_string($lastActivity) || is_object($lastActivity) 
            ? \Carbon\Carbon::parse($lastActivity)->diffInDays(now()) 
            : (int) ($profile['activity']['last_activity_days'] ?? 0);
            
        $engagementRate = $profile['engagement']['engagement_rate'] ?? 0;

        $churnScore = 0;

        if ($daysSinceLastOrder > 30) $churnScore += 0.3;
        if ($daysSinceLastOrder > 60) $churnScore += 0.3;
        if ($engagementRate < 0.1) $churnScore += 0.2;
        if (count($profile['purchases'] ?? []) < 2) $churnScore += 0.2;

        $probability = min(0.95, $churnScore);
        $risk = $probability > 0.7 ? 'high' : ($probability > 0.4 ? 'medium' : 'low');

        $interventions = $this->suggestInterventions($risk, $profile);

        return [
            'probability' => round($probability, 3),
            'risk_level' => $risk,
            'last_order_days' => $daysSinceLastOrder,
            'engagement_rate' => $engagementRate,
            'interventions' => $interventions,
        ];
    }

    protected function isHighValueCustomer(array $profile): bool
    {
        $lifetimeValue = $profile['lifetime_value']['total'] ?? 0;
        $totalOrders = $profile['activity']['total_orders'] ?? 0;

        return $lifetimeValue > 500 || $totalOrders > 5;
    }

    protected function identifyUpsellOpportunities(array $profile): array
    {
        $budget = $profile['preferences']['budget_range'] ?? 'mid';
        $tenantId = $profile['tenant_id'] ?? 1;
        $categories = $profile['preferences']['favorite_categories'] ?? [];

        $upSellProducts = Product::where('tenant_id', $tenantId)
            ->whereIn('category', $categories)
            ->where('price', '>', $this->getBudgetThreshold($budget) * 1.5)
            ->inRandomOrder()
            ->limit(5)
            ->get();

        return $upSellProducts->map(function ($p) {
            return [
                'product_id' => $p->id,
                'name' => $p->name,
                'price' => $p->price,
                'reason' => 'Premium upgrade for ' . $p->category,
                'confidence' => 0.75,
            ];
        })->toArray();
    }

    protected function identifyCrossSellOpportunities(array $profile): array
    {
        $categories = $profile['preferences']['favorite_categories'] ?? [];
        $tenantId = $profile['tenant_id'] ?? 1;

        $crossSellProducts = Product::where('tenant_id', $tenantId)
            ->whereNotIn('category', $categories)
            ->whereIn('category', $this->getRelatedCategories($categories))
            ->inRandomOrder()
            ->limit(8)
            ->get();

        return $crossSellProducts->map(function ($p) {
            return [
                'product_id' => $p->id,
                'name' => $p->name,
                'category' => $p->category,
                'reason' => 'Frequently bought together',
                'confidence' => 0.65,
            ];
        })->toArray();
    }

    protected function generateEmbeddings(array $profile): array
    {
        $features = $this->extractFeaturesForEmbedding($profile);
        $embedding = $this->computeEmbedding($features);

        return [
            'customer_id' => $profile['id'],
            'embedding' => $embedding,
            'features_used' => $features,
            'generated_at' => now(),
            'model_version' => 'v1.0',
        ];
    }

    protected function extractFeaturesForEmbedding(array $profile): array
    {
        return [
            'rfm_score' => $this->calculateRFMScore($profile),
            'engagement' => $profile['engagement']['engagement_rate'] ?? 0,
            'category_diversity' => count($profile['preferences']['favorite_categories'] ?? []),
            'brand_affinity' => count($profile['preferences']['favorite_brands'] ?? []),
            'price_tier' => $this->getPriceTier($profile['lifetime_value']['avg'] ?? 100),
            'recency' => 1 - ($profile['activity']['last_activity_days'] ?? 30 / 365),
            'frequency' => log($profile['activity']['total_orders'] + 1),
            'monetary' => log($profile['lifetime_value']['total'] + 1),
        ];
    }

    protected function computeEmbedding(array $features): array
    {
        $embedding = [];
        $keys = array_keys($features);

        foreach ($keys as $key) {
            $value = $features[$key];
            if (is_numeric($value)) {
                $embedding[$key] = $this->hashFloatToVector($value, 32);
            }
        }

        return $embedding;
    }

    protected function hashFloatToVector(float $value, int $dimensions): array
    {
        $vector = [];
        $hash = crc32((string) $value);

        for ($i = 0; $i < $dimensions; $i++) {
            $angle = ($hash + $i * 13) * 0.1;
            $vector[] = round(sin($angle), 6);
        }

        return $vector;
    }

    protected function storeProfile(int $customerId, array $profile): void
    {
        $key = "customer_profile_{$customerId}";
        Cache::put($key, $profile, now()->addDays(90));

        Log::channel('ai')->info('Customer profile updated', [
            'customer_id' => $customerId,
            'segment' => $profile['segment'] ?? 'unknown',
        ]);
    }

    protected function storePredictions(int $customerId, array $predictions): void
    {
        $key = "customer_predictions_{$customerId}";
        Cache::put($key, $predictions, now()->addDays(30));
    }

    protected function storeEmbeddings(int $customerId, array $embeddings): void
    {
        $key = "customer_embeddings_{$customerId}";
        Cache::put($key, $embeddings, now()->addDays(90));
    }

    protected function getOrderCount(int $customerId, int $tenantId): int
    {
        return DB::table('orders')
            ->where('user_id', $customerId)
            ->where('tenant_id', $tenantId)
            ->count();
    }

    protected function getViewCount(int $customerId, int $tenantId): int
    {
        return DB::table('product_views')
            ->where('user_id', $customerId)
            ->count();
    }

    protected function getClickCount(int $customerId, int $tenantId): int
    {
        return DB::table('click_logs')
            ->where('user_id', $customerId)
            ->count();
    }

    protected function getSearchCount(int $customerId, int $tenantId): int
    {
        return DB::table('search_logs')
            ->where('user_id', $customerId)
            ->count();
    }

    protected function getWishlistCount(int $customerId, int $tenantId): int
    {
        return DB::table('wishlist_items')
            ->where('user_id', $customerId)
            ->count();
    }

    protected function getChatCount(int $customerId, int $tenantId): int
    {
        return DB::table('conversations')
            ->where('user_id', $customerId)
            ->count();
    }

    protected function getWhatsAppInteractionCount(int $customerId, int $tenantId): int
    {
        return DB::table('whatsapp_messages')
            ->where('user_id', $customerId)
            ->count();
    }

    protected function getReviewCount(int $customerId, int $tenantId): int
    {
        return DB::table('reviews')
            ->where('user_id', $customerId)
            ->count();
    }

    protected function getRatingCount(int $customerId, int $tenantId): int
    {
        return DB::table('reviews')
            ->where('user_id', $customerId)
            ->sum('rating') ?? 0;
    }

    protected function getLastActivity(int $customerId, int $tenantId): \Carbon\Carbon
    {
        $latest = DB::table('orders')
            ->where('user_id', $customerId)
            ->where('tenant_id', $tenantId)
            ->max('created_at');

        return $latest ? \Carbon\Carbon::parse($latest) : now();
    }

    protected function getDaysActive(int $customerId, int $tenantId): int
    {
        $first = DB::table('orders')
            ->where('user_id', $customerId)
            ->where('tenant_id', $tenantId)
            ->min('created_at');

        if (!$first) return 0;

        return \Carbon\Carbon::parse($first)->diffInDays(now());
    }

    protected function getAvgSessionDuration(int $customerId, int $tenantId): int
    {
        return 180;
    }

    protected function calculateEngagementRate(int $customerId, int $tenantId): float
    {
        $views = $this->getViewCount($customerId, $tenantId);
        $clicks = $this->getClickCount($customerId, $tenantId);

        return $views > 0 ? min(1, $clicks / $views) : 0;
    }

    protected function getResponseRate(int $customerId): float
    {
        return 0.65;
    }

    protected function getChannelPreference(int $customerId): string
    {
        return 'web';
    }

    protected function getTopCategories(Collection $purchases): array
    {
        return $purchases->pluck('category')
            ->filter()
            ->countBy()
            ->sortDesc()
            ->keys()
            ->take(3)
            ->toArray();
    }

    protected function getTopBrands(Collection $purchases): array
    {
        return $purchases->pluck('brand')
            ->filter()
            ->countBy()
            ->sortDesc()
            ->keys()
            ->take(3)
            ->toArray();
    }

    protected function getPreferredLocations(int $customerId): array
    {
        return ['local'];
    }

    protected function getBudgetPreference(Collection $purchases): array
    {
        $amounts = $purchases->pluck('total_amount')->toArray();

        if (empty($amounts)) return ['min' => 0, 'max' => 100, 'avg' => 50];

        return [
            'min' => min($amounts),
            'max' => max($amounts),
            'avg' => array_sum($amounts) / count($amounts),
        ];
    }

    protected function determineSegment(array $lifetimeValue, array $engagement): string
    {
        if (($lifetimeValue['total'] ?? 0) > 1000) return 'vip';
        if (($lifetimeValue['total'] ?? 0) > 500) return 'high_value';
        if (($lifetimeValue['total'] ?? 0) > 100) return 'medium_value';

        return 'low_value';
    }

    protected function calculateLifetimeValue(Collection $purchases): array
    {
        $total = $purchases->sum('total_amount');
        $avg = $purchases->count() > 0 ? $total / $purchases->count() : 0;
        $frequency = $purchases->count();

        return [
            'total' => $total,
            'avg' => $avg,
            'frequency' => $frequency,
            'first_purchase' => $purchases->min('created_at'),
            'last_purchase' => $purchases->max('created_at'),
        ];
    }

    protected function predictLifetimeValue(array $profile): float
    {
        $lifetimeValue = $profile['lifetime_value']['total'] ?? 0;
        $churnProbability = $profile['predictions']['churn_likelihood']['probability'] ?? 0.5;

        $predictedValue = $lifetimeValue * (1 + $churnProbability);

        return round($predictedValue, 2);
    }

    protected function calculateRFMScore(array $profile): int
    {
        $recency = min(5, 5 - (($profile['activity']['last_activity_days'] ?? 30) / 30));
        $frequency = min(5, $profile['activity']['total_orders'] ?? 0);
        $monetary = min(5, log(($profile['lifetime_value']['total'] ?? 100) + 1) / log(1000));

        return (int) (($recency + $frequency + $monetary) / 3 * 100);
    }

    protected function getBudgetThreshold(string $budget): float
    {
        return match ($budget) {
            'budget' => 50,
            'mid' => 150,
            'premium' => 500,
            'luxury' => 1000,
            default => 150,
        };
    }

    protected function getPriceTier(float $amount): string
    {
        if ($amount < 100) return 'budget';
        if ($amount < 300) return 'mid';
        if ($amount < 1000) return 'premium';

        return 'luxury';
    }

    protected function extractCategories(Collection $purchases): array
    {
        return $purchases->pluck('category')->filter()->toArray();
    }

    protected function extractBrands(Collection $purchases): array
    {
        return $purchases->pluck('brand')->filter()->toArray();
    }

    protected function getMostFrequent(array $items, int $limit = 3): array
    {
        $counts = array_count_values(array_filter($items));
        arsort($counts);
        return array_keys(array_slice($counts, 0, $limit, true));
    }

    protected function calculateBudgetRange(array $amounts): string
    {
        if (empty($amounts)) return 'mid';

        $avg = array_sum($amounts) / count($amounts);

        if ($avg < 50) return 'budget';
        if ($avg < 150) return 'mid';
        if ($avg < 500) return 'premium';

        return 'luxury';
    }

    protected function calculatePriceSensitivity(array $budgets): float
    {
        if (empty($budgets)) return 0.5;

        $variance = $this->calculateVariance($budgets);

        return 1 - min(1, $variance / 1000);
    }

    protected function calculateVariance(array $values): float
    {
        if (empty($values)) return 0;

        $mean = array_sum($values) / count($values);
        $variance = array_sum(array_map(function ($x) use ($mean) {
            return pow($x - $mean, 2);
        }, $values)) / count($values);

        return $variance;
    }

    protected function calculateBrandLoyalty(array $brands): float
    {
        if (empty($brands)) return 0;

        $brandCounts = array_count_values($brands);
        $maxCount = max($brandCounts);
        $total = count($brands);

        return $maxCount / $total;
    }

    protected function calculateCategoryLoyalty(array $categories): float
    {
        return $this->calculateBrandLoyalty($categories);
    }

    protected function getSeasonalPreferences(): array
    {
        $month = now()->month;

        return match ($month) {
            12, 1, 2 => ['winter', 'holiday', 'cozy'],
            3, 4, 5 => ['spring', 'outdoor', 'fresh'],
            6, 7, 8 => ['summer', 'beach', 'travel'],
            default => ['autumn', 'cozy', 'gathering'],
        };
    }

    protected function getRelatedCategories(array $categories): array
    {
        $related = [
            'electronics' => ['gadgets', 'tech', 'accessories'],
            'fashion' => ['clothing', 'shoes', 'accessories'],
            'beauty' => ['skincare', 'makeup', 'tools'],
            'home' => ['furniture', 'decor', 'kitchen'],
            'sports' => ['fitness', 'outdoor', 'equipment'],
        ];

        $result = [];
        foreach ($categories as $cat) {
            $result = array_merge($result, $related[$cat] ?? []);
        }

        return array_unique($result);
    }

    protected function suggestInterventions(string $risk, array $profile): array
    {
        $interventions = [];

        if ($risk === 'high') {
            $interventions[] = 'Send personalized discount';
            $interventions[] = 'Notify customer success team';
            $interventions[] = 'Offer exclusive deal';
        } elseif ($risk === 'medium') {
            $interventions[] = 'Send re-engagement email';
            $interventions[] = 'Share new arrivals';
        }

        $interventions[] = 'Add to follow-up list';

        return $interventions;
    }

    protected function findRecommendedProducts(array $categories): array
    {
        $tenantId = $this->context['tenant_id'] ?? 1;

        $query = Product::where('tenant_id', $tenantId);

        if (!empty($categories)) {
            $query->whereIn('category', $categories);
        }

        return $query->orderByDesc('views')
            ->limit(3)
            ->get()
            ->map(function ($p) {
                return $p->id;
            })
            ->toArray();
    }

    protected function getCustomerId(array $payload): ?int
    {
        return $payload['customer_id'] ?? $payload['user_id'] ?? $payload['id'] ?? null;
    }

    public function getCustomerProfile(int $customerId, int $tenantId = 1): ?array
    {
        $key = "customer_profile_{$customerId}";
        return Cache::get($key);
    }

    public function getPredictions(int $customerId, int $tenantId = 1): ?array
    {
        $key = "customer_predictions_{$customerId}";
        return Cache::get($key);
    }

    public function findSimilarCustomers(int $customerId, int $tenantId = 1, int $limit = 5): array
    {
        $profile = $this->getCustomerProfile($customerId, $tenantId);

        if (!$profile) return [];

        $allProfiles = Cache::get('customer_profiles_all', []);

        $similarities = [];
        foreach ($allProfiles as $otherId => $otherProfile) {
            if ($otherId === $customerId) continue;

            $similarity = $this->calculateSimilarity($profile, $otherProfile);
            $similarities[$otherId] = $similarity;
        }

        arsort($similarities);

        return array_slice($similarities, 0, $limit, true);
    }

    protected function calculateSimilarity(array $profile1, array $profile2): float
    {
        $score = 0;

        $brands1 = $profile1['preferences']['favorite_brands'] ?? [];
        $brands2 = $profile2['preferences']['favorite_brands'] ?? [];

        if (!empty($brands1) && !empty($brands2)) {
            $brandOverlap = count(array_intersect($brands1, $brands2));
            $score += $brandOverlap * 0.3;
        }

        $ltv1 = $profile1['lifetime_value']['total'] ?? 0;
        $ltv2 = $profile2['lifetime_value']['total'] ?? 0;
        $score += ($ltv1 > $ltv2) ? 0.2 : -0.1;

        $engagement1 = $profile1['engagement']['engagement_rate'] ?? 0;
        $score += $engagement1 * 0.5;

        return max(-1, min(1, $score));
    }
}