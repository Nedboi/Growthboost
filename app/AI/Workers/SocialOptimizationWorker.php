<?php

namespace App\AI\Workers;

use App\Models\Product;
use App\Models\SocialPost;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;

class SocialOptimizationWorker extends AbstractWorker
{
    protected string $queue = 'ai-medium';
    protected int $timeout = 120;
    protected int $maxRetries = 2;

    public function getSupportedEvents(): array
    {
        return [
            'product.created',
            'product.updated',
            'content.optimized',
            'schedule.daily',
            'schedule.weekly',
        ];
    }

    protected function execute(array $payload): array
    {
        $projectId = $payload['product_id'] ?? $payload['id'] ?? null;
        $tenantId = $payload['tenant_id'] ?? 1;

        if (!$projectId) {
            return ['status' => 'skipped', 'reason' => 'product_not_found'];
        }

        $product = Product::where('tenant_id', $tenantId)->find($projectId);
        if (!$product) {
            return ['status' => 'skipped', 'reason' => 'product_not_found'];
        }

        $optimization = $this->optimizeForPlatform($product);
        $this->storeOptimizations($product, $optimization);

        return [
            'status' => 'completed',
            'product_id' => $productId,
            'optimizations_created' => count($optimization),
        ];
    }

    public function optimizeForPlatform(Product $product): array
    {
        $businessProfile = $product->tenant->businessProfiles()->first();
        $intelligence = $product->intelligence ?? [];

        return [
            'instagram' => $this->optimizeForInstagram($product, $businessProfile, $intelligence),
            'facebook' => $this->optimizeForFacebook($product, $businessProfile, $intelligence),
            'tiktok' => $this->optimizeForTikTok($product, $businessProfile, $intelligence),
            'whatsapp' => $this->optimizeForWhatsApp($product, $businessProfile, $intelligence),
            'google_business' => $this->optimizeForGoogleBusiness($product, $businessProfile),
            'pinterest' => $this->optimizeForPinterest($product, $businessProfile),
        ];
    }

    protected function optimizeForInstagram(Product $product, $businessProfile, array $intelligence): array
    {
        $category = $product->category ?? 'product';
        $hashtags = $this->generateHashtags($product, $career);
        $caption = $this->generateCaption($product, 'instagram');
        $cta = $this->generateCTA();

        return [
            'caption' => $caption,
            'hashtags' => $hashtags,
            'alt_text' => $product->name,
            'location' => null,
            'post_format' => 'feed',
            'optimization_score' => $this->calculateInstagramScore($product),
        ];
    }

    protected function optimizeForFacebook(Product $product, $businessProfile, array $intelligence): array
    {
        $caption = $this->generateCaption($product, 'facebook');
        $link = $product->getRouteToSite();

        return [
            'text' => $caption,
            'link' => $link,
            'call_to_action' => 'SHOP_NOW',
            'primary_text' => $product->short_description ?? $product->description,
            'optimization_score' => $this->calculateFacebookScore($product),
        ];
    }

    protected function optimizeForTikTok(Product $product, $businessProfile, array $intelligence): array
    {
        $caption = $this->generateTikTokCaption($product);
        $hashtags = $this->generateHashtags($product, []);
        $sound = $this->getBestSoundForCategory($product->category ?? 'general');

        return [
            'caption' => $caption,
            'hashtags' => array_slice($hashtags, 0, 5),
            'sound' => $sound,
            'trending_effect' => $this->isTrendingEffectRecommended($product),
            'optimization_score' => $this->calculateTikTokScore($product),
        ];
    }

    protected function optimizeForWhatsApp(Product $product, $businessProfile, array $intelligence): array
    {
        return [
            'text' => $this->generateWhatsAppText($product),
            'media_url' => $product->image_url,
            'link' => $product->getRouteToSite(),
            'quick_replies' => ['Shop Now', 'Learn More', 'Contact Us'],
            'optimization_score' => $this->calculateWhatsAppScore($product),
        ];
    }

    protected function optimizeForGoogleBusiness(Product $product, $businessProfile): array
    {
        return [
            'text' => $this->generateGoogleBusinessText($product),
            'link' => $product->getRouteToSite(),
            'call_to_action' => 'VISIT_WEBSITE',
            'hours' => $businessProfile?->business_hours ?? [],
            'optimization_score' => $this->calculateGoogleScore($product),
        ];
    }

    protected function optimizeForPinterest(Product $product, $businessProfile): array
    {
        return [
            'description' => $this->generatePinterestDescription($product),
            'title' => $product->name,
            'source' => $product->getRouteToSite(),
            'board' => $this->suggestBoard($product),
            'optimization_score' => $this->calculatePinterestScore($product),
        ];
    }

    protected function generateCaption(Product $product, string $platform): string
    {
        $baseText = $product->short_description ?? $product->description ?? 'Discover our amazing product!';
        $baseText = substr(strip_tags($baseText), 0, 200);

        $cta = $this->getPlatformCTA($platform);
        $url = $product->getRouteToSite();

        return trim("{$baseText} {$cta}: {$url}");
    }

    protected function generateTikTokCaption(Product $product): string
    {
        $trending = $this->getTrendingPhrase();
        $name = $product->name;
        $url = $product->getRouteToSite();

        return "{$trending} {$name}!\n\nCheck it out: {$url}\n\n#fyp #viral";
    }

    protected function generateWhatsAppText(Product $product): string
    {
        return "🎉 NEW PRODUCT ALERT 🎉\n\n{$product->name}\n\n" . 
               ($product->short_description ?? substr($product->description ?? '', 0, 100)) . 
               "\n\nTap to shop: {$product->getRouteToSite()}";
    }

    protected function generateGoogleBusinessText(Product $product): string
    {
        return $product->short_description ?? $product->description ?? $product->name;
    }

    protected function generatePinterestDescription(Product $product): string
    {
        return $product->name . ' | ' . ($product->short_description ?? $product->description);
    }

    protected function generateHashtags(Product $product, array $intelligence): array
    {
        $category = strtolower($product->category ?? 'product');
        $baseTags = [
            'electronics' => ['tech', 'gadgets', 'innovation', 'smart', 'digital'],
            'fashion' => ['style', 'trend', 'outfit', 'fashion', 'look'],
            'beauty' => ['beauty', 'glow', 'skincare', 'makeup', 'radiance'],
            'home' => ['home', 'decor', 'interior', 'cozy', 'modern'],
            'sports' => ['sports', 'fitness', 'workout', 'active', 'health'],
            'food' => ['food', 'tasty', 'delicious', 'tasty', ' yummy'],
        ];

        $tags = $tags = $baseTags[$category] ?? ['featured', 'new', 'shoponline'];
        
        foreach ($intelligence['tag_optimization']['recommended_tags'] ?? [] as $tag) {
            if (!in_array($tag, $tags)) {
                $tags[] = $tag;
            }
        }

        return array_unique($tags);
    }

    protected function generateCTA(): string
    {
        $ctas = ['Shop Now', 'Buy Now', 'Get Yours', 'Limited Time', 'Don\'t Miss Out'];
        return $ctas[array_rand($ctas)];
    }

    protected function getPlatformCTA(string $platform): string
    {
        return match ($platform) {
            'instagram' => 'Shop Now',
            'facebook' => 'Get Yours Today',
            'tiktok' => 'Tap to Shop',
            'whatsapp' => 'Tap to view',
            default => 'Shop Now',
        };
    }

    protected function getBestSoundForCategory(string $category): string
    {
        $sounds = [
            'electronics' => 'Upbeat Pop',
            'fashion' => 'Trending Sound',
            'beauty' => 'Lo-Fi Beats',
            'home' => 'Cinematic',
            'sports' => 'Workout Beats',
            'food' => 'Tasty Vibes',
            'general' => 'Trending Sound',
        ];

        return $sounds[$category] ?? 'Trending Sound';
    }

    protected function getTrendingPhrase(): string
    {
        $phrases = [
            '🚨 HOT STUFF ALERT 🚨',
            '🔥 BOMBHELL DEAL 🔥',
            '💎 GEM ALERT 💎',
            '⚡️ DEAL ALERT ⚡️',
            '💥 EXCLUSIVE DROP 💥',
            '✨ NEW DROP ALERT ✨',
        ];

        return $phrases[array_rand($phrases)];
    }

    protected function isTrendingEffectRecommended(Product $product): bool
    {
        return $product->views > 100;
    }

    protected function suggestBoard(Product $product): string
    {
        $category = strtolower($product->category ?? 'product');
        
        return match ($category) {
            'fashion' => 'Style Inspo',
            'home' => 'Home Decor',
            'kitchen' => 'Kitchen Essentials',
            'beauty' => 'Beauty Finds',
            'electronics' => 'Tech',
            default => 'Featured Products',
        };
    }

    protected function calculateInstagramScore(Product $product): int
    {
        $score = 50;
        $score += !empty($product->short_description) ? 15 : 0;
        $score += count($product->tags ?? []) > 0 ? 10 : 0;
        $score += !empty($product->images) ? 15 : 0;
        $score += $this->isTrendingEffectRecommended($product) ? 10 : 0;
        
        return min(100, $score);
    }

    protected function calculateFacebookScore(Product $product): int
    {
        $score = 50;
        $score += !empty($product->short_description) ? 20 : 0;
        $score += !empty($product->category) ? 15 : 0;
        $score += $product->price > 0 ? 15 : 0;
        
        return min(100, $score);
    }

    protected function calculateTikTokScore(Product $product): int
    {
        $score = 50;
        $score += !empty($product->short_description) ? 20 : 0;
        $score += $this->isTrendingEffectRecommended($product) ? 15 : 0;
        $score += count($this->generateHashtags($product, [])) >= 3 ? 15 : 0;
        
        return min(100, $score);
    }

    protected function calculateWhatsAppScore(Product $product): int
    {
        $score = 30;
        $score += !empty($product->name) ? 20 : 0;
        $score += !empty($product->image_url) ? 30 : 0;
        $score += !empty($product->getRouteToSite()) ? 20 : 0;
        
        return min(100, $score);
    }

    protected function calculateGoogleScore(Product $product): int
    {
        $score = 40;
        $score += !empty($product->name) ? 20 : 0;
        $score += !empty($product->short_description) ? 20 : 0;
        $score += !empty($product->tags) ? 10 : 0;
        $score += $product->price > 0 ? 10 : 0;
        
        return min(100, $score);
    }

    protected function calculatePinterestScore(Product $product): int
    {
        $score = 50;
        $score += !empty($product->short_description) ? 30 : 0;
        $score += !empty($product->images) ? 20 : 0;
        
        return min(100, $score);
    }

    protected function storeOptimizations(Product $product, array $optimizations): void
    {
        $existingContent = $product->social_content ?? [];

        foreach ($optimizations as $platform => $content) {
            $key = "{$platform}_ai_optimized_at";
            
            if (!isset($existingContent[$key]) || now()->subHours(24)->gt($existingContent[$key])) {
                $existingContent["{$platform}_optimization"] = $content;
                $existingContent[$key] = now();
            }
        }

        $product->update(['social_content' => $existingContent, 'last_content_update' => now()]);
    }

    public function approveOptimization(Product $product, string $platform): void
    {
        $content = $product->social_content ?? [];
        $key = "{$platform}_ai_optimized_at";

        if (isset($content[$key])) {
            $content["{$platform}_edited_at"] = now();
            $product->update(['social_content' => $content]);
        }
    }
}