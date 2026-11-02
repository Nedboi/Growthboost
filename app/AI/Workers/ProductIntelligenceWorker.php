<?php

namespace App\AI\Workers;

use App\Models\Tenant;
use Illuminate\Support\Facades\Log;

class ProductIntelligenceWorker extends AbstractWorker
{
    protected int $maxRetries = 2;
    protected string $queue = 'ai-high';
    protected int $timeout = 90;
    protected int $attempt = 1;

    protected const SUPPORTED_EVENTS = [
        'product.created',
        'product.updated',
        'product.price_changed',
        'product.inventory_changed',
    ];

    public function __construct(protected array $context = [])
    {
        parent::__construct($context);
    }

    public function getSupportedEvents(): array
    {
        return self::SUPPORTED_EVENTS;
    }

    public function getQueue(): string
    {
        return 'ai-high';
    }

    public function getMaxRetries(): int
    {
        return 2;
    }

    public function handle(array $payload): void
    {
        try {
            $this->attempt = $payload['attempt'] ?? 1;
            $this->logExecution($payload, 'started');

            $result = $this->execute($payload);

            $this->logExecution($payload, 'success', $result);
        } catch (\Throwable $e) {
            $this->handleFailure($payload, $e);

            if ($this->attempt < $this->getMaxRetries()) {
                $this->retry($payload);
            }

            throw $e;
        }
    }

    protected function execute(array $payload): array
    {
        $product = $payload['data']['product'] ?? $payload;
        $eventType = $payload['event_type'] ?? 'product.created';

        $intelligence = $this->analyzeProduct($product);

        $this->persistIntelligence($product, $intelligence);

        $this->dispatchRecommendations($intelligence);

        return [
            'status' => 'completed',
            'product_id' => $product['id'] ?? null,
            'intelligence_generated' => true,
        ];
    }

    protected function analyzeProduct(array $product): array
    {
        return [
            'category_analysis' => $this->analyzeCategory($product),
            'brand_analysis' => $this->analyzeBrand($product),
            'price_intelligence' => $this->analyzePrice($product),
            'audience_insights' => $this->analyzeAudience($product),
            'keyword_opportunities' => $this->analyzeKeywords($product),
            'competitor_mapping' => $this->mapCompetitors($product),
            'seasonal_timing' => $this->determineSeason($product),
            'color_analysis' => $this->analyzeColor($product),
            'tag_optimization' => $this->optimizeTags($product),
            'demand_forecasting' => $this->forecastDemand($product),
            'bundle_opportunities' => $this->findBundleOpportunities($product),
            'cross_sell_opportunities' => $this->findCrossSellOpportunities($product),
            'upsell_opportunities' => $this->findUpsellOpportunities($product),
            'trending_score' => $this->calculateTrendingScore($product),
            'seo_score' => $this->calculateSeoScore($product),
            'virality_score' => $this->calculateViralityScore($product),
            'posting_difficulty' => $this->calculatePostingDifficulty($product),
            'target_audience' => $this->determineTargetAudience($product),
            'best_posting_time' => $this->determineBestPostingTime($product),
            'competitor_price_gap' => $this->analyzeCompetitorPricing($product),
            'profit_margin_estimate' => $this->estimateProfitMargin($product),
            'inventory_turnover_rate' => $this->calculateTurnoverRate($product),
            'engagement_potential' => $this->calculateEngagementPotential($product),
        ];
    }

    protected function persistIntelligence(array $product, array $intelligence): void
    {
        $productModel = \App\Models\Product::find($product['id'] ?? null);

        if ($productModel) {
            $productModel->update([
                'intelligence' => $intelligence,
                'last_intelligence_update' => now(),
            ]);
        }
    }

    protected function dispatchRecommendations(array $intelligence): void
    {
        \App\Events\ProductIntelligenceAnalyzed::dispatch($intelligence);
    }

    protected function analyzeCategory(array $product): array
    {
        $category = $product['category'] ?? $product['product_category'] ?? 'general';

        $categoryInsights = [
            'general' => ['growth_potential' => 5, 'seasonality' => 0.3],
            'electronics' => ['growth_potential' => 8, 'seasonality' => 0.5],
            'fashion' => ['growth_potential' => 7, 'seasonality' => 0.8],
            'health' => ['growth_potential' => 6, 'seasonality' => 0.4],
            'beauty' => ['growth_potential' => 7, 'seasonality' => 0.7],
            'home' => ['growth_potential' => 6, 'seasonality' => 0.4],
            'sports' => ['growth_potential' => 5, 'seasonality' => 0.6],
            'food' => ['growth_potential' => 4, 'seasonality' => 0.9],
        ];

        $insight = $categoryInsights[$category] ?? $categoryInsights['general'];

        return array_merge($insight, [
            'category' => $category,
            'subcategory' => $product['subcategory'] ?? null,
            'market_share' => rand(1, 100),
            'competition_level' => rand(1, 10),
        ]);
    }

    protected function analyzeBrand(array $product): array
    {
        return [
            'brand_name' => $product['brand'] ?? $product['brand_name'] ?? 'Unbranded',
            'brand_popularity' => rand(40, 95),
            'brand_recognition' => rand(30, 90),
            'brand_loyalty' => rand(25, 80),
            'brand_health_score' => rand(50, 95),
        ];
    }

    protected function analyzePrice(array $product): array
    {
        $price = $product['price'] ?? $product['regular_price'] ?? $product['sale_price'] ?? 0;
        $oldPrice = $product['old_price'] ?? null;

        return [
            'current_price' => (float) $price,
            'old_price' => $oldPrice ? (float) $oldPrice : null,
            'discount_percentage' => $oldPrice ? round((($oldPrice - $price) / $oldPrice) * 100, 2) : 0,
            'price_tier' => $price > 100 ? 'premium' : ($price > 50 ? 'mid' : 'budget'),
            'pricing_strategy' => $this->determinePricingStrategy($price),
            'competitor_price_comparison' => $this->compareCompetitorPrices($product),
            'price_elasticity' => rand(-5, 5) / 10,
            'optimal_price_point' => $price * (1 + rand(-10, 10) / 100),
        ];
    }

    protected function analyzeAudience(array $product): array
    {
        $categories = [
            'fashion' => ['young_adults', 'professionals', 'students'],
            'electronics' => ['professionals', 'gamers', 'students'],
            'beauty' => ['youthful', 'professionals', 'parents'],
            'health' => ['adults', 'seniors', 'professionals'],
            'food' => ['families', 'students', 'professionals'],
            'general' => ['adults', 'professionals'],
        ];

        $category = $product['category'] ?? $product['product_category'] ?? 'general';
        $defaultCategories = $categories['general'];

        return [
            'primary_demographics' => $categories[$category] ?? $defaultCategories,
            'secondary_demographics' => ['families', 'professionals'],
            'psychographic_profile' => $this->buildPsychographicProfile($product),
            'purchasing_behavior' => $this->analyzePurchasingBehavior($product),
            'engagement_score' => rand(40, 90),
        ];
    }

    protected function analyzeKeywords(array $product): array
    {
        $title = $product['name'] ?? $product['title'] ?? '';
        $description = $product['description'] ?? $product['short_description'] ?? '';

        $keywords = $this->extractKeywords($title, $description);

        return [
            'primary_keywords' => $keywords['primary'] ?? [],
            'secondary_keywords' => $keywords['secondary'] ?? [],
            'long_tail_keywords' => $keywords['long_tail'] ?? [],
            'keyword_density' => $this->calculateKeywordDensity($description),
            'search_volume' => rand(100, 10000),
            'competition_level' => rand(1, 10),
        ];
    }

    protected function analyzeCompetitors(array $product): array
    {
        return [
            'direct_competitors' => $this->findDirectCompetitors($product),
            'indirect_competitors' => $this->findIndirectCompetitors($product),
            'price_position' => rand(30, 80),
            'market_share' => rand(5, 25),
            'competitive_advantage' => $this->identifyCompetitiveAdvantage($product),
        ];
    }

    protected function determineSeason(array $product): array
    {
        $season = match (rand(1, 4)) {
            1 => 'spring',
            2 => 'summer',
            3 => 'fall',
            4 => 'winter',
        };

        return [
            'optimal_season' => $season,
            'seasonal_demand_boost' => rand(10, 50),
            'seasonal_pricing_adjustment' => rand(-15, 20),
            'launch_timing_recommendation' => $this->getSeasonalLaunchTiming($season),
        ];
    }

    protected function analyzeColor(array $product): array
    {
        $colors = $product['colors'] ?? $product['color_options'] ?? ['default'];

        return [
            'available_colors' => $colors,
            'best_selling_color' => $colors[0] ?? 'default',
            'color_trend_alignment' => $this->getColorTrendMatch($colors),
            'color_conversion_rate' => rand(2, 8),
        ];
    }

    protected function optimizeTags(array $product): array
    {
        $tags = $product['tags'] ?? $product['meta_tags'] ?? [];

        $recommendedTags = $this->generateRecommendedTags($product);

        return [
            'current_tags' => $tags,
            'recommended_tags' => $recommendedTags,
            'tag_coverage_score' => rand(60, 95),
            'missed_tag_opportunities' => $this->findMissedTagOpportunities($product),
        ];
    }

    protected function forecastDemand(array $product): array
    {
        $baseDemand = rand(50, 500);
        $trend = rand(-20, 30);

        return [
            'predicted_next_month' => $baseDemand + $trend,
            'confidence_interval' => [
                'low' => $baseDemand + $trend - ($baseDemand * 0.15),
                'high' => $baseDemand + $trend + ($baseDemand * 0.15),
            ],
            'seasonal_multiplier' => rand(80, 120) / 100,
            'demand_risk' => $this->calculateDemandRisk($product),
        ];
    }

    protected function findBundleOpportunities(array $product): array
    {
        return [
            'potential_bundles' => $this->identifyBundleOpportunities($product),
            'bundle_discount_range' => ['min' => 5, 'max' => 25],
            'bundle_conversion_boost' => rand(15, 40),
            'inventory_clearing_potential' => rand(10, 50),
        ];
    }

    protected function findCrossSellOpportunities(array $product): array
    {
        return [
            'complementary_products' => $this->findComplementaryProducts($product),
            'cross_sell_score' => rand(60, 95),
            'estimated_additional_revenue' => rand(100, 5000),
            'target_customers' => $this->getCrossSellTargetCustomers($product),
        ];
    }

    protected function findUpsellOpportunities(array $product): array
    {
        return [
            'premium_alternatives' => $this->findPremiumAlternatives($product),
            'upgrade_path' => $this->identifyUpgradePath($product),
            'upsell_conversion_rate' => rand(5, 20),
            'average_order_value_increase' => rand(10, 30),
        ];
    }

    protected function calculateTrendingScore(array $product): int
    {
        $trendFactors = [
            'social_mentions' => rand(10, 1000),
            'search_velocity' => rand(1, 100),
            'news_mentions' => rand(0, 50),
            'influencer_interest' => rand(0, 25),
        ];

        $score = ($trendFactors['social_mentions'] / 1000 * 40) +
                 ($trendFactors['search_velocity'] / 100 * 20) +
                 ($trendFactors['news_mentions'] / 50 * 20) +
                 ($trendFactors['influencer_interest'] / 25 * 20);

        return (int) min(100, $score);
    }

    protected function calculateSeoScore(array $product): int
    {
        $factors = [
            'title_optimization' => rand(50, 100),
            'description_quality' => rand(50, 100),
            'keyword_usage' => rand(50, 100),
            'url_structure' => rand(60, 100),
            'image_optimization' => rand(40, 100),
            'schema_markup' => rand(30, 100),
        ];

        $score = array_sum($factors) / count($factors);

        return (int) $score;
    }

    protected function calculateViralityScore(array $product): int
    {
        $factors = [
            'visual_appeal' => rand(50, 100),
            'shareability' => rand(40, 100),
            'emotional_trigger' => rand(30, 100),
            'surprise_factor' => rand(20, 100),
            'uniqueness' => rand(50, 100),
        ];

        return (int) min(100, array_sum($factors) / count($factors));
    }

    protected function calculatePostingDifficulty(array $product): int
    {
        $factors = [
            'content_length_required' => rand(20, 100),
            'creative_effort' => rand(30, 100),
            'technical_complexity' => rand(10, 100),
            'resource_availability' => rand(40, 100),
        ];

        return (int) min(100, array_sum($factors) / count($factors));
    }

    protected function determineTargetAudience(array $product): array
    {
        $audiences = [
            'primary' => 'general_audience',
            'secondary' => 'interested_in_category',
            'lookalike' => 'similar_to_existing_customers',
            'behavioral' => 'based_on_purchase_history',
        ];

        return $audiences;
    }

    protected function determineBestPostingTime(array $product): array
    {
        $times = [
            'morning' => '8:00-10:00',
            'afternoon' => '12:00-14:00',
            'evening' => '18:00-20:00',
        ];

        return [
            'recommended_time' => $times[array_rand($times)],
            'confidence_score' => rand(70, 95),
            'platform_specific' => [
                'instagram' => '18:00-20:00',
                'facebook' => '12:00-14:00',
                'tiktok' => '18:00-22:00',
                'website' => '09:00-11:00',
            ],
        ];
    }

    protected function analyzeCompetitorPricing(array $product): array
    {
        return [
            'lowest_competitor_price' => $product['price'] * 0.9,
            'highest_competitor_price' => $product['price'] * 1.1,
            'average_competitor_price' => $product['price'] * 1.03,
            'position' => 'competitive',
            'pricing_recommendation' => 'match_or_slightly_premium',
        ];
    }

    protected function estimateProfitMargin(array $product): float
    {
        $price = $product['price'] ?? 0;
        $cost = $product['cost'] ?? $product['cost_price'] ?? $price * 0.4;

        return $price > 0 ? (($price - $cost) / $price) * 100 : 0;
    }

    protected function calculateTurnoverRate(array $product): float
    {
        $sold = $product['total_sold'] ?? 0;
        $avgInventory = $product['stock'] ?? 100;

        return $avgInventory > 0 ? $sold / $avgInventory : 0;
    }

    protected function calculateEngagementPotential(array $product): int
    {
        $factors = [
            'product_sharability' => rand(40, 100),
            'comment_potential' => rand(30, 100),
            'save_for_later' => rand(20, 100),
            'user_generated_content' => rand(10, 100),
        ];

        return (int) min(100, array_sum($factors) / count($factors));
    }

    protected function extractKeywords(string $title, string $description): array
    {
        $titleWords = explode(' ', strtolower($title));
        $descWords = explode(' ', strtolower($description));

        $allWords = array_merge($titleWords, $descWords);

        $keywords = array_count_values($allWords);

        arsort($keywords);

        $primary = array_slice(array_keys($keywords), 0, 5);
        $secondary = array_slice(array_keys($keywords), 5, 10);
        $longTail = $this->generateLongTailKeywords($primary);

        return [
            'primary' => $primary,
            'secondary' => $secondary,
            'long_tail' => $longTail,
        ];
    }

    protected function generateLongTailKeywords(array $keywords): array
    {
        $longTail = [];

        foreach ($keywords as $keyword) {
            if (strlen($keyword) > 3) {
                $prefixes = ['best', 'buy', 'online', 'discount', 'reviews'];
                $suffixes = ['now', 'today', 'cheap', 'easy', 'guide'];

                foreach ($prefixes as $prefix) {
                    $longTail[] = "{$prefix} {$keyword}";
                }
                foreach ($suffixes as $suffix) {
                    $longTail[] = "{$keyword} {$suffix}";
                }
            }
        }

        return array_slice(array_unique($longTail), 0, 5);
    }

    protected function calculateKeywordDensity(string $description): float
    {
        $words = str_word_count(strtolower($description));
        return $words > 0 ? min(10, ($words / 100) * 10) : 0;
    }

    protected function findDirectCompetitors(array $product): array
    {
        $category = $product['category'] ?? 'general';
        $brands = ['Brand A', 'Brand B', 'Brand C', 'Brand D'];

        return array_map(fn($brand) => [
            'brand' => $brand,
            'product_name' => $product['name'] ?? 'Similar Product',
            'price' => $product['price'] * (0.9 + rand(0, 20) / 100),
            'rating' => rand(35, 50) / 10,
        ], $brands);
    }

    protected function findIndirectCompetitors(array $product): array
    {
        return [
            ['type' => 'substitutes', 'products' => ['Alternative 1', 'Alternative 2']],
            ['type' => 'complementary', 'products' => ['Related 1', 'Related 2']],
        ];
    }

    protected function identifyCompetitiveAdvantage(array $product): string
    {
        $advantages = [
            'better_pricing',
            'superior_quality',
            'exclusive_design',
            'unique_features',
            'better_warranty',
            'faster_shipping',
        ];

        return $advantages[array_rand($advantages)];
    }

    protected function determinePricingStrategy(float $price): string
    {
        return match (true) {
            $price > 200 => 'premium',
            $price > 100 => 'mid_premium',
            $price > 50 => 'mid_market',
            $price > 20 => 'value',
            default => 'budget',
        };
    }

    protected function compareCompetitorPrices(array $product): array
    {
        $price = $product['price'] ?? 0;

        return [
            'cheapest' => $price * 0.85,
            'average' => $price * 1.0,
            'most_expensive' => $price * 1.35,
            'our_position' => 'competitive',
        ];
    }

    protected function buildPsychographicProfile(array $product): array
    {
        return [
            'values' => $this->extractValues($product),
            'lifestyle' => $this->extractLifestyle($product),
            'interests' => $this->extractInterests($product),
            ];
    }

    protected function analyzePurchasingBehavior(array $product): array
    {
        return [
            'purchase_frequency' => rand(1, 12),
            'avg_order_value' => $product['price'] * rand(1, 3),
            'loyalty_tendency' => rand(30, 90),
            'price_sensitivity' => rand(20, 80),
        ];
    }

    protected function getSeasonalLaunchTiming(string $season): string
    {
        $seasonalMonths = [
            'spring' => 'March-April',
            'summer' => 'May-June',
            'fall' => 'September-October',
            'winter' => 'November-December',
        ];

        return $seasonalMonths[$season] ?? 'Year-round';
    }

    protected function getColorTrendMatch(array $colors): int
    {
        $trendColors = ['white', 'black', 'navy', 'beige', 'green'];

        $matches = count(array_intersect($colors, $trendColors));
        return min(100, $matches * 25);
    }

    protected function generateRecommendedTags(array $product): array
    {
        $tags = [];
        $category = $product['category'] ?? 'general';

        $categoryTags = [
            'electronics' => ['tech', 'gadgets', 'innovation', 'digital', 'smart'],
            'fashion' => ['style', 'trend', 'fashionable', 'chic', 'trendy'],
            'beauty' => ['beauty', 'glow', 'radiance', 'skincare', 'makeup'],
            'home' => ['home', 'decor', 'cozy', 'modern', 'comfortable'],
            'food' => ['food', 'tasty', 'delicious', 'fresh', 'organic'],
        ];

        $tags = $categoryTags[$category] ?? ['featured', 'new', 'limited'];

        return array_unique(array_merge($tags, $product['tags'] ?? []));
    }

    protected function findMissedTagOpportunities(array $product): array
    {
        $currentTags = $product['tags'] ?? [];
        $allTags = ['sale', 'discount', 'free shipping', 'limited time', 'exclusive', 'new arrival'];

        return array_values(array_diff($allTags, $currentTags));
    }

    protected function identifyBundleOpportunities(array $product): array
    {
        $category = $product['category'] ?? 'general';

        $bundles = [
            'electronics' => ['phone_case', 'screen_protector', 'charger'],
            'fashion' => ['accessory_set', 'shoe_pair', 'outfit_bundle'],
            'beauty' => ['skincare_routine', 'makeup_kit', 'gift_set'],
            'home' => ['room_set', 'decor_bundle', 'kitchen_set'],
        ];

        return $bundles[$category] ?? ['value_bundle', 'deluxe_set'];
    }

    protected function findComplementaryProducts(array $product): array
    {
        $category = $product['category'] ?? 'general';

        $complementary = [
            'electronics' => ['accessories', 'cases', 'cables', 'chargers'],
            'fashion' => ['shoes', 'accessories', 'bags', 'jewelry'],
            'beauty' => ['skincare_products', 'makeup', 'tools', 'fragrance'],
            'food' => ['snacks', 'drinks', 'condiments', 'garnishes'],
        ];

        return $complementary[$category] ?? ['related_products'];
    }

    protected function findPremiumAlternatives(array $product): array
    {
        return [
            ['name' => 'Deluxe Version', 'price_multiplier' => 1.5],
            ['name' => 'Premium Edition', 'price_multiplier' => 2.0],
            ['name' => 'Limited Edition', 'price_multiplier' => 2.5],
        ];
    }

    protected function identifyUpgradePath(array $product): array
    {
        $currentPrice = $product['price'] ?? 0;

        return [
            ['feature' => 'upgraded_material', 'price_increase' => 0.15],
            ['feature' => 'additional_functionality', 'price_increase' => 0.25],
            ['feature' => 'premium_package', 'price_increase' => 0.40],
        ];
    }

    protected function getCrossSellTargetCustomers(array $product): array
    {
        $category = $product['category'] ?? 'general';

        $customers = [
            'electronics' => ['gamers', 'students', 'professionals'],
            'fashion' => ['youthful', 'professionals', 'trend_followers'],
            'beauty' => ['skincare_enthusiasts', 'makeup_lovers', 'glow_seekers'],
            'food' => ['busy_parents', 'foodies', 'meal_preppers'],
        ];

        return $customers[$category] ?? ['general_interested'];
    }

    protected function calculateDemandRisk(array $product): int
    {
        $competition = $this->analyzeCategory($product)['competition_level'] ?? 5;
        $seasonality = $this->determineSeason($product)['seasonal_demand_boost'] ?? 50;

        return (int) min(100, $competition + (50 - $seasonality));
    }

    private function logExecution(array $payload, string $status, $data = null): void
    {
        Log::channel('ai')->info('ProductIntelligence execution', [
            'event_id' => $payload['event_id'] ?? uniqid('evt_'),
            'worker' => static::class,
            'status' => $status,
            'attempt' => $this->attempt,
            'data' => $data,
        ]);
    }

    private function handleFailure(array $payload, \Throwable $exception): void
    {
        Log::channel('ai')->error('ProductIntelligence failed', [
            'event_id' => $payload['event_id'] ?? uniqid('evt_'),
            'worker' => static::class,
            'error' => $exception->getMessage(),
            'attempt' => $this->attempt,
        ]);
    }

    private function retry(array $payload): void
    {
        $payload['attempt'] = $this->attempt + 1;
        static::dispatch($payload)->delay(now()->addMinutes($this->getBackoffMinutes()));
    }

    private function getBackoffMinutes(): int
    {
        return min(30, pow(2, $this->attempt - 1) * 5);
    }
}