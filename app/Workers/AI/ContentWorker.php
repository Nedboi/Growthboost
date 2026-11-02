<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\Tenant;
use App\Models\AI\AiMemoryBank;
use App\Services\AI\AiOrchestrator;
use Illuminate\Support\Facades\Log;

class ContentWorker extends AiWorker
{
    protected string $name = 'Content Worker';
    protected string $type = 'content-worker';

    protected AiOrchestrator $orchestrator;

    public function __construct(AiOrchestrator $orchestrator)
    {
        $this->orchestrator = $orchestrator;
    }

    protected function execute(AiEvent $event): mixed
    {
        $action = $event->payload['action'] ?? null;

        return match ($action) {
            'generate' => $this->generateContent($event),
            'optimize' => $this->optimizeContent($event),
            'analyze' => $this->analyzeContent($event),
            'create-blog' => $this->createBlogPost($event),
            'create-product' => $this->createProductDescription($event),
            default => $this->generateContent($event),
        };
    }

    protected function generateContent(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $memory = AiMemoryBank::firstOrNew(['tenant_id' => $tenant->id]);

        $prompt = $event->payload['prompt'] ?? '';
        $contentType = $event->payload['content_type'] ?? 'blog';
        $targetLength = $event->payload['target_length'] ?? 1000;

        $context = $this->buildContentContext($tenant, $memory, $prompt);

        $provider = $this->orchestrator->selectProvider('text');

        $result = $this->callAiProvider($provider, $context, $targetLength);

        $memory->addContentHistory([
            'type' => $contentType,
            'prompt' => $prompt,
            'generated_at' => now(),
        ]);
        $memory->save();

        return [
            'status' => 'success',
            'content' => $result['content'] ?? '',
            'tokens_used' => $result['tokens_used'] ?? 0,
            'provider' => $provider['provider'],
            'model' => $provider['model'],
        ];
    }

    protected function optimizeContent(AiEvent $event): array
    {
        $content = $event->payload['content'] ?? '';
        $optimizationType = $event->payload['optimization_type'] ?? 'seo';

        $prompt = "Optimize the following content for {$optimizationType}: {$content}";

        $provider = $this->orchestrator->selectProvider('text');
        $result = $this->callAiProvider($provider, $prompt, 500);

        return [
            'status' => 'success',
            'optimized_content' => $result['content'] ?? '',
            'optimization_type' => $optimizationType,
        ];
    }

    protected function analyzeContent(AiEvent $event): array
    {
        $content = $event->payload['content'] ?? '';

        $analysis = [
            'word_count' => str_word_count($content),
            'readability_score' => $this->calculateReadability($content),
            'seo_score' => $this->calculateSeoScore($content),
            'sentiment' => $this->analyzeSentiment($content),
            'keywords' => $this->extractKeywords($content),
        ];

        return [
            'status' => 'success',
            'analysis' => $analysis,
        ];
    }

    protected function createBlogPost(AiEvent $event): array
    {
        $topic = $event->payload['topic'] ?? '';
        $outline = $event->payload['outline'] ?? [];
        $tone = $event->payload['tone'] ?? 'professional';

        $prompt = "Create a comprehensive blog post about: {$topic}. Tone: {$tone}.";

        if (!empty($outline)) {
            $prompt .= " Outline: " . json_encode($outline);
        }

        $provider = $this->orchestrator->selectProvider('text');
        $result = $this->callAiProvider($provider, $prompt, 1500);

        return [
            'status' => 'success',
            'title' => $event->payload['title'] ?? 'AI Generated Blog Post',
            'content' => $result['content'] ?? '',
            'type' => 'blog',
        ];
    }

    protected function createProductDescription(AiEvent $event): array
    {
        $productName = $event->payload['product_name'] ?? '';
        $productFeatures = $event->payload['features'] ?? [];
        $targetAudience = $event->payload['target_audience'] ?? 'general';

        $prompt = "Create a compelling product description for: {$productName}. Features: " . implode(', ', $productFeatures) . ". Target audience: {$targetAudience}.";

        $provider = $this->orchestrator->selectProvider('text');
        $result = $this->callAiProvider($provider, $prompt, 300);

        return [
            'status' => 'success',
            'product_name' => $productName,
            'description' => $result['content'] ?? '',
            'type' => 'product_description',
        ];
    }

    protected function buildContentContext(Tenant $tenant, AiMemoryBank $memory, string $prompt): string
    {
        $context = $prompt;

        $profile = $memory->profile ?? [];
        if (!empty($profile['industry'])) {
            $context .= " Industry: {$profile['industry']}.";
        }

        if (!empty($profile['brand_voice'])) {
            $context .= " Brand voice: {$profile['brand_voice']}.";
        }

        if (!empty($profile['target_audience'])) {
            $context .= " Target audience: {$profile['target_audience']}.";
        }

        return $context;
    }

    /**
     * Gap A1 migration: delegates to the AiProviderManager instead of
     * embedding raw HTTP. Same legacy envelope contract as before.
     */
    protected function callAiProvider(array $provider, string $prompt, int $maxTokens = 1000): array
    {
        try {
            $response = app(\App\Services\AI\Providers\AiProviderManager::class)->attempt(
                fn (\App\Contracts\AI\AIProviderInterface $ai) => $ai->complete(
                    \App\Contracts\AI\AiProviderRequest::text($prompt, (string) ($provider['model'] ?? ''), $maxTokens)
                ),
                $provider['provider'] ?? null,
                'content-worker'
            );

            return $response->toLegacyResult();
        } catch (\App\Services\AI\Providers\AiProviderException $e) {
            Log::channel('ai')->error('AI Provider Error', array_merge($e->context(), [
                'worker' => 'content-worker',
                'error' => $e->getMessage(),
            ]));

            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    protected function calculateReadability(string $content): float
    {
        $words = str_word_count($content);
        $sentences = preg_match_all('/[.!?]+/', $content);
        $avgWordsPerSentence = $sentences > 0 ? $words / $sentences : 0;

        return 206.835 - (1.015 * $avgWordsPerSentence) - (84.6 * 0);
    }

    protected function calculateSeoScore(string $content): float
    {
        $score = 0;
        $score += min(30, str_word_count($content) / 10);
        $score += min(20, substr_count(strtolower($content), 'the'));
        $score += min(20, substr_count(strtolower($content), 'and'));
        $score += min(30, substr_count(strtolower($content), '.'));

        return min(100, $score);
    }

    protected function analyzeSentiment(string $content): string
    {
        $positiveWords = ['good', 'great', 'excellent', 'amazing', 'wonderful', 'fantastic'];
        $negativeWords = ['bad', 'terrible', 'awful', 'horrible', 'poor', 'worst'];

        $content = strtolower($content);
        $positiveCount = 0;
        $negativeCount = 0;

        foreach ($positiveWords as $word) {
            $positiveCount += substr_count($content, $word);
        }

        foreach ($negativeWords as $word) {
            $negativeCount += substr_count($content, $word);
        }

        if ($positiveCount > $negativeCount) {
            return 'positive';
        } elseif ($negativeCount > $positiveCount) {
            return 'negative';
        }

        return 'neutral';
    }

    protected function extractKeywords(string $content): array
    {
        $stopWords = ['the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for', 'of', 'with', 'by'];
        $words = str_word_count(strtolower($content), 1);
        $keywords = [];

        foreach ($words as $word) {
            if (strlen($word) > 3 && !in_array($word, $stopWords)) {
                $keywords[] = $word;
            }
        }

        return array_unique($keywords);
    }
}