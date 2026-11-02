<?php

namespace App\Services\AI;

use App\Events\AI\ContentGenerated;
use App\Events\AI\ContentScheduled;
use App\Events\AI\ContentPublished;
use App\Events\AI\GenericAiEvent;
use App\Jobs\AI\ProcessAiEvent;
use App\Models\Tenant;
use App\Models\AI\DigitalAsset;
use App\Models\AI\ContentIntent;
use App\Models\AI\AiMemoryBank;
use App\Models\AI\AiKnowledgeVault;
use App\Workers\AI\ContentWorker;
use App\Workers\AI\SmoWorker;
use App\Workers\AI\SeoWorker;
use App\Workers\AI\AnalyticsWorker;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AiContentFactory
{
    protected AiOrchestrator $orchestrator;
    protected AiScheduler $scheduler;
    protected ContentWorker $contentWorker;
    protected SmoWorker $smoWorker;
    protected SeoWorker $seoWorker;
    protected AnalyticsWorker $analyticsWorker;

    public function __construct()
    {
        $this->orchestrator = new AiOrchestrator();
        $this->scheduler = new AiScheduler();
        $this->contentWorker = new ContentWorker($this->orchestrator);
        $this->smoWorker = new SmoWorker($this->orchestrator, new \App\Services\PublisherService());
        $this->seoWorker = new SeoWorker($this->orchestrator);
        $this->analyticsWorker = new AnalyticsWorker();
    }

    public function processDigitalAsset(DigitalAsset $asset): array
    {
        $tenant = $asset->tenant;
        $memory = AiMemoryBank::firstOrNew(['tenant_id' => $tenant->id]);

        $results = [
            'asset_id' => $asset->id,
            'generated_content' => [],
        ];

        $content = $this->analyzeAndGenerateContent($asset, $memory);
        $results['generated_content'][] = $content;

        if ($asset->category === 'product') {
            $websiteContent = $this->generateWebsiteContent($asset, $memory);
            $results['generated_content'][] = $websiteContent;
        }

        $seoOptimized = $this->optimizeForSeo($content, $asset);
        $results['generated_content'][] = $seoOptimized;

        $smoContent = $this->generateSocialContent($content, $asset);
        $results['generated_content'][] = $smoContent;

        $event = new ContentGenerated(
            $tenant,
            Str::uuid()->toString(),
            'blog',
            $results['generated_content'][0],
            ['asset_id' => $asset->id, 'memory_used' => true]
        );
        dispatch(new ProcessAiEvent($event));

        return $results;
    }

    protected function analyzeAndGenerateContent(DigitalAsset $asset, AiMemoryBank $memory): array
    {
        $intent = $asset->extracted_metadata['primary_intent'] ?? 'blog';
        $topic = $asset->title ?? 'Generated Content';
        $tone = $memory->preferences['tone'] ?? 'professional';

        return [
            'type' => $intent,
            'title' => $topic,
            'body' => "This content was generated from asset: {$asset->title}",
            'excerpt' => $asset->description ?? '',
            'tags' => $asset->tags ?? [],
            'metadata' => [
                'source_asset_id' => $asset->id,
                'intent' => $intent,
                'tone' => $tone,
            ],
        ];
    }

    protected function generateWebsiteContent(DigitalAsset $asset, AiMemoryBank $memory): array
    {
        $content = $this->analyzeAndGenerateContent($asset, $memory);

        $content['type'] = 'product';
        $content['body'] = "Product: {$content['title']}\n\nDescription: " . ($asset->description ?? '');

        $event = new ContentGenerated(
            $asset->tenant,
            Str::uuid()->toString(),
            'product',
            $content,
            ['asset_id' => $asset->id, 'sync_to_website' => true]
        );
        dispatch(new ProcessAiEvent($event));

        return $content;
    }

    protected function optimizeForSeo(array $content, DigitalAsset $asset): array
    {
        $seoEvent = new GenericAiEvent(
            $asset->tenant,
            'seo-worker',
            [
                'action' => 'optimize',
                'url' => $asset->extracted_metadata['url'] ?? '',
                'keywords' => $asset->tags ?? [],
                'content' => $content['body'] ?? '',
            ]
        );

        return [
            'type' => 'seo_optimized',
            'content' => $content,
            'seo_metadata' => [
                'keywords' => $asset->tags ?? [],
                'meta_title' => $content['title'],
                'meta_description' => Str::limit($content['excerpt'] ?? $content['body'] ?? '', 160),
            ],
        ];
    }

    protected function generateSocialContent(array $content, DigitalAsset $asset): array
    {
        $platforms = $asset->extracted_metadata['platforms'] ?? ['facebook', 'twitter', 'linkedin'];

        $socialContent = [];
        foreach ($platforms as $platform) {
            $socialContent[] = [
                'platform' => $platform,
                'content' => $this->adaptContentForPlatform($content, $platform),
                'hashtags' => $this->generateHashtags($content, $platform),
                'media' => $asset->file_path,
            ];
        }

        return [
            'type' => 'social',
            'platform_contents' => $socialContent,
        ];
    }

    protected function adaptContentForPlatform(array $content, string $platform): string
    {
        $body = $content['body'] ?? '';

        return match ($platform) {
            'twitter' => Str::limit($body, 280),
            'facebook' => $body,
            'linkedin' => Str::limit($body, 1300),
            'instagram' => $content['excerpt'] ?? Str::limit($body, 2200),
            default => $body,
        };
    }

    protected function generateHashtags(array $content, string $platform): array
    {
        $tags = $content['tags'] ?? [];
        $keywords = [];

        foreach ($tags as $tag) {
            $keywords[] = '#' . Str::slug($tag);
        }

        return $keywords;
    }

    public function createContentFromIntent(ContentIntent $intent): array
    {
        $tenant = $intent->tenant;
        $memory = AiMemoryBank::firstOrNew(['tenant_id' => $tenant->id]);

        $knowledge = AiKnowledgeVault::where('tenant_id', $tenant->id)
            ->where('is_indexed', true)
            ->get();

        $content = $this->generateContentBasedOnIntent($intent, $memory, $knowledge);

        $event = new ContentGenerated(
            $tenant,
            Str::uuid()->toString(),
            $intent->primary_intent,
            $content,
            ['intent_id' => $intent->id, 'knowledge_used' => true]
        );
        dispatch(new ProcessAiEvent($event));

        return $content;
    }

    protected function generateContentBasedOnIntent(
        ContentIntent $intent,
        AiMemoryBank $memory,
        $knowledge
    ): array {
        $prompt = "Generate content with intent: {$intent->primary_intent}. Title: {$intent->title}.";

        if ($intent->description) {
            $prompt .= " Description: {$intent->description}.";
        }

        if ($knowledge->isNotEmpty()) {
            $prompt .= " Use knowledge from: " . $knowledge->pluck('title')->join(', ');
        }

        $event = new GenericAiEvent(
            $intent->tenant,
            'content-worker',
            [
                'action' => 'generate',
                'prompt' => $prompt,
                'content_type' => $intent->primary_intent,
            ]
        );

        return $this->orchestrator->route($event);
    }

    public function distributeContent(array $content, ContentIntent $intent): array
    {
        $tenant = $intent->tenant;
        $results = [];

        foreach ($intent->target_platforms as $platform) {
            $event = new GenericAiEvent(
                $tenant,
                'smo-worker',
                [
                    'action' => 'publish',
                    'content' => $content['body'] ?? $content['title'] ?? '',
                    'platform' => $platform,
                ]
            );

            $results[$platform] = $this->orchestrator->route($event);
        }

        return $results;
    }

    public function scheduleContent(array $content, ContentIntent $intent): array
    {
        $tenant = $intent->tenant;

        $scheduledAt = $intent->publish_window_start ?? now()->addHour();
        $carbonAt = \Illuminate\Support\Carbon::parse($scheduledAt);

        $event = new ContentScheduled(
            $tenant,
            Str::uuid()->toString(),
            (string) ($intent->target_platforms[0] ?? 'facebook'),
            $carbonAt,
            $content
        );

        dispatch(new ProcessAiEvent($event));

        return [
            'status' => 'success',
            'scheduled_at' => $carbonAt->toIso8601String(),
            'platforms' => $intent->target_platforms,
        ];
    }

    public function runFullPipeline(DigitalAsset $asset): array
    {
        $results = [];

        $analysisResults = $this->processDigitalAsset($asset);
        $results['analysis'] = $analysisResults;

        $intent = ContentIntent::where('tenant_id', $asset->tenant_id)
            ->where('status', 'active')
            ->first();

        if ($intent) {
            $distributionResults = $this->distributeContent($analysisResults['generated_content'][0], $intent);
            $results['distribution'] = $distributionResults;
        }

        $analyticsEvent = new GenericAiEvent(
            $asset->tenant,
            'analytics-worker',
            [
                'action' => 'track',
                'content_id' => $analysisResults['asset_id'],
                'value' => $asset->engagement_score ?? 0,
            ]
        );

        $this->orchestrator->route($analyticsEvent);

        return $results;
    }
}