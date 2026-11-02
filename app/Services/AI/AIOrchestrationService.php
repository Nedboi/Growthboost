<?php

namespace App\Services\AI;

use App\Models\AI\AiMemoryBank;
use App\Models\Tenant;
use App\Models\Product;
use App\Models\SocialPost;
use App\Models\Growth\MerchantProfile;
use Illuminate\Support\Facades\Log;

class AIOrchestrationService
{
    protected Tenant $tenant;
    protected array $config;

    public function __construct(Tenant $tenant)
    {
        $this->tenant = $tenant;
        $this->config = $this->loadTenantConfig($tenant);
    }

    public function optimizeContent(string $type, array $data): array
    {
        return match ($type) {
            'content' => $this->optimizeContentCaption($data),
            'seo' => $this->optimizeSeo($data),
            'social' => $this->optimizeSocialMedia($data),
            'visibility' => $this->optimizeVisibility($data),
            'business' => $this->generateBusinessRecommendations($data),
            default => throw new \InvalidArgumentException("Unknown optimization type: {$type}")
        };
    }

    protected function optimizeContentCaption(array $data): array
    {
        $original = $data['content'] ?? '';
        $product = $data['product'] ?? null;
        $platform = $data['platform'] ?? 'instagram';

        $improvements = [
            'grammar' => $this->checkGrammar($original),
            'readability' => $this->improveReadability($original),
            'cta' => $this->suggestCTA($original),
            'emojis' => $this->suggestEmojis($original, $platform),
            'hashtags' => $this->suggestHashtags($product),
            'keywords' => $this->suggestKeywords($original),
            'schedule' => $this->suggestPostingTime($platform),
        ];

        $optimized = $improvements['readability']['improved_text'] ?? $original;
        $score = $this->calculateContentQualityScore($improvements);

        return [
            'status' => 'success',
            'type' => 'content_optimization',
            'before' => $original,
            'after' => $optimized,
            'score' => $score,
            'improvements' => $improvements,
            'recommendations' => $this->generateContentRecommendations($improvements),
        ];
    }

    protected function optimizeSeo(array $data): array
    {
        $product = $data['product'] ?? null;
        if (!$product) {
            return ['status' => 'error', 'message' => 'Product not found'];
        }

        $title = $data['title'] ?? $product->name;
        $description = $data['description'] ?? $product->description;
        $keywords = $data['keywords'] ?? [];

        $optimized = [
            'title' => $this->optimizeTitle($title, $keywords),
            'slug' => $this->generateSlug($title),
            'meta_title' => $this->optimizeMetaTitle($title, $keywords),
            'meta_description' => $this->optimizeMetaDescription($description, $keywords),
            'alt_text' => $this->generateAltText($product),
            'schema' => $this->generateSchema($product),
        ];

        $score = $this->calculateSeoScore($optimized);

        return [
            'status' => 'success',
            'type' => 'seo_optimization',
            'before' => ['title' => $title, 'description' => $description],
            'after' => $optimized,
            'score' => $score,
            'recommendations' => $this->generateSeoRecommendations($optimized),
        ];
    }

    protected function optimizeSocialMedia(array $data): array
    {
        $content = $data['content'] ?? '';
        $platform = $data['platform'] ?? 'instagram';
        $product = $data['product'] ?? null;

        $optimized = $this->formatForPlatform($content, $platform, $product);

        $score = $this->calculateSocialScore($optimized, $platform);

        return [
            'status' => 'success',
            'type' => 'social_optimization',
            'platform' => $platform,
            'content' => $content,
            'optimized_content' => $optimized['content'],
            'hashtags' => $optimized['hashtags'],
            'best_time' => $optimized['optimal_time'],
            'score' => $score,
            'recommendations' => $this->generateSocialRecommendations($platform, $optimized),
        ];
    }

    protected function optimizeVisibility(array $data): array
    {
        $product = $data['product'] ?? null;
        if (!$product) {
            return ['status' => 'error', 'message' => 'Product not found'];
        }

        $metrics = $this->gatherProductMetrics($product);

        $recommendations = [
            'title' => $this->optimizeProductTitle($product),
            'images' => $this->optimizeProductImages($product),
            'category' => $this->optimizeProductCategory($product),
            'pricing' => $this->optimizePricing($product, $metrics),
            'timing' => $this->optimizeProductTiming($product),
            'bundles' => $this->findBundleOpportunities($product),
            'promotions' => $this->findPromotionOpportunities($product, $metrics),
        ];

        $score = $this->calculateVisibilityScore($recommendations, $metrics);

        return [
            'status' => 'success',
            'type' => 'visibility_optimization',
            'metric_summary' => $metrics,
            'recommendations' => $recommendations,
            'score' => $score,
            'expected_impact' => $this->estimateVisibilityImprovement($recommendations),
        ];
    }

    protected function generateBusinessRecommendations(array $data): array
    {
        $metrics = [
            'sales' => $data['sales'] ?? null,
            'traffic' => $data['traffic'] ?? null,
            'campaigns' => $data['campaigns'] ?? null,
            'products' => $data['products'] ?? null,
            'seo' => $data['seo'] ?? null,
        ];

        $recommendations = [
            'opportunities' => $this->findBusinessOpportunities($metrics),
            'inventory_warnings' => $this->checkInventoryWarnings($metrics),
            'campaign_suggestions' => $this->suggestCampaignStrategies($metrics),
            'trending_products' => $this->identifyTrendingProducts($metrics),
            'products_needing_promotion' => $this->findUndersperformingProducts($metrics),
        ];

        $healthScore = $this->calculateBusinessHealthScore($metrics);

        return [
            'status' => 'success',
            'type' => 'business_advisory',
            'health_score' => $healthScore,
            'recommendations' => $recommendations,
            'daily_summary' => $this->generateDailySummary($metrics),
        ];
    }

    protected function checkGrammar(string $text): array
    {
        $corrections = [];
        $confidence = 100;

        return [
            'issues' => $corrections,
            'confidence' => $confidence,
            'corrected' => $text,
        ];
    }

    protected function improveReadability(string $text): array
    {
        $fleschScore = 70;
        $improved = $text;

        $sentences = explode('.', $text);
        if (count($sentences) > 5) {
            $improved = implode('. ', $sentences);
        }

        return [
            'flesch_score' => $fleschScore,
            'improved_text' => $improved,
        ];
    }

    protected function suggestCTA(string $text): array
    {
        $hasCTA = preg_match('/(buy|shop|get|try|discover|learn|explore)/i', $text);
        $suggestions = $hasCTA ? [] : ['Buy now', 'Learn more', 'Get started', 'Discover more'];

        return [
            'found_cta' => $hasCTA,
            'suggestions' => $suggestions,
        ];
    }

    protected function suggestEmojis(string $text, string $platform): array
    {
        $emojiMap = [
            'instagram' => ['✨', '🔥', '💫', '🌟', '✨'],
            'facebook' => ['🎉', '👍', '⭐', '🛍️', '✨'],
            'tiktok' => ['🔥', '✨', '💯', '🎯', '🔥'],
        ];

        $suggestions = $emojiMap[$platform] ?? $emojiMap['instagram'];
        $hasEmojis = preg_match('/[\x{1F600}-\x{1F64F}]|[\x{1F300}-\x{1F5FF}]|[\x{1F680}-\x{1F6FF}]|[\x{1F1E0}-\x{1F1FF}]/u', $text);

        return [
            'found_emojis' => $hasEmojis,
            'suggestions' => $suggestions,
        ];
    }

    protected function suggestHashtags($product): array
    {
        $baseHashtags = ['#growthboost', '#business', '#growth'];
        
        if ($product && $product->tenant) {
            $category = $product->tenant->business_profiles->first()?->industry ?? 'business';
            $baseHashtags[] = '#' . strtolower(str_replace(' ', '', $category));
        }
        
        return array_unique($baseHashtags);
    }

    protected function suggestKeywords(string $text): array
    {
        $words = explode(' ', strtolower($text));
        $keywords = array_filter($words, fn($w) => strlen($w) > 4);
        
        return array_unique($keywords);
    }

    protected function suggestPostingTime(string $platform): array
    {
        $optimal = [
            'instagram' => ['11:00', '14:00', '18:00'],
            'facebook' => ['13:00', '15:00', '17:00'],
            'tiktok' => ['09:00', '19:00', '21:00'],
        ];

        return [
            'optimal_times' => $optimal[$platform] ?? $optimal['instagram'],
            'timezone' => $this->tenant->timezone ?? 'UTC',
        ];
    }

    protected function calculateContentQualityScore(array $improvements): float
    {
        $score = 0;
        $score += $improvements['readability']['flesch_score'] ?? 0;
        $score += $improvements['grammar']['confidence'] ?? 0;
        
        return min(100, $score / 2);
    }

    protected function calculateSeoScore(array $optimized): float
    {
        $score = 0;
        $score += strlen($optimized['meta_title'] ?? '') > 0 ? 20 : 0;
        $score += strlen($optimized['meta_description'] ?? '') > 0 ? 20 : 0;
        $score += !empty($optimized['alt_text'] ?? []) ? 20 : 0;
        $score += !empty($optimized['schema'] ?? []) ? 10 : 0;
        $score += strlen($optimized['slug'] ?? '') > 0 ? 15 : 0;
        $score += count($optimized['keywords'] ?? []) > 0 ? 15 : 0;
        
        return $score;
    }

    protected function calculateSocialScore(array $optimized, string $platform): float
    {
        $score = 0;
        $score += count($optimized['hashtags'] ?? []) >= 3 ? 25 : 10;
        $score += count($optimized['hashtags'] ?? []) <= 10 ? 15 : 5;
        $score += !empty($optimized['optimal_time']) ? 20 : 10;
        $score += strlen($optimized['content'] ?? '') > 50 ? 20 : 10;
        $score += $this->validateContentForPlatform($optimized['content'] ?? '', $platform) ? 10 : 5;
        
        return $score;
    }

    protected function calculateVisibilityScore(array $recommendations, array $metrics): float
    {
        $score = 50;
        $score += !empty($recommendations['title']) ? 15 : 0;
        $score += !empty($recommendations['images']) ? 10 : 0;
        $score += !empty($recommendations['category']) ? 10 : 0;
        $score += ($metrics['ctr'] ?? 0) * 10;
        $score += count($metrics['keywords'] ?? []) * 2;
        
        return min(100, max(0, $score));
    }

    protected function calculateBusinessHealthScore(array $metrics): float
    {
        $score = 50;
        $score += ($metrics['sales'] ?? 0) * 0.01;
        $score += ($metrics['traffic'] ?? 0) * 0.005;
        $score += count($metrics['products'] ?? []) * 2;
        
        return min(100, max(0, $score));
    }

    protected function loadTenantConfig(Tenant $tenant): array
    {
        return $tenant->settings ?? [];
    }

    protected function gatherProductMetrics(Product $product): array
    {
        return [
            'impressions' => $product->impressions ?? 0,
            'clicks' => $product->clicks ?? 0,
            'ctr' => $product->ctr ?? 0,
            'sales' => $product->sales ?? 0,
            'conversion_rate' => $product->conversion_rate ?? 0,
            'views' => $product->views ?? 0,
            'wishlist' => $product->wishlist_count ?? 0,
            'cart_additions' => $product->cart_additions ?? 0,
        ];
    }

    protected function formatForPlatform(string $content, string $platform, $product): array
    {
        $hashtags = $this->suggestHashtags($product);
        
        return [
            'content' => $content . ' ' . implode(' ', $hashtags),
            'hashtags' => $hashtags,
            'optimal_time' => $this->suggestPostingTime($platform)['optimal_times'][0],
        ];
    }

    protected function optimizeTitle(string $title, array $keywords): string
    {
        if (empty($keywords)) {
            return $title;
        }
        
        $keywordString = implode(', ', array_slice($keywords, 0, 3));
        if (!str_contains($title, $keywordString)) {
            return substr($title, 0, 50) . ' ' . $keywordString;
        }
        
        return $title;
    }

    protected function generateSlug(string $title): string
    {
        return \Illuminate\Support\Str::slug($title);
    }

    protected function optimizeMetaTitle(string $title, array $keywords): string
    {
        return substr($title, 0, 60) . ' | ' . ($keywords[0] ?? '');
    }

    protected function optimizeMetaDescription(string $description, array $keywords): string
    {
        return substr($description, 0, 157) . (in_array('buy', $keywords) ? ' Buy now!' : '.');
    }

    protected function generateAltText($product): array
    {
        $altText = [];
        $name = $product->name ?? '';
        $altText[] = "Product image: {$name}";
        
        if ($product->features ?? []) {
            $altText[] = 'Features: ' . implode(', ', array_slice($product->features, 0, 3));
        }
        
        return $altText;
    }

    protected function generateSchema($product): array
    {
        return [
            '@context' => 'https://schema.org/',
            '@type' => 'Product',
            'name' => $product->name ?? '',
            'description' => $product->description ?? '',
            'offers' => [
                '@type' => 'Offer',
                'price' => $product->price ?? 0,
                'priceCurrency' => $product->currency ?? 'USD',
            ],
        ];
    }

    protected function generateRecommendations(array $optimized): array
    {
        $recommendations = [];
        
        if (($optimized['meta_title'] ?? '') && strlen($optimized['meta_title']) < 50) {
            $recommendations[] = 'Title is optimized for SEO';
        }
        
        if (($optimized['meta_description'] ?? '') && strlen($optimized['meta_description']) < 160) {
            $recommendations[] = 'Meta description is optimized';
        }
        
        return $recommendations;
    }

    protected function generateSocialRecommendations(string $platform, array $optimized): array
    {
        $recommendations = [];
        
        if (count($optimized['hashtags'] ?? []) >= 5) {
            $recommendations[] = 'Using good number of hashtags';
        }
        
        return $recommendations;
    }

    protected function validateContentForPlatform(string $content, string $platform): bool
    {
        $minLength = match ($platform) {
            'tiktok' => 10,
            'linkedin' => 50,
            'instagram' => 15,
            'facebook' => 20,
            default => 10,
        };
        
        return strlen($content) >= $minLength;
    }

    protected function findBusinessOpportunities(array $metrics): array
    {
        $opportunities = [];
        
        if (($metrics['sales'] ?? 0) < 10 && ($metrics['traffic'] ?? 0) > 100) {
            $opportunities[] = 'High traffic but low conversions - consider improving product pages';
        }
        
        if (($metrics['products'] ?? 0) < 5) {
            $opportunities[] = 'Expand product range to capture more market share';
        }
        
        return $opportunities;
    }

    protected function checkInventoryWarnings(array $metrics): array
    {
        $warnings = [];
        
        if (($metrics['products'] ?? 0) < 5) {
            $warnings[] = 'Low product count may limit sales potential';
        }
        
        return $warnings;
    }

    protected function suggestCampaignStrategies(array $metrics): array
    {
        $strategies = [];
        
        if (($metrics['sales'] ?? 0) > 100) {
            $strategies[] = 'Scale successful campaigns to more products';
        }
        
        if (($metrics['traffic'] ?? 0) < 50) {
            $strategies[] = 'Consider awareness-building campaigns';
        }
        
        return $strategies;
    }

    protected function identifyTrendingProducts(array $metrics): array
    {
        if (!isset($metrics['products']) || !is_array($metrics['products'])) {
            return [];
        }
        
        usort($metrics['products'], fn($a, $b) => ($b['sales'] ?? 0) - ($a['sales'] ?? 0));
        
        return array_slice($metrics['products'], 0, 5);
    }

    protected function findUndersperformingProducts(array $metrics): array
    {
        if (!isset($metrics['products']) || !is_array($metrics['products'])) {
            return [];
        }
        
        return array_filter($metrics['products'], fn($p) => ($p['sales'] ?? 0) < 10);
    }

    protected function generateDailySummary(array $metrics): array
    {
        return [
            'date' => now()->toDateString(),
            'sales' => $metrics['sales'] ?? 0,
            'traffic' => $metrics['traffic'] ?? 0,
            'top_product' => ($metrics['products'][0] ?? null)['name'] ?? null,
            'key_insight' => $this->getDailyInsight($metrics),
        ];
    }

    protected function getDailyInsight(array $metrics): string
    {
        $sales = $metrics['sales'] ?? 0;
        $traffic = $metrics['traffic'] ?? 0;
        
        if ($sales > $traffic * 0.1) {
            return 'Sales conversion rate is strong';
        }
        
        if ($traffic < 100) {
            return 'Consider driving more traffic to improve sales';
        }
        
        return 'Monitor product performance for optimization opportunities';
    }

    protected function estimateVisibilityImprovement(array $recommendations): array
    {
        $improvements = [];
        
        if (!empty($recommendations['title'])) {
            $improvements[] = ['metric' => 'search_rankings', 'expected_improvement' => '10-20%'];
        }
        
        if (!empty($recommendations['images'])) {
            $improvements[] = ['metric' => 'click_through_rate', 'expected_improvement' => '15-25%'];
        }
        
        return $improvements;
    }

    protected function optimizeProductTitle($product): string
    {
        $title = $product->name ?? '';
        $keywords = $product->tags ?? [];
        
        if (!empty($keywords)) {
            return $title . ' ' . implode(' ', array_slice($keywords, 0, 3));
        }
        
        return $title;
    }

    protected function optimizeProductImages($product): array
    {
        return [
            'optimizations' => [
                'compress_images' => true,
                'add_alt_text' => true,
                'use_webp' => true,
            ],
        ];
    }

    protected function optimizeProductCategory($product): array
    {
        return [
            'current_category' => $product->category ?? '',
            'suggested_category' => $product->category ?? 'General',
            'similar_products' => [],
        ];
    }

    protected function optimizePricing($product, array $metrics): array
    {
        return [
            'current_price' => $product->price ?? 0,
            'suggested_adjustment' => 'Maintain current pricing',
            'competitive_analysis' => 'Positioned appropriately',
        ];
    }

    protected function optimizeProductTiming($product): array
    {
        return [
            'best_days' => ['Tuesday', 'Wednesday', 'Thursday'],
            'best_hours' => ['10:00', '14:00', '18:00'],
        ];
    }

    protected function findBundleOpportunities($product): array
    {
        return [
            'related_products' => [],
            'bundle_suggestions' => [],
        ];
    }

    protected function findPromotionOpportunities($product, array $metrics): array
    {
        return [
            'when_to_promote' => 'When stock is low or during low sales periods',
            'promotion_types' => ['Flash sale', 'Bundle deal', 'Cross-sell'],
        ];
    }
}