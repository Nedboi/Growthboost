<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Events\AI\ContentGenerated;
use App\Events\AI\ContentScheduled;
use App\Events\AI\ContentPublished;
use App\Models\Tenant;
use App\Models\AI\AiMemoryBank;
use App\Models\SocialPost;
use App\Models\SocialAccount;
use App\Models\MediaPlatform;
use App\Services\AI\AiOrchestrator;
use App\Services\PublisherService;
use Illuminate\Support\Facades\Log;

class SmoWorker extends AiWorker
{
    protected string $name = 'SMO Worker';
    protected string $type = 'smo-worker';

    protected AiOrchestrator $orchestrator;
    protected PublisherService $publisherService;

    public function __construct(AiOrchestrator $orchestrator, PublisherService $publisherService)
    {
        $this->orchestrator = $orchestrator;
        $this->publisherService = $publisherService;
    }

    protected function execute(AiEvent $event): mixed
    {
        $action = $event->payload['action'] ?? 'publish';

        return match ($action) {
            'publish' => $this->publishContent($event),
            'schedule' => $this->scheduleContent($event),
            'analyze' => $this->analyzePerformance($event),
            'optimize' => $this->optimizePost($event),
            'generate' => $this->generateSocialContent($event),
            default => $this->publishContent($event),
        };
    }

    protected function publishContent(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $content = $event->payload['content'] ?? '';
        $platform = $event->payload['platform'] ?? null;
        $postId = $event->payload['post_id'] ?? null;

        if ($postId) {
            return $this->publishExistingPost($event, $postId);
        }

        if ($platform) {
            return $this->publishToPlatform($event, $platform);
        }

        return $this->publishToAllPlatforms($event);
    }

    protected function scheduleContent(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $content = $event->payload['content'] ?? '';
        $platform = $event->payload['platform'] ?? null;
        $scheduledAt = $event->payload['scheduled_at'] ?? now()->addHour();

        // social_posts.account_id is NOT NULL — refuse early instead of a query error.
        $accountId = SocialAccount::where('tenant_id', $tenant->id)->orderBy('id')->value('id');
        if (! $accountId) {
            return ['status' => 'error', 'message' => 'No connected social accounts'];
        }

        $post = SocialPost::create([
            'tenant_id' => $tenant->id,
            'account_id' => $accountId,
            'content' => $content,
            'platform_id' => $platform ? $this->getPlatformId($platform) : null,
            'status' => strval(\App\Enums\PostStatus::SCHEDULE->value),
            'is_scheduled' => \App\Enums\StatusEnum::true->status(),
            'schedule_time' => $scheduledAt instanceof \DateTimeInterface ? $scheduledAt->format('Y-m-d H:i:s') : $scheduledAt,
        ]);

        $eventPayload = [
            'content_id' => $post->id,
            'platform' => $platform,
            'scheduled_at' => $scheduledAt,
        ];

        $scheduleEvent = new ContentScheduled(
            $tenant,
            $post->id,
            (string) $platform,
            \Illuminate\Support\Carbon::parse($scheduledAt),
            $eventPayload
        );
        dispatch(new \App\Jobs\AI\ProcessAiEvent($scheduleEvent));

        return [
            'status' => 'success',
            'post_id' => $post->id,
            'platform' => $platform,
            'scheduled_at' => $scheduledAt,
        ];
    }

    protected function analyzePerformance(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $postId = $event->payload['post_id'] ?? null;

        $post = SocialPost::with(['account', 'platform'])->find($postId);

        if (!$post) {
            return ['status' => 'error', 'message' => 'Post not found'];
        }

        $analysis = [
            'post_id' => $post->id,
            'platform' => $post->platform->name ?? 'unknown',
            'content_length' => strlen($post->content),
            'hashtags_count' => substr_count($post->content, '#'),
            'mentions_count' => substr_count($post->content, '@'),
            'status' => $post->status,
        ];

        $analysis['engagement_score'] = $this->calculateEngagementScore($post);

        return [
            'status' => 'success',
            'analysis' => $analysis,
        ];
    }

    protected function optimizePost(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $content = $event->payload['content'] ?? '';
        $platform = $event->payload['platform'] ?? 'facebook';

        $provider = $this->orchestrator->selectProvider('text');

        $prompt = "Optimize this social media post for {$platform}. Content: {$content}. Include relevant hashtags and emojis if appropriate.";

        $result = $this->callAiProvider($provider, $prompt, 200);

        return [
            'status' => 'success',
            'original_content' => $content,
            'optimized_content' => $result['content'] ?? '',
            'platform' => $platform,
        ];
    }

    protected function generateSocialContent(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $topic = $event->payload['topic'] ?? '';
        $platform = $event->payload['platform'] ?? 'facebook';
        $tone = $event->payload['tone'] ?? 'professional';
        $length = $event->payload['length'] ?? 'medium';

        $provider = $this->orchestrator->selectProvider('text');

        $prompt = "Generate a social media post for {$platform} about: {$topic}. Tone: {$tone}. Length: {$length}.";

        $result = $this->callAiProvider($provider, $prompt, 200);

        $content = $result['content'] ?? '';

        // social_posts.account_id is NOT NULL — refuse early instead of a query error.
        $accountId = SocialAccount::where('tenant_id', $tenant->id)->orderBy('id')->value('id');
        if (! $accountId) {
            return ['status' => 'error', 'message' => 'No connected social accounts'];
        }

        $post = SocialPost::create([
            'tenant_id' => $tenant->id,
            'account_id' => $accountId,
            'content' => $content,
            'platform_id' => $this->getPlatformId($platform),
            'status' => strval(\App\Enums\PostStatus::PENDING->value),
        ]);

        return [
            'status' => 'success',
            'post_id' => $post->id,
            'content' => $content,
            'platform' => $platform,
        ];
    }

    protected function publishToAllPlatforms(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $content = $event->payload['content'] ?? '';

        $accounts = SocialAccount::where('tenant_id', $tenant->id)
            ->where('is_connected', true)
            ->with('platform')
            ->get();

        if ($accounts->isEmpty()) {
            return ['status' => 'error', 'message' => 'No connected social accounts'];
        }

        $results = [];
        foreach ($accounts as $account) {
            $result = $this->publishToPlatform($event, $account->platform->slug);
            $results[] = $result;
        }

        return [
            'status' => 'success',
            'results' => $results,
        ];
    }

    protected function publishToPlatform(AiEvent $event, string $platform): array
    {
        $tenant = $event->tenant;
        $content = $event->payload['content'] ?? '';

        $accounts = SocialAccount::where('tenant_id', $tenant->id)
            ->whereHas('platform', fn($q) => $q->where('slug', $platform))
            ->where('is_connected', true)
            ->get();

        if ($accounts->isEmpty()) {
            return ['status' => 'error', 'message' => 'No connected accounts for platform: ' . $platform];
        }

        $results = [];
        foreach ($accounts as $account) {
            $result = $this->publishPostToAccount($content, $account, $platform);
            $results[] = $result;
        }

        return [
            'status' => 'success',
            'platform' => $platform,
            'results' => $results,
        ];
    }

    protected function publishExistingPost(AiEvent $event, $postId): array
    {
        $post = SocialPost::where('tenant_id', $event->tenant->id)->find($postId);

        if (! $post) {
            return ['status' => 'error', 'message' => 'Post not found'];
        }

        $platform = $post->platform?->slug ?? 'facebook';

        $result = $this->publishToPlatform($event, $platform);

        $post->status = strval(\App\Enums\PostStatus::PENDING->value);
        $post->save();

        return $result;
    }

    protected function publishPostToAccount(string $content, SocialAccount $account, string $platform): array
    {
        $post = new SocialPost();
        $post->tenant_id = $account->tenant_id;
        $post->user_id = $account->user_id;
        $post->content = $content;
        $post->account_id = $account->id;
        $post->platform_id = $account->platform_id;

        try {
            $result = $this->publisherService->publishToAccount(
                new \App\Models\Content(['content' => $content]),
                $account,
                $platform
            );

            if (isset($result['status']) && $result['status'] === 'success') {
                $post->status = strval(\App\Enums\PostStatus::SUCCESS->value);
                $post->platform_response = $result['response'] ?? [];
                $post->save();

                $event = new ContentPublished(
                    $account->tenant ?? $account->user->tenant,
                    (string) $post->id,
                    $platform,
                    (string) $post->id,
                    $result['response'] ?? []
                );
                dispatch(new \App\Jobs\AI\ProcessAiEvent($event));

                return [
                    'status' => 'success',
                    'account_id' => $account->id,
                    'platform' => $platform,
                    'response' => $result['response'] ?? [],
                ];
            }

            $post->status = strval(\App\Enums\PostStatus::FAILED->value);
            $post->save();

            return [
                'status' => 'error',
                'account_id' => $account->id,
                'platform' => $platform,
                'message' => $result['message'] ?? 'Failed to publish',
            ];
        } catch (\Exception $e) {
            $post->status = strval(\App\Enums\PostStatus::FAILED->value);
            $post->save();

            return [
                'status' => 'error',
                'account_id' => $account->id,
                'platform' => $platform,
                'message' => $e->getMessage(),
            ];
        }
    }

    protected function getPlatformId(string $platform): ?int
    {
        $platformModel = MediaPlatform::where('slug', $platform)->first();
        return $platformModel?->id;
    }

    protected function calculateEngagementScore(SocialPost $post): float
    {
        $metrics = $post->postAnalytic()->first();
        
        if (!$metrics) {
            $impressions = $metrics->impressions ?? 0;
            $likes = $metrics->likes ?? 0;
            $comments = $metrics->comments ?? 0;
            $shares = $metrics->shares ?? 0;

            if ($impressions === 0) {
                return 0;
            }

            return (($likes + $comments + $shares) / $impressions) * 100;
        }

        return $metrics->engagement_rate;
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
                'smo-worker'
            );

            return $response->toLegacyResult();
        } catch (\App\Services\AI\Providers\AiProviderException $e) {
            Log::channel('ai')->error('AI Provider Error', array_merge($e->context(), [
                'worker' => 'smo-worker',
                'error' => $e->getMessage(),
            ]));

            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }
}