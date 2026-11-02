<?php

namespace App\Services;

use App\Models\AiUsage;
use Illuminate\Support\Facades\Log;
use Orhanerday\OpenAi\OpenAi;

class AiEngineService
{
    protected ?OpenAi $openAi;

    protected TenantService $tenantService;

    public function __construct(TenantService $tenantService)
    {
        $this->tenantService = $tenantService;
        $apiKey = config('services.openai.key');

        if ($apiKey) {
            $this->openAi = new OpenAi($apiKey);
        }
    }

    public function generateSeoTitle(string $content, string $platform = 'general'): array
    {
        return $this->generate('seo_title', "Generate an SEO-optimized title (max 60 characters) for this content: {$content}", [
            'max_tokens' => 50,
            'temperature' => 0.7,
        ]);
    }

    public function generateMetaDescription(string $content, string $platform = 'general'): array
    {
        return $this->generate('meta_description', "Generate a meta description (max 160 characters) for this content: {$content}", [
            'max_tokens' => 100,
            'temperature' => 0.7,
        ]);
    }

    public function generateProductDescription(string $title, string $features = ''): array
    {
        return $this->generate('product_description', "Write a compelling product description for '{$title}' with these features: {$features}", [
            'max_tokens' => 300,
            'temperature' => 0.8,
        ]);
    }

    public function generateBlogContent(string $topic, string $keywords = ''): array
    {
        return $this->generate('blog', "Write a blog post about '{$topic}' with keywords: {$keywords}", [
            'max_tokens' => 1000,
            'temperature' => 0.7,
        ]);
    }

    public function generateHashtags(string $content, int $count = 10): array
    {
        return $this->generate('hashtags', "Generate {$count} relevant hashtags for: {$content}", [
            'max_tokens' => 100,
            'temperature' => 0.5,
        ]);
    }

    public function generateKeywords(string $content): array
    {
        return $this->generate('keywords', "Extract SEO keywords from: {$content}", [
            'max_tokens' => 100,
            'temperature' => 0.3,
        ]);
    }

    public function generateImageAltText(string $imageUrl, string $context = ''): array
    {
        return $this->generate('image_alt', "Generate alt text for an image related to: {$context}", [
            'max_tokens' => 50,
            'temperature' => 0.5,
        ]);
    }

    public function generateSocialCaptions(string $content, string $platform): array
    {
        $prompts = [
            'facebook' => "Write an engaging Facebook post caption for: {$content}",
            'instagram' => "Write an engaging Instagram caption with relevant emojis for: {$content}",
            'linkedin' => "Write a professional LinkedIn post for: {$content}",
            'x' => "Write a concise Twitter/X post for: {$content}",
            'tiktok' => "Write a catchy TikTok caption with trending emojis for: {$content}",
        ];

        $prompt = $prompts[$platform] ?? $prompts['x'];

        return $this->generate('social_captions', $prompt, [
            'max_tokens' => 200,
            'temperature' => 0.8,
        ]);
    }

    public function generateCallToAction(string $content, string $action = 'buy'): array
    {
        return $this->generate('call_to_action', "Write a compelling call-to-action for '{$action}' based on: {$content}", [
            'max_tokens' => 100,
            'temperature' => 0.7,
        ]);
    }

    public function generatePostingTime(string $content, string $audience = 'general'): array
    {
        return $this->generate('posting_time', "Suggest the best posting time (day and hour) for content about '{$content}' for {$audience} audience", [
            'max_tokens' => 100,
            'temperature' => 0.5,
        ]);
    }

    public function translateContent(string $content, string $targetLanguage): array
    {
        return $this->generate('translation', "Translate to {$targetLanguage}: {$content}", [
            'max_tokens' => 1000,
            'temperature' => 0.3,
        ]);
    }

    protected function generate(string $featureType, string $prompt, array $options = []): array
    {
        $tenant = $this->tenantService->getCurrentTenant();

        if (! $tenant || ! $this->openAi) {
            return [
                'status' => 'fallback',
                'output' => $this->getFallbackOutput($featureType),
            ];
        }

        // Check usage limit
        $usedTokens = AiUsage::getTotalTokensThisMonth($tenant->id);
        $limit = $tenant->currentPlan?->ai_tokens_limit ?? 10000;

        if ($usedTokens >= $limit) {
            return [
                'status' => 'limit_reached',
                'message' => 'AI token limit reached for this month',
            ];
        }

        try {
            $response = $this->openAi->chat([
                'model' => $options['model'] ?? 'gpt-3.5-turbo',
                'messages' => [
                    ['role' => 'user', 'content' => $prompt],
                ],
                'max_tokens' => $options['max_tokens'] ?? 150,
                'temperature' => $options['temperature'] ?? 0.7,
            ]);

            $responseData = json_decode($response, true);

            if (isset($responseData['error'])) {
                return [
                    'status' => 'error',
                    'message' => $responseData['error']['message'] ?? 'Unknown error',
                ];
            }

            $output = $responseData['choices'][0]['message']['content'] ?? '';
            $tokensUsed = $responseData['usage']['total_tokens'] ?? 0;

            // Record usage
            AiUsage::create([
                'tenant_id' => $tenant->id,
                'feature_type' => $featureType,
                'model_used' => $options['model'] ?? 'gpt-3.5-turbo',
                'tokens_used' => $tokensUsed,
                'cost' => $this->calculateCost($tokensUsed, $options['model'] ?? 'gpt-3.5-turbo'),
                'input_data' => $prompt,
                'output_data' => $output,
            ]);

            return [
                'status' => 'success',
                'output' => $output,
            ];
        } catch (\Exception $e) {
            Log::error('AI Generation Error', [
                'feature' => $featureType,
                'error' => $e->getMessage(),
            ]);

            return [
                'status' => 'error',
                'message' => $e->getMessage(),
            ];
        }
    }

    protected function calculateCost(int $tokens, string $model): float
    {
        $rates = [
            'gpt-4' => 0.00003,
            'gpt-3.5-turbo' => 0.000002,
            'gpt-4-turbo' => 0.00001,
        ];

        return round(($rates[$model] ?? 0.000002) * $tokens, 6);
    }

    protected function getFallbackOutput(string $featureType): string
    {
        $fallbacks = [
            'seo_title' => 'Amazing Product - Shop Now',
            'meta_description' => 'Discover our amazing product and take advantage of great offers.',
            'product_description' => 'This is a high-quality product perfect for your needs.',
            'blog' => 'Discover more about this topic by exploring our content.',
            'hashtags' => '#business #marketing #growthboost',
            'keywords' => 'business, marketing, products',
            'image_alt' => 'Product image',
            'social_captions' => 'Check out this amazing content! #growthboost',
            'call_to_action' => 'Shop Now',
            'posting_time' => 'Best time to post is between 9 AM and 12 PM',
            'translation' => 'Translation not available',
        ];

        return $fallbacks[$featureType] ?? '';
    }
}
