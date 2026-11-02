<?php namespace App\Services\Pod;

use App\Events\Pod\SocialPostPublished;
use App\Jobs\Pod\FanOutPodNotifications;
use App\Jobs\Pod\ReconcilePublishedPostPermalink;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\SocialPost;
use Illuminate\Support\Facades\Log;

class PodCommunityService
{
    public function handlePublished(SocialPostPublished $event): void
    {
        try {
            $post = SocialPost::with(['account.platform'])->find($event->socialPostId);
            if (!$post) return;
            if (!self::isSuccessful($post)) return;

            $permalink = $event->permalink ?: self::resolvePermalink($post);
            $externalId = $event->externalPostId ?: self::resolveExternalId($post);

            foreach ($this->eligiblePods($event->userId, $event->tenantId) as $pod) {
                $feed = $this->firstOrCreateFeedItem($pod, $post, $event, $permalink, $externalId);
                if (!$feed) continue;
                if (!$feed->permalink) {
                    ReconcilePublishedPostPermalink::dispatch($feed->id)->delay(now()->addMinutes(2));
                }
                FanOutPodNotifications::dispatch($pod->id, $feed->id, $event->userId);
            }
        } catch (\Throwable $e) {
            Log::error('PodCommunityService::handlePublished failed', ['post_id' => $event->socialPostId ?? null, 'error' => $e->getMessage()]);
        }
    }

    /**
     * social_posts.status is an enum of PostStatus labels ('0','1','2','3').
     * Only '1' (SUCCESS) may enter a POD feed; tolerate the legacy
     * 'success' string but never treat pending/scheduled/failed as published.
     */
    public static function isSuccessful(SocialPost $post): bool
    {
        $status = (string) $post->status;

        return $status === SocialPost::STATUS_SUCCESS || $status === 'success';
    }

    public function eligiblePods(int $userId, ?int $tenantId)
    {
        if ($userId <= 0) {
            return collect();
        }
        if (!$tenantId) {
            // Never fan a tenant-less post across every tenant's PODs.
            return collect();
        }

        return Community::where('status', Community::STATUS_ACTIVE)
            ->where('tenant_id', $tenantId)
            ->whereHas('members', fn ($q) => $q->where('user_id', $userId)->where('status', CommunityMember::STATUS_APPROVED))
            ->get();
    }
    public function firstOrCreateFeedItem(Community $pod, SocialPost $post, SocialPostPublished $event, ?string $permalink, ?string $externalId): ?CommunityPost
    {
        $existing = CommunityPost::where('community_id', $pod->id)->where('social_post_id', $post->id)->first();
        if ($existing) {
            // Backfill metadata captured after the first delivery.
            if (($permalink && !$existing->permalink) || ($externalId && !$existing->external_post_id)) {
                $existing->forceFill(array_filter([
                    'permalink' => $permalink ?: $existing->permalink,
                    'external_post_id' => $externalId ?: $existing->external_post_id,
                ]))->save();
            }
            return $existing;
        }
        $platform = strtolower($event->platform ?: ($post->account?->platform?->slug ?? ''));
        $caption = $event->caption ?: (is_string($post->content) ? mb_substr($post->content, 0, 500) : null);
        try {
            return CommunityPost::create([
                'community_id' => $pod->id, 'user_id' => $event->userId, 'social_post_id' => $post->id,
                'social_account_id' => $event->socialAccountId, 'platform' => $platform ?: null,
                'external_post_id' => $externalId, 'permalink' => $permalink,
                'content' => $caption, 'preview_text' => $caption,
                'type' => CommunityPost::TYPE_SOCIAL_POST, 'status' => CommunityPost::STATUS_APPROVED,
                'shared_at' => now(), 'published_at' => $event->publishedAt ?: $post->updated_at,
                'feed_status' => CommunityPost::FEED_VISIBLE,
            ]);
        } catch (\Throwable $e) {
            return CommunityPost::where('community_id', $pod->id)->where('social_post_id', $post->id)->first();
        }
    }
    public static function resolvePermalink(SocialPost $post): ?string
    {
        foreach (['permalink', 'external_url', 'link'] as $field) {
            $v = $post->{$field} ?? null;
            if (is_string($v) && str_starts_with(trim($v), 'http')) return trim($v);
        }
        $resp = $post->platform_response;
        if (is_string($resp)) $resp = json_decode($resp, true);
        if (is_object($resp)) $resp = (array) $resp;
        if (is_array($resp)) {
            foreach (['permalink', 'url', 'link', 'post_url'] as $k) {
                if (!empty($resp[$k]) && is_string($resp[$k]) && str_starts_with(trim($resp[$k]), 'http')) return trim($resp[$k]);
            }
            foreach ($resp as $v) {
                if (is_array($v)) { foreach (['permalink', 'url', 'link'] as $k) {
                    if (!empty($v[$k]) && is_string($v[$k]) && str_starts_with(trim($v[$k]), 'http')) return trim($v[$k]);
                } }
            }
        }
        return null;
    }
    public static function resolveExternalId(SocialPost $post): ?string
    {
        $resp = $post->platform_response;
        if (is_string($resp)) $resp = json_decode($resp, true);
        if (is_object($resp)) $resp = (array) $resp;
        if (is_array($resp)) {
            foreach (['external_id', 'id', 'post_id', 'media_id'] as $k) {
                if (!empty($resp[$k]) && (is_string($resp[$k]) || is_numeric($resp[$k]))) return (string) $resp[$k];
            }
            if (!empty($resp['response']) && is_array($resp['response'])) {
                foreach (['id', 'post_id', 'media_id'] as $k) {
                    if (!empty($resp['response'][$k])) return (string) $resp['response'][$k];
                }
            }
        }
        return null;
    }
}