<?php

namespace App\Services;

use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityNotification;
use App\Models\User;
use App\Notifications\CommunityPostShared;
use Illuminate\Support\Facades\Notification as Facade;

class NotificationService
{
    public function notifyPostShared(Community $community, User $sharer, $socialPost, string $originalUrl, ?int $feedItemId = null): void
    {
        if (($community->status ?? Community::STATUS_ACTIVE) !== Community::STATUS_ACTIVE) {
            return;
        }

        $members = $community->members()->where('status', CommunityMember::STATUS_APPROVED)->where('user_id', '!=', $sharer->id)->get();

        $platform = is_object($socialPost) ? ($socialPost->platform ?? null) : null;

        foreach ($members as $member) {
            // Idempotent database notification — retries can never duplicate.
            $attrs = [
                'community_id' => $community->id,
                'user_id' => $member->user_id,
                'type' => CommunityNotification::TYPE_POST_SHARED,
            ];
            if ($feedItemId) {
                $attrs['feed_item_id'] = $feedItemId;
            } else {
                $attrs['title'] = 'New post shared';
            }
            CommunityNotification::firstOrCreate($attrs, [
                'actor_id' => $sharer->id,
                'feed_item_id' => $feedItemId,
                'title' => 'New post shared',
                'message' => "{$sharer->name} shared a new post to {$platform}",
                'data' => [
                    'sharer_id' => $sharer->id,
                    'sharer_name' => $sharer->name,
                    'social_post_id' => is_object($socialPost) ? ($socialPost->id ?? null) : null,
                    'original_url' => $originalUrl,
                    'platform' => $platform,
                ],
                'is_read' => false,
                'delivery' => 'delivered',
            ]);
        }

        // Send push notifications for opted-in users
        $pushEnabledMembers = $members->filter(fn ($m) => $m->user && $m->user->hasPushNotificationsEnabled());

        if ($pushEnabledMembers->isNotEmpty()) {
            Facade::send($pushEnabledMembers->map(fn ($m) => $m->user),
                new CommunityPostShared($community, $sharer, $socialPost));
        }
    }

    public function notifyMention(User $mentionedUser, string $message, array $data = []): void
    {
        CommunityNotification::create([
            'user_id' => $mentionedUser->id,
            'type' => CommunityNotification::TYPE_MENTION,
            'title' => 'You were mentioned',
            'message' => $message,
            'data' => $data,
        ]);
    }

    public function notifyComment(User $commenter, User $postAuthor, $content, array $data = []): void
    {
        CommunityNotification::create([
            'user_id' => $postAuthor->id,
            'type' => CommunityNotification::TYPE_COMMENT,
            'title' => 'New comment',
            'message' => "{$commenter->name} commented on your post",
            'data' => $data,
        ]);
    }

    public function sendDigest(User $user, array $notifications): void
    {
        // Send daily/weekly digest of community activity
        // Implementation would send email or in-app digest
    }

    public function getUnreadCount(User $user): int
    {
        return CommunityNotification::forUser($user->id)->unread()->count();
    }

    public function markAllAsRead(User $user): void
    {
        CommunityNotification::forUser($user->id)
            ->unread()
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
    }
}
