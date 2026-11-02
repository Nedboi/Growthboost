<?php

namespace App\Jobs;

use App\Enums\PostStatus;
use App\Models\Content;
use App\Models\ContentPlatformVersion;
use App\Models\SocialPost;
use App\Services\PlatformAdaptationService;
use App\Services\PublisherService;
use App\Services\TenantService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class PublishingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $maxExceptions = 3;

    public int $timeout = 300;

    public function __construct(
        public Content $content,
        public array $platforms = [],
        public ?ContentPlatformVersion $platformVersion = null
    ) {}

    public function handle(
        PlatformAdaptationService $adaptationService,
        TenantService $tenantService,
        PublisherService $publisherService
    ): void {
        try {
            if (! $tenantService->checkUsageLimit('posts', 1)) {
                throw new \Exception('Post publishing limit reached');
            }

            if (! $this->platformVersion) {
                $adaptedContent = $adaptationService->adaptContent($this->content);

                foreach ($adaptedContent as $platform => $data) {
                    $this->publishToPlatform($publisherService, $platform, $data);
                }
            } else {
                $this->publishToPlatform(
                    $publisherService,
                    $this->platformVersion->platform,
                    $this->platformVersion->toArray()
                );
            }

            $tenantService->recordUsage('posts', count($this->platforms) ?: 1);

            // POD community feed + notifications are driven by the
            // SocialPostPublished event dispatched per successful publish
            // (idempotent, permalink-aware). No legacy duplicate path here.

        } catch (\Exception $e) {
            Log::error('Publishing Job Failed', [
                'content_id' => $this->content->id,
                'error' => $e->getMessage(),
            ]);

            if ($this->platformVersion) {
                $this->platformVersion->markAsFailed($e->getMessage());
            }

            throw $e;
        }
    }

    protected function publishToPlatform(PublisherService $publisherService, string $platform, array $data): void
    {
        $tenant = app('tenant');
        $socialAccounts = $tenant->socialAccounts()
            ->whereHas('platform', function ($q) use ($platform) {
                $q->where('slug', $platform);
            })
            ->where('is_connected', 1)
            ->get();

        foreach ($socialAccounts as $account) {
            $this->publishToAccount($publisherService, $account, $platform, $data);
        }
    }

    protected function publishToAccount(PublisherService $publisherService, $account, string $platform, array $data): void
    {
        $post = SocialPost::create([
            'tenant_id' => $account->tenant_id,
            'account_id' => $account->id,
            'platform_id' => $account->platform_id,
            'user_id' => $account->user_id,
            'content' => $data['content'] ?? '',
            'title' => $data['title'] ?? '',
            'excerpt' => $data['excerpt'] ?? '',
            'hashtags' => $data['hashtags'] ?? [],
            'status' => strval(PostStatus::PENDING->value),
        ]);

        if ($this->platformVersion) {
            $this->platformVersion->status = 'pending';
            $this->platformVersion->save();
        }

        $result = $publisherService->publishToAccount($this->content, $account, $platform);

        if ($result['status'] === 'success') {
            Log::info('Publishing successful', [
                'account_id' => $account->id,
                'platform' => $platform,
                'post_id' => $post->id,
            ]);

            if ($this->platformVersion) {
                $this->platformVersion->markAsPublished($result['external_id'] ?? $post->id);
            }

            $post->update([
                'status' => strval(PostStatus::SUCCESS->value),
                'platform_response' => $result['response'] ?? null,
                'external_url' => $result['url'] ?? $post->link,
            ]);

            try {
                $fresh = $post->fresh(['account.platform']);
                if ($fresh && $fresh->account) {
                    \App\Events\Pod\SocialPostPublished::dispatch(
                        userId: (int) ($fresh->user_id ?? $account->user_id),
                        tenantId: $fresh->tenant_id ? (int) $fresh->tenant_id : ($account->tenant_id ? (int) $account->tenant_id : null),
                        socialAccountId: (int) $fresh->account_id,
                        platform: strtolower($platform),
                        socialPostId: (int) $fresh->id,
                        externalPostId: \App\Services\Pod\PodCommunityService::resolveExternalId($fresh),
                        permalink: \App\Services\Pod\PodCommunityService::resolvePermalink($fresh),
                        caption: is_string($fresh->content) ? mb_substr($fresh->content, 0, 500) : null,
                        media: null,
                        publishedAt: optional($fresh->updated_at)->toDateTimeString(),
                    );
                }
            } catch (\Throwable $e) {
                Log::warning('POD dispatch skipped', ['post_id' => $post->id ?? null, 'error' => $e->getMessage()]);
            }
        } else {
            Log::error('Publishing failed', [
                'account_id' => $account->id,
                'platform' => $platform,
                'error' => $result['message'] ?? 'Unknown error',
            ]);

            $post->update(['status' => strval(PostStatus::FAILED->value)]);

            if ($this->platformVersion) {
                $this->platformVersion->markAsFailed($result['message'] ?? 'Unknown error');
            }
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Publishing Job Failed Permanently', [
            'content_id' => $this->content->id,
            'platform_version_id' => $this->platformVersion?->id,
            'error' => $exception->getMessage(),
        ]);

        if ($this->platformVersion) {
            $this->platformVersion->update([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
            ]);
        }
    }
}
