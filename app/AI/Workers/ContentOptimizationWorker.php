<?php

namespace App\AI\Workers;

use App\Models\Product;
use App\Models\Content;
use Illuminate\Support\Facades\Log;

class ContentOptimizationWorker extends AbstractWorker
{
    protected string $queue = 'ai-medium';
    protected int $timeout = 90;
    protected int $maxRetries = 2;

    public function getSupportedEvents(): array
    {
        return [
            'content.created',
            'content.updated',
            'content.submitted',
            'schedule.daily',
            'schedule.weekly',
        ];
    }

    protected function execute(array $payload): array
    {
        $contentId = $payload['content_id'] ?? $payload['id'] ?? null;
        $tenantId = $payload['tenant_id'] ?? 1;

        if (!$contentId) {
            return ['status' => 'skipped', 'reason' => 'content_not_found'];
        }

        $content = Content::where('tenant_id', $tenantId)->find($contentId);
        if (!$content) {
            return ['status' => 'skipped', 'reason' => 'content_not_found'];
        }

        $businessProfile = $content->tenant->businessProfiles()->first();
        $product = $content->product;
        
        $optimization = $this->optimizeContent($content, $businessProfile, $product);
        $this->storeOptimization($content, $optimization);

        return [
            'status' => 'completed',
            'content_id' => $contentId,
            'original_score' => $optimization['original_score'] ?? 0,
            'optimized_score' => $optimization['optimized_score'] ?? 0,
        ];
    }

    public function optimizeContent(Content $content, $businessProfile, ?Product $product): array
    {
        $originalContent = $content->content ?? '';
        $platform = $payload['platform'] ?? 'generic';

        $optimized = $this->generateOptimizedContent($content, $businessProfile, $product);

        $originalScore = $this->calculateContentScore($content, 'original');
        $optimizedScore = $this->calculateContentScore(
            (object)['content' => $optimized], 
            'optimized'
        );

        return [
            'platform' => $platform,
            'original_content' => $originalContent,
            'optimized_content' => $optimized,
            'original_score' => $originalScore,
            'optimized_score' => $optimizedScore,
            'improvements' => $this->identifyImprovements($originalContent, $optimized),
            'recommended_platforms' => $this->getRecommendedPlatforms($content, $product),
        ];
    }

    protected function generateOptimizedContent(Content $content, $businessProfile, ?Product $product): string
    {
        $text = $content->content ?? '';
        
        $text = $this->improveReadability($text);
        $text = $this->addCallToAction($text);
        $text = $this->addHashtags($text, $product);
        $text = $this->optimizeForPlatform($text, $product);

        return $text;
    }

    protected function improveReadability(string $text): string
    {
        $text = preg_replace('/\s+/', ' ', $text);
        $text = preg_replace('/([.!?])\s*([A-Za-z])/', '$1 $2', $text);
        
        return trim($text);
    }

    protected function addCallToAction(string $text): string
    {
        $ctas = [
            'Shop now and discover more!',
            'Click the link to learn more!',
            'Limited time offer - act now!',
            'Don\'t miss out - check it out!',
            'Ready to buy? Click here!',
        ];

        if (!preg_match('/(click|shop|buy|order|get)/i', $text)) {
            $text .= ' ' . $ctas[array_rand($ctas)];
        }

        return $text;
    }

    protected function addHashtags(string $text, ?Product $product): string
    {
        if (!$product) {
            return $text;
        }

        $category = strtolower($product->category ?? '');
        $hashtags = match ($category) {
            'electronics' => ['#tech', '#gadgets', '#innovation', '#digital'],
            'fashion' => ['#fashion', '#style', '#trend', '#ootd'],
            'beauty' => ['#beauty', '#skincare', '#makeup', '#glow'],
            'home' => ['#home', '#decor', '#interior', '#homedecor'],
            'sports' => ['#sports', '#fitness', '#workout', '#health'],
            'food' => ['#food', '#foodie', '#delicious', '#yum'],
            default => ['#new', '#sale', '#discount', '#shoponline'],
        };

        $hashtags = array_unique(array_merge($hashtags, $product->tags ?? []));
        return trim($text . ' ' . implode(' ', array_slice($hashtags, 0, 5)));
    }

    protected function optimizeForPlatform(string $text, ?Product $product): string
    {
        $maxLength = 280;

        if (strlen($text) > $maxLength) {
            $text = substr($text, 0, $maxLength - 3) . '...';
        }

        return $text;
    }

    protected function calculateContentScore($content, string $type): int
    {
        $text = $type === 'optimized' ? ($content->optimized_content ?? '') : ($content->content ?? '');
        
        $score = 0;
        $score += strlen($text) > 50 ? 20 : 0;
        $score += strlen($text) < 280 ? 20 : 0;
        $score += preg_match('/[.!?]/', $text) ? 15 : 0;
        $score += preg_match('/\b(click|shop|buy|order)\b/i', $text) ? 15 : 0;
        $score += preg_match('/#/', $text) ? 15 : 0;
        $score += preg_match('/(https?:\/\/|www\.)/i', $text) ? 15 : 0;

        return min(100, $score);
    }

    protected function identifyImprovements(string $original, string $optimized): array
    {
        $improvements = [];

        if (preg_match_all('/#/', $optimized) > preg_match_all('/#/', $original)) {
            $improvements[] = 'Added hashtags for discoverability';
        }

        if (!preg_match('/(click|shop|buy)/i', $original) && preg_match('/(click|shop|buy)/i', $optimized)) {
            $improvements[] = 'Added call-to-action';
        }

        if (str_word_count($optimized) > str_word_count($original)) {
            $improvements[] = 'Increased content depth';
        }

        return $improvements;
    }

    protected function getRecommendedPlatforms($content, ?Product $product): array
    {
        $platforms = ['facebook', 'twitter'];

        if ($product && $product->category === 'fashion') {
            $platforms[] = 'instagram';
        }

        if ($product && $product->price > 0) {
            $platforms[] = 'linkedin';
        }

        return $platforms;
    }

    protected function storeOptimization(Content $content, array $optimization): void
    {
        if ($optimization['optimized_score'] > ($optimization['original_score'] ?? 0)) {
            $existingContent = $content->seo_content ?? [];
            $existingContent['content_optimized'] = $optimization['optimized_content'];
            $existingContent['content_optimized_at'] = now();

            $content->update(['content' => $optimization['optimized_content']]);
        }
    }

    public function approveOptimization(Content $content, array $changes): void
    {
        $content->update([
            'content' => $changes['content'] ?? $content->content,
            'seo_content' => array_merge(
                $content->seo_content ?? [],
                $changes,
                ['content_edited_at' => now()]
            ),
        ]);
    }
}