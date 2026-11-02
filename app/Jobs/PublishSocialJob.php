<?php

namespace App\Jobs;

use App\Enums\PostStatus;
use App\Enums\StatusEnum;
use App\Models\Product;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class PublishSocialJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // NOTE: do NOT declare `protected string $queue` here — Queueable already
    // defines an untyped $queue and the typed redeclaration is a fatal error.
    protected int $timeout = 60;

    public function __construct(
        public readonly Product $product,
        public readonly string $platform,
        public readonly string $contentType,
        public readonly array $content
    ) {
        $this->queue = 'ai-high';
    }

    public function handle(): void
    {
        $tenant = $this->product->tenant;

        if (!$tenant) {
            return;
        }

        $this->scheduleContent($tenant);
    }

    protected function scheduleContent($tenant): void
    {
        $accounts = $tenant->socialAccounts()->where('is_connected', 1)->where('status', 1)->get();

        if ($accounts->isEmpty()) {
            Log::channel('ai')->warning('No connected social accounts for platform', [
                'tenant_id' => $tenant->id,
                'platform' => $this->platform,
            ]);
            return;
        }

        $filteredAccounts = $accounts->where('platform', $this->platform);

        if ($filteredAccounts->isEmpty()) {
            Log::channel('ai')->debug('No connected social accounts for specific platform', [
                'tenant_id' => $tenant->id,
                'platform' => $this->platform,
            ]);
            return;
        }

        $scheduledAt = $this->determineScheduleTime($tenant);

        foreach ($filteredAccounts as $account) {
            $this->createScheduledPost($tenant, $account, $scheduledAt);
        }
    }

    protected function createScheduledPost($tenant, SocialAccount $account, \DateTime $scheduledAt): void
    {
        $post = SocialPost::create([
            'tenant_id' => $tenant->id,
            'user_id' => $tenant->users()->first()?->id,
            'account_id' => $account->id,
            'platform_id' => $account->platform_id,
            'content' => $this->formatContent(),
            'is_scheduled' => StatusEnum::true->status(),
            'schedule_time' => $scheduledAt,
            'is_draft' => StatusEnum::false->status(),
            'status' => strval(PostStatus::SCHEDULE->value),
        ]);

        Log::channel('ai')->info('Scheduled social post created', [
            'post_id' => $post->id,
            'tenant_id' => $tenant->id,
            'platform' => $this->platform,
            'type' => $this->contentType,
        ]);
    }

    protected function formatContent(): string
    {
        $content = $this->content;
        $lines = [];

        if (isset($content['caption'])) {
            $lines[] = $content['caption'];
        }

        if (isset($content['text'])) {
            $lines[] = $content['text'];
        }

        if (isset($content['description'])) {
            $lines[] = $content['description'];
        }

        if (!empty($lines)) {
            return implode("\n\n", $lines);
        }

        return json_encode($content);
    }

    protected function getContentTypeEnumValue(): string
    {
        $enumMap = [
            'feed' => 'feed',
            'story' => 'story',
            'reel' => 'reel',
            'caption' => 'caption',
            'description' => 'description',
        ];

        return $enumMap[$this->contentType] ?? $this->contentType;
    }

    protected function determineScheduleTime($tenant): \DateTime
    {
        $timezone = $tenant->timezone ?? config('app.timezone', 'UTC');
        $now = now()->setTimezone($timezone);

        $slots = [
            ['hour' => 9, 'minute' => 0],
            ['hour' => 13, 'minute' => 0],
            ['hour' => 18, 'minute' => 0],
        ];

        $slot = $slots[array_rand($slots)];

        return $now->setTime($slot['hour'], $slot['minute'])->addDay();
    }

    public function getQueue(): string
    {
        return 'ai-high';
    }
}