<?php

namespace App\AI\Workers;

use App\Models\Product;
use Illuminate\Support\Facades\Log;

class SocialWorker extends AbstractWorker
{
    protected string $queue = 'ai-high';
    protected int $timeout = 120;
    protected int $maxRetries = 2;

    public function getSupportedEvents(): array
    {
        return [
            'product.created',
            'product.updated',
            'product.intelligence_analyzed',
            'schedule.daily',
            'schedule.weekly',
            'schedule.monthly',
        ];
    }

    protected function execute(array $payload): mixed
    {
        $product = $this->getProduct($payload);

        if (!$product) {
            return ['status' => 'skipped', 'reason' => 'product_not_found'];
        }

        $businessProfile = $product->tenant->businessProfiles()->first();
        $intelligence = $product->intelligence ?? [];

        $content = $this->generateAllContent($product, $businessProfile, $intelligence);

        $this->storeContent($product, $content);

        $this->dispatchToPublishers($product, $content);

        return [
            'status' => 'completed',
            'product_id' => $product->id,
            'content_generated' => count(array_filter($content)),
        ];
    }

    public function generateAllContent(Product $product, $businessProfile = null, array $intelligence = []): array
    {
        $baseContent = [
            'title' => $this->generateTitle($product),
            'description' => $this->generateDescription($product),
            'keywords' => $this->generateKeywords($product, $intelligence),
            'hashtags' => $this->generateHashtags($product, $intelligence),
            'cta' => $this->generateCTA($product),
            'url' => $product->getRouteToSite(),
        ];

        return [
            'instagram_feed' => $this->generateInstagramFeed($product, $baseContent),
            'instagram_story' => $this->generateInstagramStory($product, $baseContent),
            'instagram_reel' => $this->generateInstagramReel($product, $baseContent),
            'facebook_post' => $this->generateFacebookPost($product, $baseContent),
            'facebook_story' => $this->generateFacebookStory($product, $baseContent),
            'tiktok_caption' => $this->generateTiktokCaption($product, $baseContent),
            'pinterest_description' => $this->generatePinterestDescription($product, $baseContent),
            'google_business' => $this->generateGoogleBusinessPost($product, $baseContent),
            'whatsapp_status' => $this->generateWhatsAppStatus($product, $baseContent),
            'seo_title' => $this->generateSeoTitle($product, $baseContent),
            'seo_description' => $this->generateSeoDescription($product, $baseContent),
            'content_template' => $baseContent,
        ];
    }

    protected function generateTitle(Product $product): string
    {
        return $product->name ?? 'Amazing Product';
    }

    protected function generateDescription(Product $product): string
    {
        return $product->description ?? $product->short_description ?? 'Discover our amazing product!';
    }

    protected function generateKeywords(Product $product, array $intelligence): array
    {
        $keywords = [];

        $keywords = array_merge($keywords, $this->extractProductKeywords($product));
        $keywords = array_merge($keywords, $intelligence['keyword_opportunities']['primary_keywords'] ?? []);

        return array_unique($keywords);
    }

    protected function generateHashtags(Product $product, array $intelligence): array
    {
        $hashtags = [];

        $hashtags = array_merge($hashtags, $intelligence['tag_optimization']['recommended_tags'] ?? []);
        $hashtags = array_merge($hashtags, $this->deriveHashtagsFromContent($product));

        return array_unique($hashtags);
    }

    protected function generateCTA(Product $product): string
    {
        $strategies = [
            'Buy Now',
            'Shop Now',
            'Get Yours Today',
            'Limited Time Offer',
            'Don\'t Miss Out',
            'Order Now',
        ];

        return $strategies[array_rand($strategies)];
    }

    protected function generateInstagramFeed(Product $product, array $baseContent): array
    {
        return [
            'caption' => $this->formatInstagramCaption($product, $baseContent, 'feed'),
            'hashtags' => $baseContent['hashtags'],
            'alt_text' => $baseContent['description'],
            'location' => null,
            'tagged_users' => [],
        ];
    }

    protected function generateInstagramStory(Product $product, array $baseContent): array
    {
        return [
            'text' => $this->formatStoryText($product, $baseContent),
            'sticker_text' => $baseContent['cta'],
            'link' => $baseContent['url'],
            'background_color' => $this->getBrandColor($product),
            'text_color' => '#FFFFFF',
        ];
    }

    protected function generateInstagramReel(Product $product, array $baseContent): array
    {
        return [
            'caption' => $this->formatInstagramCaption($product, $baseContent, 'reel', true),
            'hashtags' => array_slice($baseContent['hashtags'], 0, 5),
            'audio_suggestion' => $this->getTrendingAudio(),
            'trending_effect' => true,
        ];
    }

    protected function generateFacebookPost(Product $product, array $baseContent): array
    {
        return [
            'text' => $this->formatFacebookText($product, $baseContent),
            'link' => $baseContent['url'],
            'call_to_action' => 'SHOP_NOW',
            'primary_text' => $baseContent['description'],
        ];
    }

    protected function generateFacebookStory(Product $product, array $baseContent): array
    {
        return [
            'text' => $this->formatStoryText($product, $baseContent),
            'link' => $baseContent['url'],
            'background_color' => $this->getBrandColor($product),
        ];
    }

    protected function generateTiktokCaption(Product $product, array $baseContent): array
    {
        return [
            'caption' => $this->formatTiktokCaption($product, $baseContent),
            'hashtags' => array_slice($baseContent['hashtags'], 0, 5),
            'sound' => $this->getTiktokSound(),
        ];
    }

    protected function generatePinterestDescription(Product $product, array $baseContent): array
    {
        return [
            'description' => $this->formatPinterestDescription($product, $baseContent),
            'title' => $baseContent['title'],
            'source' => $baseContent['url'],
        ];
    }

    protected function generateGoogleBusinessPost(Product $product, array $baseContent): array
    {
        return [
            'text' => $this->formatGoogleBusinessPost($product, $baseContent),
            'link' => $baseContent['url'],
            'call_to_action' => 'VISIT_WEBSITE',
        ];
    }

    protected function generateWhatsAppStatus(Product $product, array $baseContent): array
    {
        return [
            'text' => $this->formatWhatsAppStatus($product, $baseContent),
            'media_url' => $product->image_url,
            'link' => $baseContent['url'],
        ];
    }

    protected function generateSeoTitle(Product $product, array $baseContent): string
    {
        $title = $baseContent['title'];
        $keywords = implode(', ', array_slice($baseContent['keywords'], 0, 3));
        $storeName = $product->tenant->company_name ?? 'Our Store';

        return "{$title} - Shop Online | {$storeName}";
    }

    protected function generateSeoDescription(Product $product, array $baseContent): string
    {
        $desc = substr($baseContent['description'], 0, 155) . '...';
        $url = $baseContent['url'];

        return "{$desc} Shop now for the best deals. Free shipping available. {$url}";
    }

    protected function formatInstagramCaption(Product $product, array $baseContent, string $type = 'feed', bool $isReel = false): string
    {
        $caption = $baseContent['description'];

        $intro = match ($type) {
            'reel' => ($isReel ? "🔥 " : "") . "✨ NEW DROP ALERT! ✨\n\n",
            default => "✨ " . $product->name . " ✨\n\n",
        };

        $caption = $intro . $caption . "\n\n";

        $cta = $baseContent['cta'];
        if ($type === 'reel') {
            $cta = "💥 Tap to shop!";
        }

        $hashtagSection = implode(' ', array_map(fn($h) => "#{$h}", array_slice($baseContent['hashtags'], 0, 10)));

        return trim($caption . "👉 {$cta} \n" . $baseContent['url'] . "\n\n" . $hashtagSection);
    }

    protected function formatStoryText(Product $product, array $baseContent): string
    {
        return "{$baseContent['cta']}!\n\n{$baseContent['description']}";
    }

    protected function formatFacebookText(Product $product, array $baseContent): string
    {
        return $baseContent['description'] . "\n\n" . $baseContent['cta'] . ": " . $baseContent['url'];
    }

    protected function formatTiktokCaption(Product $product, array $baseContent): string
    {
        $trending = $this->getTrendingPhrase();

        return "{$trending} {$product->name}!\n\n{$baseContent['description']}\n\nShop now: {$baseContent['url']}\n\n" . implode(' ', array_map(fn($h) => "#{$h}", array_slice($baseContent['hashtags'], 0, 5)));
    }

    protected function formatPinterestDescription(Product $product, array $baseContent): string
    {
        return $baseContent['description'] . " | " . $baseContent['title'];
    }

    protected function formatGoogleBusinessPost(Product $product, array $baseContent): string
    {
        return $baseContent['description'] . "\n\n" . $baseContent['cta'] . ": " . $baseContent['url'];
    }

    protected function formatWhatsAppStatus(Product $product, array $baseContent): string
    {
        return "🎉 NEW PRODUCT: {$baseContent['title']}\n\n{$baseContent['description']}\n\nTap to shop: {$baseContent['url']}";
    }

    protected function extractProductKeywords(Product $product): array
    {
        $text = strtolower(($product->name ?? '') . ' ' . ($product->description ?? ''));
        $words = preg_split('/\s+/', $text);

        return array_count_values($words);
    }

    protected function deriveHashtagsFromContent(Product $product): array
    {
        $hashtags = [];
        $name = strtolower($product->name ?? '');

        if (preg_match_all('/#(\w+)/', $name, $matches)) {
            $hashtags = $matches[1];
        }

        $baseTags = ['shoponline', 'sale', 'new', 'discount', 'product'];

        return array_unique(array_merge($hashtags, $baseTags));
    }

    protected function getTrendingAudio(): string
    {
        $audios = [
            'Silent Movie',
            'Cinematic',
            'Lo-Fi Beats',
            'Upbeat Pop',
            'Trending Sound',
        ];

        return $audios[array_rand($audios)];
    }

    protected function getTiktokSound(): string
    {
        $sounds = [
            'Oh No',
            'That\'s a Wrap',
            'Sunroof',
            'Buss It',
            'Savage Love',
        ];

        return $sounds[array_rand($sounds)];
    }

    protected function getTrendingPhrase(): string
    {
        $phrases = [
            '🚨 HOT STUFF ALERT 🚨',
            '🔥 BOMBHELL DEAL 🔥',
            '💎 GEM ALERT 💎',
            '⚡️ DEAL ALERT ⚡️',
            '💥 EXCLUSIVE DROP 💥',
        ];

        return $phrases[array_rand($phrases)];
    }

    protected function getBrandColor(Product $product): string
    {
        $brandColor = $product->tenant->primary_color ?? '#7f56d9';
        return $brandColor;
    }

    protected function getProduct(array $payload): ?Product
    {
        if (isset($payload['product_id'])) {
            return Product::find($payload['product_id']);
        }

        if (isset($payload['data']['product']['id'])) {
            return Product::find($payload['data']['product']['id']);
        }

        if (is_array($payload) && isset($payload['id'])) {
            return Product::find($payload['id']);
        }

        return null;
    }

    protected function storeContent(Product $product, array $content): void
    {
        $existingContent = $product->social_content ?? [];
        $wasManuallyEdited = $this->wasManuallyEdited($product);

        foreach ($content as $platform => $platformContent) {
            $key = "{$platform}_generated_at";
            $existingKey = "{$platform}_edited_at";

            if ($wasManuallyEdited && isset($existingContent[$existingKey])) {
                continue;
            }

            if (!isset($existingContent[$key]) || $existingContent[$key] < now()->subDay()) {
                $existingContent[$platform] = $platformContent;
                $existingContent[$key] = now();
            }
        }

        $product->update(['social_content' => $existingContent, 'last_content_update' => now()]);
    }

    protected function wasManuallyEdited(Product $product): bool
    {
        if (empty($product->social_content)) {
            return false;
        }

        foreach ($product->social_content as $key => $value) {
            if (str_ends_with($key, '_edited_at')) {
                return true;
            }
        }

        return false;
    }

    protected function dispatchToPublishers(Product $product, array $content): void
    {
        $platforms = [
            'instagram' => ['feed', 'story', 'reel'],
            'facebook' => ['post', 'story'],
            'tiktok' => ['caption'],
            'pinterest' => ['description'],
            'google' => ['post'],
            'whatsapp' => ['status'],
        ];

        foreach ($platforms as $platform => $types) {
            foreach ($types as $type) {
                if (isset($content["{$platform}_{$type}"]) || isset($content[$type])) {
                    $platformContent = $content["{$platform}_{$type}"] ?? $content[$type] ?? [];

                    \App\Jobs\PublishSocialJob::dispatch($product, $platform, $type, $platformContent);
                }
            }
        }
    }

    public static function markAsEdited(Product $product, string $platform, array $updatedContent): void
    {
        $content = $product->social_content ?? [];
        $content[$platform] = $updatedContent;
        $content["{$platform}_edited_at"] = now();

        $product->update(['social_content' => $content]);
    }
}