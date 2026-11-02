# PROPOSED_ARCHITECTURE

## Decision: reuse communities stack as POD store (no duplicate tables)
Logical pod -> communities row. pod_memberships -> community_members. pod_feed_items -> community_posts. pod_notifications -> community_notifications.

## New pieces
- Event: App Events Pod SocialPostPublished(userId, tenantId, socialAccountId, platform, socialPostId, externalPostId, permalink, caption, media, publishedAt)
- Service: App Services Pod PodCommunityService (eligiblePods, createFeedItem idempotent, fanOutNotifications queued, permalink resolver - never invents URL)
- Jobs (database queue): ProcessPublishedPostForPods (unique per social_post_id), FanOutPodNotifications (chunked, idempotent), ReconcilePublishedPostPermalink
- Hook points: PostManager::publishPost() after success save + PublishingJob::publishToAccount() after success update. Both wrapped in try/catch so POD failure never fails publication.
- Policies: PodPolicy (admin CRUD, view private only if approved member, moderate only owner/admin/moderator). Tenant scope enforced server-side + job rechecks.
- Admin: Admin PodController + Blade views (list/create/edit/members/activity). Suspended/archived pods create no new feed/notifications.
- User: extend User CommunityController (discover/search/my pods/feed/notifications) + mobile-first Blade (feed cards with author/avatar/platform/time/caption/preview/original link + loading/empty/error states).
- API: extend Api V1 CommunityController (search, my, feed with platform filter + cursor pagination, notifications unread count, mark read).
- Reuse: NotificationService hardened, CommunityPostShared kept, SocialAccount encrypted tokens never exposed.
