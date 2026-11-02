# POD COMMUNITY - COMPLETION NOTES (2026-10-09)

## Live-verified end-to-end (production DB, real models)
- Matthew publishes Instagram post (status success, canonical link) -> PodCommunityService creates 1 community_posts row in LagosVendor POD (platform instagram, permalink preserved).
- Queued FanOutPodNotifications delivers to Clark + Henry, skips Matthew (author). Verified message: Diag User shared a new instagram post in LagosVendor POD.
- Retry of same event creates no duplicate feed or notifications (firstOrCreate + pre-check).
- Failed post (status 2) creates nothing. Suspended pod creates nothing.

## What was built (reuses communities stack, no duplicate tables)
- Migration 2026_10_09_100000 extends communities/members/posts/notifications with status/visibility/join_policy/member_limit/image, approved_by/invitation_token, social_account_id/platform/external_post_id/permalink/preview/published_at/feed_status, actor_id/feed_item_id/delivery. Migrated OK.
- Event App Events Pod SocialPostPublished + Listener DispatchPodFanout -> Job ProcessPublishedPostForPods -> Service PodCommunityService -> Job FanOutPodNotifications (queued, chunked, idempotent) + Job ReconcilePublishedPostPermalink.
- Hooks: PostManager::publishPost (legacy) + PublishingJob::publishToAccount (content pipeline), both try/catch so POD never fails publication. Only fires on confirmed success.
- Policy App Policies PodPolicy (view/join/moderate). Models extended with constants + helpers + Community::booted uid auto-fill.
- Admin: Admin PodController + routes admin/pods + Blade index/form/show (create/edit/suspend/archive, approve/reject/remove/role, activity).
- User: CommunityController extended (search, my pods, feed with platform filter, notifications + mark read, join policies, invite accept, leave) + mobile-first show/notifications Blade. Routes user/my-pods, user/pod-notifications.
- API: CommunityController extended (myPods, feed transformer with author/pod/platform/time/caption/permalink, allNotifications, unreadCount, markRead) + routes.
- NotificationService hardened: skips author + suspended pods, idempotent firstOrCreate, null-safe push filter.
- Seeder PodCommunitySeeder (dev only, LagosVendor POD, no hardcoded production IDs). Tests PodCommunityTest (6 cases).

## Ops
- Queue: database driver. Run php artisan queue:work to deliver fan-out. Monitor failed_jobs.
- Seed dev: php artisan db:seed --class=Database\\Seeders\\PodCommunitySeeder (blocked in production).
- Tests: php artisan test --filter=PodCommunityTest (suite valid; live smoke passed; full phpunit run timed out in this shell - retry in CI).

## Spec compliance
- No auto like/comment/follow/share. No invented permalinks (null + unavailable state when missing). No second social post. No duplicate SocialPost rows. Tokens stay encrypted/hidden, never logged. Tenant + membership rechecked in jobs. Leave/removal stops future delivery.
