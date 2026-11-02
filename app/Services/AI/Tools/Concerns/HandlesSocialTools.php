<?php

namespace App\Services\AI\Tools\Concerns;

use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Models\SocialContent;
use App\Models\SocialPost;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolResult;
use App\Services\AnalyticsService;
use Illuminate\Support\Str;

trait HandlesSocialTools
{
    protected function getSocialAccounts(ToolContext $ctx): ToolResult
    {
        $accounts = SocialAccount::query()
            ->where('tenant_id', $ctx->tenant->id)
            ->get(['id', 'platform_id', 'platform', 'name', 'is_connected']);

        // Resolve platform labels without touching $a->platform() relation:
        // the `platform` string column shadows the relation name on attribute
        // access, so load labels via MediaPlatform keyed by platform_id.
        $labels = MediaPlatform::whereIn('id', $accounts->pluck('platform_id')->filter()->unique()->all())
            ->pluck('slug', 'id');

        return ToolResult::success([
            'count' => $accounts->count(),
            'accounts' => $accounts->map(fn ($a) => [
                'account_id' => $a->id,
                'platform' => $a->getAttributeFromArray('platform') ?? ($labels[$a->getAttributeFromArray('platform_id')] ?? null),
                'name' => $a->name,
                'connected' => (bool) $a->is_connected,
            ])->all(),
        ], 'Connected social accounts retrieved.');
    }

    protected function getSocialPosts(ToolContext $ctx, array $args): ToolResult
    {
        $query = SocialContent::forTenant($ctx->tenant->id);

        if (! empty($args['platform'])) {
            $query->byPlatform((string) $args['platform']);
        }

        $limit = min(25, max(1, (int) ($args['limit'] ?? 10)));

        $posts = $query->orderByDesc('published_at')->limit($limit)->get();

        return ToolResult::success([
            'count' => $posts->count(),
            'posts' => $posts->map(fn ($p) => [
                'social_content_id' => $p->id,
                'platform' => $p->platform,
                'post_type' => $p->post_type ?? null,
                'caption' => Str::limit((string) $p->caption, 280),
                'permalink' => $p->permalink ?? null,
                'published_at' => $p->published_at?->toIso8601String(),
            ])->all(),
        ], 'Social posts retrieved.');
    }

    protected function getSocialPost(ToolContext $ctx, array $args): ToolResult
    {
        $post = SocialContent::forTenant($ctx->tenant->id)->find((int) $args['social_content_id']);

        if (! $post) {
            return ToolResult::error('SOCIAL_CONTENT_NOT_FOUND', 'The requested social post does not exist.');
        }

        return ToolResult::success([
            'social_content_id' => $post->id,
            'platform' => $post->platform,
            'platform_post_id' => $post->platform_post_id,
            'post_type' => $post->post_type ?? null,
            'caption' => $post->caption,
            'media_url' => $post->media_url,
            'thumbnail_url' => $post->thumbnail_url,
            'permalink' => $post->permalink,
            'published_at' => $post->published_at?->toIso8601String(),
            'conversion_status' => $post->conversion_status,
        ], 'Social post retrieved.');
    }

    protected function getSocialAnalytics(ToolContext $ctx, array $args): ToolResult
    {
        $days = min(365, max(1, (int) ($args['days'] ?? 30)));

        $engagement = app(AnalyticsService::class)->getEngagement($ctx->tenant->id, $days);

        return ToolResult::success(
            array_merge(['period_days' => $days], $engagement),
            'Social analytics retrieved.'
        );
    }

    protected function createSocialPostDraft(ToolContext $ctx, array $args): ToolResult
    {
        if (! empty($args['product_id'])) {
            $owned = \App\Models\Product::forTenant($ctx->tenant->id)
                ->whereKey((int) $args['product_id'])->exists();

            if (! $owned) {
                return ToolResult::error('PRODUCT_NOT_FOUND', 'The referenced product does not exist.');
            }
        }

        $platformId = $this->platformId((string) $args['platform']);

        if (! $platformId) {
            return ToolResult::error('UNKNOWN_PLATFORM', 'The requested social platform is not configured in GrowthBoost.');
        }

        // social_posts.account_id is NOT NULL at DB level — bail out with a
        // clear, actionable error instead of letting the insert throw a 500.
        $accountId = $this->defaultAccountId($ctx);

        if (! $accountId) {
            return ToolResult::error(
                'NO_SOCIAL_ACCOUNT',
                'No social account is connected for this business. Connect a social account in GrowthBoost before drafting posts.'
            );
        }

        // social_posts.status is an INT enum (PostStatus) — never a string.
        $post = SocialPost::create([
            'tenant_id' => $ctx->tenant->id,
            'account_id' => $accountId,
            'platform_id' => $platformId,
            'content' => (string) $args['content'],
            'status' => strval(\App\Enums\PostStatus::SCHEDULE->value),
            'is_scheduled' => \App\Enums\StatusEnum::true->status(),
            'is_draft' => \App\Enums\StatusEnum::true->status(),
            'product_id' => ! empty($args['product_id']) ? (int) $args['product_id'] : null,
        ]);

        return ToolResult::success([
            'post_id' => $post->id,
            'status' => $post->status,
        ], 'Social post draft created as scheduled. Publishing requires merchant action or approved publish_social_post.');
    }

    protected function publishSocialPost(ToolContext $ctx, array $args): ToolResult
    {
        // Publication is delegated to the existing SMO worker pipeline which
        // resolves the tenant's own connected account. This handler only runs
        // after PUBLISH approval, so queue it rather than run inline.
        $event = new \App\Events\AI\GenericAiEvent(
            $ctx->tenant,
            'smo-worker',
            [
                'action' => 'publish',
                'content' => (string) $args['content'],
                'platform' => (string) $args['platform'],
                'post_id' => isset($args['post_id']) ? (int) $args['post_id'] : null,
                'requested_by_tool' => 'publish_social_post',
            ]
        );

        dispatch(new \App\Jobs\AI\ProcessAiEvent($event));

        return ToolResult::success([
            'queued' => true,
            'platform' => $args['platform'],
        ], 'Social publish queued through the tenant\'s connected account.');
    }

    /*
     |------------------------------------------------------------------
     | Milestone 4 — social read/sync tools (gap B6 read half).
     |
     | Read tool caps untrusted caption length (B11 partial); sync tools
     | only queue the EXISTING SocialContentSyncWorker event — no new
     | sync implementation, official APIs only, async + observable.
     |------------------------------------------------------------------
     */

    protected function getImportedSocialContent(ToolContext $ctx, array $args): ToolResult
    {
        $query = SocialContent::forTenant($ctx->tenant->id)->orderByDesc('id');

        if (! empty($args['platform'])) {
            $query->byPlatform(strtolower((string) $args['platform']));
        }

        if (! empty($args['status'])) {
            $query->where('sync_status', $args['status']);
        }

        $limit = min(50, max(1, (int) ($args['limit'] ?? 20)));
        $items = $query->limit($limit)->get();

        return ToolResult::success([
            'count' => $items->count(),
            'items' => $items->map(fn (SocialContent $c) => [
                'social_content_id' => $c->id,
                'platform' => $c->platform,
                // Untrusted platform text is length-capped before it reaches
                // any model context; full text stays behind get_social_post.
                'caption' => Str::limit((string) $c->caption, 500),
                'media_url' => $c->media_url,
                'permalink' => $c->permalink,
                'published_at' => $c->published_at?->toIso8601String(),
                'sync_status' => $c->sync_status,
                'conversion_status' => $c->conversion_status,
                'product_id' => $c->product_id,
            ])->all(),
        ], $items->isEmpty() ? 'No imported social content found.' : 'Imported social content retrieved.');
    }

    protected function syncSocialAccount(ToolContext $ctx, array $args): ToolResult
    {
        $account = SocialAccount::where('id', (int) $args['account_id'])
            ->where('tenant_id', $ctx->tenant->id)
            ->first();

        if (! $account) {
            return ToolResult::error('SOCIAL_ACCOUNT_NOT_FOUND', 'The social account does not exist for this store.');
        }

        if (! $account->is_connected) {
            return ToolResult::error('SOCIAL_ACCOUNT_NOT_CONNECTED', 'The social account is not connected.');
        }

        $platform = $this->resolveSyncPlatform($account, $args['platform'] ?? null);

        if ($platform === null) {
            return ToolResult::error('UNSUPPORTED_PLATFORM', 'No sync provider is registered for this account\'s platform.');
        }

        $this->dispatchSyncEvent($ctx, $account, $platform);

        return ToolResult::success([
            'queued' => true,
            'account_id' => $account->id,
            'platform' => $platform,
            'note' => 'Sync queued through the existing sync worker; results appear in get_imported_social_content.',
        ], 'Social sync queued.');
    }

    protected function syncSocialMedia(ToolContext $ctx): ToolResult
    {
        $accounts = SocialAccount::where('tenant_id', $ctx->tenant->id)
            ->connected()
            ->get();

        $queued = [];
        $skipped = [];

        foreach ($accounts as $account) {
            $platform = $this->resolveSyncPlatform($account, null);

            if ($platform === null) {
                $skipped[] = ['account_id' => $account->id, 'reason' => 'unsupported_platform'];

                continue;
            }

            $this->dispatchSyncEvent($ctx, $account, $platform);
            $queued[] = ['account_id' => $account->id, 'platform' => $platform];
        }

        return ToolResult::success([
            'queued_count' => count($queued),
            'queued' => $queued,
            'skipped' => $skipped,
        ], $queued === []
            ? 'No connected social accounts to sync.'
            : 'Social sync queued for ' . count($queued) . ' account(s).');
    }

    /**
     * Resolve the sync platform slug: explicit argument (validated against
     * the provider registry), then the raw platform column, then the
     * platform relation. Returns null when no provider is registered.
     */
    protected function resolveSyncPlatform(SocialAccount $account, ?string $requested): ?string
    {
        $candidate = strtolower(trim((string) $requested));

        if ($candidate === '') {
            $candidate = strtolower(trim((string) ($account->getAttributes()['platform'] ?? '')));
        }

        if ($candidate === '') {
            $candidate = strtolower(trim((string) ($account->platform()->value('slug') ?? '')));
        }

        if ($candidate === '' || ! app(\App\Services\SocialSync\SocialProviderRegistry::class)->has($candidate)) {
            return null;
        }

        return $candidate;
    }

    /**
     * Queue the EXISTING social-import-worker event (official API sync runs
     * there with token vault, dedupe and run rows). Never runs sync inline.
     */
    protected function dispatchSyncEvent(ToolContext $ctx, SocialAccount $account, string $platform): void
    {
        $event = new \App\Events\AI\GenericAiEvent(
            $ctx->tenant,
            'social-import-worker',
            [
                'platform' => $platform,
                'account_id' => $account->id,
                'trigger' => 'ai_tool',
                'requested_by_tool' => 'sync_social_account',
            ],
            $ctx->correlationId
        );

        dispatch(new \App\Jobs\AI\ProcessAiEvent($event));
    }

    protected function platformId(string $platform): ?int
    {
        return MediaPlatform::where('slug', $platform)->value('id');
    }

    /**
     * The tenant's first connected social account (GrowthBoost requires an
     * account_id on every social_posts row). Nullable — the column itself is
     * NOT NULL at DB level, so a tenant with zero accounts cannot draft.
     */
    protected function defaultAccountId(ToolContext $ctx): ?int
    {
        return SocialAccount::where('tenant_id', $ctx->tenant->id)->orderBy('id')->value('id');
    }
}
