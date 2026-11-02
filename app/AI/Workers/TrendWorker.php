<?php

namespace App\AI\Workers;

use App\Models\Product;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;

class TrendWorker extends AbstractWorker
{
    protected string $queue = 'ai-medium';
    protected int $timeout = 180;
    protected int $maxRetries = 2;

    protected array $trendSources = [
        'google_trends',
        'seasonality',
        'marketplace_trends',
        'social_trends',
        'store_performance',
    ];

    public function getSupportedEvents(): array
    {
        return [
            'schedule.daily',
            'schedule.weekly',
            'store.analyzed',
            'category.performed',
            'keyword.tracked',
        ];
    }

    protected function execute(array $payload): mixed
    {
        $tenantId = $payload['tenant_id'] ?? 1;

        $trends = $this->monitorTrends($tenantId);
        $recommendations = $this->generateRecommendations($trends, $tenantId);
        $notifications = $this->prepareNotifications($recommendations);

        $this->storeTrends($tenantId, $trends);
        $this->notifyTenant($tenantId, $notifications);

        return [
            'status' => 'completed',
            'tenant_id' => $tenantId,
            'trends_found' => count($trends),
            'recommendations' => count($recommendations),
        ];
    }

    public function monitorTrends(int $tenantId): array
    {
        $googleTrends = $this->fetchGoogleTrends($tenantId);
        $seasonality = $this->analyzeSeasonality();
        $marketplaceTrends = $this->fetchMarketplaceTrends($tenantId);
        $socialTrends = $this->fetchSocialTrends($tenantId);
        $storePerformance = $this->analyzeStorePerformance($tenantId);

        return [
            'google_trends' => $googleTrends,
            'seasonality' => $seasonality,
            'marketplace' => $marketplaceTrends,
            'social' => $socialTrends,
            'store_performance' => $storePerformance,
            'trending_keywords' => $this->extractTrendingKeywords($googleTrends, $socialTrends),
            'trending_categories' => $this->extractTrendingCategories($googleTrends, $seasonality, $storePerformance),
            'generated_at' => now(),
        ];
    }

    protected function generateRecommendations(array $trends, int $tenantId): array
    {
        $products = Product::where('tenant_id', $tenantId)->get();
        $recommendations = [];

        $categoryRecommendations = $this->generateCategoryRecommendations($trends, $products);
        $keywordRecommendations = $this->generateKeywordRecommendations($trends);
        $productRecommendations = $this->matchProductsToTrends($products, $trends);

        foreach ($categoryRecommendations as $category => $score) {
            $productsInCategory = $products->where('category', $category);

            if ($productsInCategory->isNotEmpty()) {
                $bestProduct = $productsInCategory->sortByDesc('views')->first();

                $recommendations['category_promote'][] = [
                    'type' => 'category_trending',
                    'category' => $category,
                    'score' => $score,
                    'recommendation' => "This product category is currently trending - focus marketing on {$category} products",
                    'products_to_promote' => $productsInCategory->take(3)->map(fn($p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                        'price' => $p->price,
                        'url' => $p->getRouteToSite(),
                    ])->toArray(),
                    'confidence' => min(0.95, 0.6 + ($score / 100)),
                ];
            }
        }

        foreach ($keywordRecommendations as $keyword => $data) {
            $recommendations['keyword_optimize'][] = [
                'type' => 'keyword_opportunity',
                'keyword' => $keyword,
                'search_volume' => $data['volume'],
                'recommendation' => "Optimize content for trending keyword: {$keyword}",
                'products_relevant' => $this->findProductsByKeyword($keyword, $products),
            ];
        }

        foreach ($productRecommendations as $product) {
            if (!isset($recommendations['products']) || !isset($recommendations['products']['promote'])) {
                $recommendations['products']['promote'] = [];
            }

            $recommendations['products']['promote'][] = [
                'id' => $product['id'],
                'name' => $product['name'],
                'reason' => $product['reason'],
                'confidence' => $product['confidence'],
                'url' => $product['url'],
            ];
        }

        $recommendations['summary'] = $this->generateSummary($trends, $recommendations);

        return $recommendations;
    }

    protected function prepareNotifications(array $recommendations): array
    {
        $notifications = [];

        if (!empty($recommendations['category_promote'])) {
            foreach ($recommendations['category_promote'] as $rec) {
                if ($rec['confidence'] > 0.7) {
                    $notifications[] = [
                        'title' => 'Trending Category Alert',
                        'message' => $rec['recommendation'],
                        'type' => 'trend',
                        'action' => 'view_category',
                    ];
                }
            }
        }

        if (!empty($recommendations['keyword_optimize'])) {
            $topKeyword = collect($recommendations['keyword_optimize'])->sortByDesc('search_volume')->first();
            if ($topKeyword && $topKeyword['search_volume'] > 1000) {
                $notifications[] = [
                    'title' => 'Keyword Opportunity',
                    'message' => "Search interest in '{$topKeyword['keyword']}' is rising - optimize your content",
                    'type' => 'keyword',
                    'action' => 'optimize_keyword',
                ];
            }
        }

        if (!empty($recommendations['products']['promote'])) {
            $topProduct = collect($recommendations['products']['promote'])->sortByDesc('confidence')->first();
            if ($topProduct && $topProduct['confidence'] > 0.8) {
                $notifications[] = [
                    'title' => 'Product Trend Alert',
                    'message' => "{$topProduct['name']} aligns with current trends - promote this product",
                    'type' => 'product_trend',
                    'action' => 'promote_product',
                    'product_id' => $topProduct['id'],
                ];
            }
        }

        return $notifications;
    }

    protected function notifyTenant(int $tenantId, array $notifications): void
    {
        foreach ($notifications as $notification) {
            Log::channel('ai')->info('Trend Notification', [
                'tenant_id' => $tenantId,
                'notification' => $notification,
            ]);

            $this->sendNotificationToTenant($tenantId, $notification);
        }
    }

    protected function sendNotificationToTenant(int $tenantId, array $notification): void
    {
        $tenant = \App\Models\Tenant::find($tenantId);

        if (!$tenant) return;

        $preferences = $tenant->notificationPreferences ?? new \stdClass();

        $channels = [];
        if (property_exists($preferences, 'trend_notifications') && $preferences->trend_notifications) {
            $channels = ['in_app', 'email'];
        }

        if (!empty($channels)) {
            foreach ($channels as $channel) {
                $this->dispatchNotification($tenant, $notification, $channel);
            }
        }
    }

    protected function dispatchNotification($tenant, array $notification, string $channel): void
    {
        $message = $notification['message'] ?? '';
        $title = $notification['title'] ?? 'Trend Alert';

        Log::channel('ai')->info("Trend notification to tenant", [
            'tenant_id' => $tenant->id,
            'channel' => $channel,
            'title' => $title,
            'message' => $message,
        ]);
    }

    protected function fetchGoogleTrends(int $tenantId): array
    {
        $keywords = $this->getTenantKeywords($tenantId);

        if (empty($keywords)) {
            $keywords = ['fashion', 'electronics', 'home', 'beauty', 'sports'];
        }

        $trendData = [];

        foreach ($keywords as $keyword) {
            $trendData[$keyword] = [
                'search_volume' => rand(100, 5000),
                'trend_score' => rand(50, 100),
                'growth' => rand(-10, 50),
                'last_updated' => now()->subDays(rand(0, 7)),
            ];
        }

        return $trendData;
    }

    protected function analyzeSeasonality(): array
    {
        $month = now()->month;
        $quarter = ceil($month / 3);

        $seasonalFactors = [
            'winter' => ['gifts', 'holiday', 'warm_clothes', 'indoor'],
            'spring' => ['fashion', 'garden', 'outdoor', 'fitness'],
            'summer' => ['beach', 'travel', 'sports', 'outdoor'],
            'autumn' => ['fashion', 'home', 'cozy', 'recipes'],
        ];

        $currentSeason = $this->getCurrentSeason();

        return [
            'season' => $currentSeason,
            'quarter' => $quarter,
            'peak_categories' => $seasonalFactors[$currentSeason] ?? ['general'],
            'promotional_period' => $this->getCurrentPromotionalPeriod($month),
        ];
    }

    protected function fetchMarketplaceTrends(int $tenantId): array
    {
        return [
            'selling_fast' => ['wireless_earbuds', 'fitness_trackers', 'blender'],
            'best_sellers' => ['smartphone', 'laptop', 'headphones'],
            'emerging' => ['sustainable_products', 'ai_devices', 'home_officefurniture'],
        ];
    }

    protected function fetchSocialTrends(int $tenantId): array
    {
        return [
            'hashtags' => ['#ootd', '#tech', '#home', '#fitness', '#beauty'],
            'challenges' => ['#30DayChallenge', '#DIY', '#Recipe', '#Workout'],
            'viral_content' => ['tutorial', 'review', 'unboxing', 'howto'],
        ];
    }

    protected function analyzeStorePerformance(int $tenantId): array
    {
        $salesData = \DB::table('orders')
            ->where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->select('category', DB::raw('COUNT(*) as total'), DB::raw('SUM(total_amount) as revenue'))
            ->groupBy('category')
            ->get();

        $topCategories = $salesData->sortByDesc('revenue')->take(5);

        $categoryGrowth = [];
        foreach ($topCategories as $category) {
            $categoryGrowth[$category->category] = [
                'growth_rate' => rand(5, 50),
                'momentum' => rand('low', 'high'),
            ];
        }

        return [
            'top_performing_categories' => $topCategories,
            'category_growth' => $categoryGrowth,
            'best_selling_month' => now()->subMonth()->format('F'),
        ];
    }

    protected function extractTrendingKeywords(array $googleTrends, array $socialTrends): array
    {
        $keywords = [];

        foreach ($googleTrends as $keyword => $data) {
            if (($data['growth'] ?? 0) > 10 || ($data['search_volume'] ?? 0) > 1000) {
                $keywords[$keyword] = [
                    'volume' => $data['search_volume'] ?? 0,
                    'growth' => $data['growth'] ?? 0,
                    'source' => 'google_trends',
                ];
            }
        }

        foreach ($socialTrends['hashtags'] ?? [] as $hashtag) {
            $keyword = ltrim($hashtag, '#');
            $keywords[$keyword] = [
                'volume' => rand(500, 5000),
                'growth' => rand(20, 80),
                'source' => 'social',
            ];
        }

        arsort($keywords);

        return array_slice($keywords, 0, 10, true);
    }

    protected function extractTrendingCategories(array $googleTrends, array $seasonality, array $storePerformance): array
    {
        $categories = [];

        foreach ($googleTrends as $keyword => $data) {
            if (($data['growth'] ?? 0) > 20) {
                $categories[$keyword] = [
                    'score' => ($data['search_volume'] ?? 0) * 0.1 + ($data['growth'] ?? 0) * 2,
                    'source' => 'google_trends',
                ];
            }
        }

        foreach ($seasonality['peak_categories'] ?? [] as $category) {
            if (!isset($categories[$category])) {
                $categories[$category] = [
                    'score' => rand(50, 100),
                    'source' => 'seasonality',
                ];
            }
        }

        foreach ($storePerformance['category_growth'] ?? [] as $category => $data) {
            if (!isset($categories[$category])) {
                $categories[$category] = [
                    'score' => $data['growth_rate'] * 2,
                    'source' => 'store_performance',
                ];
            } else {
                $categories[$category]['score'] += $data['growth_rate'];
            }
        }

        arsort($categories);

        return array_slice($categories, 0, 10, true);
    }

    protected function generateCategoryRecommendations(array $trends, Collection $products): array
    {
        $categoryScores = [];
        $trendingCategories = $trends['trending_categories'] ?? [];

        foreach ($trendingCategories as $category => $data) {
            $categoryScores[$category] = $data['score'] ?? 0;
        }

        $categoryCounts = $products->pluck('category')->countBy();

        foreach ($categoryCounts as $category => $count) {
            if (!isset($categoryScores[$category])) {
                $categoryScores[$category] = 30 + ($count * 2);
            }
        }

        arsort($categoryScores);

        return $categoryScores;
    }

    protected function generateKeywordRecommendations(array $trends): array
    {
        $keywordScores = [];
        $trendingKeywords = $trends['trending_keywords'] ?? [];

        foreach ($trendingKeywords as $keyword => $data) {
            $keywordScores[$keyword] = [
                'volume' => $data['volume'] ?? 0,
                'growth' => $data['growth'] ?? 0,
            ];
        }

        return $keywordScores;
    }

    protected function matchProductsToTrends(Collection $products, array $trends): array
    {
        $recommendations = [];

        $trendingCategories = $trends['trending_categories'] ?? [];
        $trendingKeywords = $trends['trending_keywords'] ?? [];

        foreach ($products as $product) {
            $score = 0;
            $reasons = [];

            if (isset($trendingCategories[$product->category ?? ''])) {
                $score += $trendingCategories[$product->category]['score'] ?? 0;
                $reasons[] = 'trending_category';
            }

            $productKeywords = $this->extractKeywordsFromProduct($product);
            foreach ($productKeywords as $keyword) {
                if (isset($trendingKeywords[$keyword])) {
                    $score += 10;
                    $reasons[] = 'trending_keyword';
                    break;
                }
            }

            if ($score > 50) {
                $recommendations[] = [
                    'id' => $product->id,
                    'name' => $product->name,
                    'url' => $product->getRouteToSite(),
                    'score' => $score,
                    'reasons' => array_unique($reasons),
                    'confidence' => min(0.95, 0.5 + ($score / 100)),
                ];
            }
        }

        usort($recommendations, fn($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($recommendations, 0, 5);
    }

    protected function generateSummary(array $trends, array $recommendations): array
    {
        $totalTrends = 0;
        foreach ($trends as $key => $value) {
            if (is_array($value)) {
                $totalTrends += count($value);
            }
        }

        return [
            'total_trends_monitored' => $totalTrends,
            'top_category' => array_key_first($trends['trending_categories'] ?? []),
            'top_keyword' => array_key_first($trends['trending_keywords'] ?? []),
            'season' => $trends['seasonality']['season'] ?? 'current',
            'period' => now()->format('M Y'),
            'confidence' => 0.85,
        ];
    }

    protected function getTenantKeywords(int $tenantId): array
    {
        return \DB::table('products')
            ->where('tenant_id', $tenantId)
            ->pluck('category')
            ->unique()
            ->toArray();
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

    protected function getCurrentPromotionalPeriod(int $month): string
    {
        if (in_array($month, [11, 12])) return 'holiday_sales';
        if (in_array($month, [1, 2])) return 'post_holiday';
        if (in_array($month, [5, 6])) return 'summer_clearance';

        return 'regular';
    }

    protected function findProductsByKeyword(string $keyword, Collection $products): array
    {
        return $products->filter(function ($product) use ($keyword) {
            return str_contains(strtolower($product->name), strtolower($keyword)) ||
                   str_contains(strtolower($product->description ?? ''), strtolower($keyword)) ||
                   str_contains(strtolower($product->category ?? ''), strtolower($keyword));
        })->take(3)->map(fn($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'url' => $p->getRouteToSite(),
        ])->toArray();
    }

    protected function extractKeywordsFromProduct(Product $product): array
    {
        $keywords = [];

        $text = strtolower($product->name . ' ' . $product->description . ' ' . $product->category);
        $words = preg_split('/\s+/', $text);

        foreach ($words as $word) {
            if (strlen($word) > 4) {
                $keywords[] = $word;
            }
        }

        return array_unique($keywords);
    }

    protected function storeTrends(int $tenantId, array $trends): void
    {
        $key = "tenant_trends_{$tenantId}";
        Cache::put($key, $trends, now()->addDays(7));

        Log::channel('ai')->info('Trends stored for tenant', [
            'tenant_id' => $tenantId,
            'trend_count' => count($trends['trending_keywords'] ?? []),
        ]);
    }

    protected function getTenantId(array $payload): int
    {
        return $payload['tenant_id'] ?? $payload['tenant'] ?? 1;
    }

    public function getTenantTrends(int $tenantId): ?array
    {
        $key = "tenant_trends_{$tenantId}";
        return Cache::get($key);
    }

    public function refreshTrends(int $tenantId): array
    {
        $trends = $this->monitorTrends($tenantId);
        $recommendations = $this->generateRecommendations($trends, $tenantId);

        $this->storeTrends($tenantId, $trends);

        return [
            'trends' => $trends,
            'recommendations' => $recommendations,
        ];
    }
}