<?php

namespace App\AI\Workers;

use App\Models\Product;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;

class RecommendationWorker extends AbstractWorker
{
    protected string $queue = 'ai-high';
    protected int $timeout = 120;
    protected int $maxRetries = 2;

    public function getSupportedEvents(): array
    {
        return [
            'user.activity',
            'product.viewed',
            'product.purchased',
            'search.performed',
            'wishlist.added',
            'order.completed',
            'schedule.daily',
            'schedule.weekly',
        ];
    }

    protected function execute(array $payload): mixed
    {
        $userId = $this->getUserId($payload) ?? $payload['tenant_id'] ?? null;

        if (!$userId) {
            return ['status' => 'skipped', 'reason' => 'user_not_found'];
        }

        $userContext = $this->analyzeUserContext($userId, $payload);
        $recommendations = $this->generateRecommendations($userContext);

        $this->storeRecommendations($userId, $recommendations);

        return [
            'status' => 'completed',
            'user_id' => $userId,
            'recommendations_generated' => count($recommendations),
        ];
    }

    public function generateRecommendations(array $userContext): array
    {
        $productId = $userContext['current_product_id'] ?? null;
        $userId = $userContext['user_id'];
        $tenantId = $userContext['tenant_id'];
        $location = $userContext['location'] ?? null;
        $season = $userContext['season'] ?? null;

        $recommendations = [];

        if ($productId) {
            $recommendations['frequently_bought_together'] = $this->getFrequentlyBoughtTogether($productItem, $tenantId);
            $recommendations['customers_also_bought'] = $this->getCustomersAlsoBought($productId, $tenantId);
            $recommendations['recommended_for_you'] = $this->getRecommendedForYou($userId, $tenantId);
            $recommendations['price_drop'] = $this->checkPriceDropAlerts($productId, $tenantId);
            $recommendations['back_in_stock'] = $this->checkBackInStockAlerts($productId, $tenantId);
        }

        $recommendations['recently_viewed'] = $this->getRecentlyViewed($userId, $tenantId);
        $recommendations['trending_near_you'] = $this->getTrendingNearYou($location, $season, $tenantId);
        $recommendations['new_arrivals'] = $this->getNewArrivals($tenantId);

        return $recommendations;
    }

    protected function analyzeUserContext($userId, array $payload): array
    {
        $context = $payload['context'] ?? [];
        $tenantId = $payload['tenant_id'] ?? null;
        $productId = $payload['product_id'] ?? $payload['current_product_id'] ?? null;

        $userActivity = $this->collectUserActivity($userId, $tenantId);
        $orders = $this->getOrders($userId);
        $searches = $this->getSearches($userId);
        $wishlist = $this->getWishlistItems($userId);
        $views = $this->getViewHistory($userId);
        $clicks = $this->getClickHistory($userId);
        $purchases = $this->getPurchaseHistory($userId);
        $categories = $this->getFavoriteCategories($userActivity);
        $brands = $this->getFavoriteBrands($userActivity);
        $budget = $this->getBudgetRange($purchases);
        $location = $this->getUserLocation($userId);
        $season = $this->getCurrentSeason();

        return [
            'user_id' => $userId,
            'tenant_id' => $tenantId,
            'current_product_id' => $productId,
            'orders_count' => $orders->count(),
            'search_terms' => $searches,
            'wishlist_count' => $wishlist->count(),
            'view_count' => count($views),
            'click_count' => count($clicks),
            'total_purchases' => $purchases->count(),
            'favorite_categories' => $categories,
            'favorite_brands' => $brands,
            'budget_range' => $budget,
            'location' => $location,
            'season' => $season,
            'last_active' => now(),
        ];
    }

    protected function collectUserActivity($userId, $tenantId): Collection
    {
        $activity = collect([]);

        $activity = $activity->merge($this->getViewHistory($userId));
        $activity = $activity->merge($this->getClickHistory($userId));
        $activity = $activity->merge($this->getSearchHistory($userId));

        return $activity->unique('product_id');
    }

    protected function getFrequentlyBoughtTogether(int $productId, int $tenantId): array
    {
        $products = Product::where('tenant_id', $tenantId)
            ->whereHas('orders', function ($q) use ($productId) {
                $q->where('product_id', $productId);
            })
            ->where('id', '!=', $productId)
            ->with(['orders' => function ($q) use ($productId) {
                $q->where('product_id', $productId);
            }])
            ->get();

        return $products->take(6)->map(fn($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'price' => $p->price,
            'image' => $p->image_url,
            'url' => $p->getRouteToSite(),
            'confidence' => 0.85,
        ])->toArray();
    }

    protected function getCustomersAlsoBought(int $productId, int $tenantId): array
    {
        $coPurchaseStats = Product::where('tenant_id', $tenantId)
            ->whereHas('orders', fn($q) => $q->where('product_id', $productId))
            ->where('id', '!=', $productId)
            ->orderByDesc('total_sold')
            ->limit(8)
            ->get();

        return $coPurchaseStats->map(fn($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'price' => $p->price,
            'image' => $p->image_url,
            'url' => $p->getRouteToSite(),
            'popularity' => $p->total_sold ?? 0,
        ])->toArray();
    }

    protected function getRecommendedForYou(int $userId, int $tenantId): array
    {
        $products = Product::where('tenant_id', $tenantId)
            ->withAvg('orders', 'rating')
            ->withCount(['wishlist_items as wishlisted', 'reviews as review_count'])
            ->whereHas('orders')
            ->inRandomOrder()
            ->limit(12)
            ->get();

        return $products->map(fn($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'price' => $p->price,
            'image' => $p->image_url,
            'url' => $p->getRouteToSite(),
            'rating' => $p->orders_avg_rating ?? 4.5,
        ])->toArray();
    }

    protected function getRecentlyViewed(int $userId, int $tenantId): array
    {
        $views = \DB::table('product_views')
            ->where('user_id', $userId)
            ->where('tenant_id', $tenantId)
            ->orderBy('created_at', 'desc')
            ->limit(8)
            ->pluck('product_id')
            ->toArray();

        if (empty($views)) {
            return [];
        }

        $products = Product::whereIn('id', $views)
            ->orderByRaw("CASE id " . collect($views)->map(fn($id, $i) => "WHEN " . (int)$id . " THEN " . (int)$i)->implode(' ') . " END")
            ->limit(8)
            ->get();

        return $products->map(fn($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'price' => $p->price,
            'image' => $p->image_url,
            'url' => $p->getRouteToSite(),
        ])->toArray();
    }

    protected function getTrendingNearBy($location, $season, int $tenantId): array
    {
        $query = Product::where('tenant_id', $tenantId)
            ->withAvg('orders', 'rating')
            ->orderByDesc('views')
            ->orderByDesc('total_sold')
            ->limit(10);

        if ($location) {
            $query->where(function ($q) use ($location) {
                $q->where('categories', 'like', '%' . $location . '%')
                    ->orWhere('tags', 'like', '%' . $location . '%');
            });
        }

        if ($season) {
            $query->where(function ($q) use ($season) {
                $q->where('seasonal_tags', 'like', '%' . $season . '%')
                    ->orWhere('title', 'like', '%' . $season . '%');
            });
        }

        $products = $query->get();

        return $products->map(fn($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'price' => $p->price,
            'image' => $p->image_url,
            'url' => $p->getRouteToSite(),
            'trend_score' => ($p->views * 0.3) + ($p->total_sold * 0.7),
        ])->sortByDesc('trend_score')
          ->values()
          ->take(8)
          ->toArray();
    }

    protected function getNewArrivals(int $tenantId): array
    {
        $products = Product::where('tenant_id', $tenantId)
            ->where('created_at', '>', now()->subDays(30))
            ->orderByDesc('created_at')
            ->limit(12)
            ->get();

        return $products->map(fn($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'price' => $p->price,
            'image' => $p->image_url,
            'url' => $p->getRouteToSite(),
            'since' => $p->created_at->format('M d'),
        ])->toArray();
    }

    protected function checkPriceDropAlerts(int $productId, int $tenantId): array
    {
        $product = Product::where('id', $productId)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$product) {
            return [];
        }

        $alerts = \DB::table('price_drop_subscriptions')
            ->where('product_id', $productId)
            ->where('user_id', '!=', null)
            ->where('target_price', '>', $product->sale_price ?? $product->price)
            ->get();

        if ($alerts->isEmpty()) {
            return [];
        }

        return [
            'product_id' => $productId,
            'name' => $product->name,
            'price' => $product->price,
            'sale_price' => $product->sale_price,
            'image' => $product->image_url,
            'url' => $product->getRouteToSite(),
            'user_count' => $alerts->count(),
            'potential_savings' => $product->regular_price - ($product->sale_price ?? $product->price),
        ];
    }

    protected function checkBackInStockAlerts(int $productId, int $tenantId): array
    {
        $product = Product::where('id', $productId)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$product || $product->stock > 0 || $product->in_stock) {
            return [];
        }

        $alerts = \DB::table('back_in_stock_subscriptions')
            ->where('product_id', $productId)
            ->where('user_id', '!=', null)
            ->get();

        if ($alerts->isEmpty()) {
            return [];
        }

        return [
            'product_id' => $productId,
            'name' => $product->name,
            'image' => $product->image_url,
            'url' => $product->getRouteToSite(),
            'user_count' => $alerts->count(),
        ];
    }

    protected function getOrders($userId): Collection
    {
        return \DB::table('orders')
            ->where('user_id', $userId)
            ->where('status', 'completed')
            ->get();
    }

    protected function getSearches($userId): Collection
    {
        return \DB::table('search_logs')
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();
    }

    protected function getSearchHistory($userId): Collection
    {
        return $this->getSearches($userId);
    }

    protected function getWishlistItems($userId): Collection
    {
        return \DB::table('wishlist_items')
            ->where('user_id', $userId)
            ->where('added_at', '>', now()->subDays(30))
            ->get();
    }

    protected function getViewHistory($userId): Collection
    {
        return \DB::table('product_views')
            ->where('user_id', $userId)
            ->where('created_at', '>', now()->subDays(30))
            ->get();
    }

    protected function getClickHistory($userId): Collection
    {
        return \DB::table('click_logs')
            ->where('user_id', $userId)
            ->where('created_at', '>', now()->subDays(30))
            ->get();
    }

    protected function getPurchaseHistory($userId): Collection
    {
        return \DB::table('orders')
            ->where('user_id', $userId)
            ->where('status', 'completed')
            ->orderByDesc('created_at')
            ->get();
    }

    protected function getFavoriteCategories(Collection $activity): array
    {
        return $activity->pluck('category')
            ->filter()
            ->countBy()
            ->sortDesc()
            ->keys()
            ->take(3)
            ->toArray();
    }

    protected function getFavoriteBrands(Collection $activity): array
    {
        return $activity->pluck('brand')
            ->filter()
            ->countBy()
            ->sortDesc()
            ->keys()
            ->take(3)
            ->toArray();
    }

    protected function getBudgetRange(Collection $purchases): string
    {
        if ($purchases->isEmpty()) {
            return 'any';
        }

        $avg = $purchases->avg('total_amount');

        if ($avg < 50) return 'budget';
        if ($avg < 150) return 'mid';
        if ($avg < 500) return 'premium';
        return 'luxury';
    }

    protected function getUserLocation($userId): ?string
    {
        return \DB::table('user_profiles')
            ->where('user_id', $userId)
            ->value('location');
    }

    protected function getCurrentSeason(): string
    {
        $month = now()->month;

        return match (true) {
            $month >= 12 || $month <= 2 => 'winter',
            $month >= 3 && $month <= 5 => 'spring',
            $month >= 6 && $month <= 8 => 'summer',
            default => 'autumn',
        };
    }

    protected function storeRecommendations($userId, array $recommendations): void
    {
        $key = "recommendations_user_{$userId}";
        $data = [
            'generated_at' => now(),
            'recommendations' => $recommendations,
        ];

        cache()->put($key, $data, now()->addHours(6));
    }

    protected function getUserId(array $payload): ?int
    {
        return $payload['user_id'] ?? $payload['tenant_id'] ?? null;
    }

    public function getRecommendationsForUser(int $userId, int $tenantId): array
    {
        $context = $this->analyzeUserContext($userId, [
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);

        return $this->generateRecommendations($context);
    }
}