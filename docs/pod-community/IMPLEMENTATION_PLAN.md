# IMPLEMENTATION_PLAN - phases

Phase 0 DONE: audit + reuse matrix + architecture + data model.
Phase 1: migration extend communities stack + SocialPostPublished event + PodCommunityService + jobs (ProcessPublishedPostForPods, FanOutPodNotifications, ReconcilePublishedPostPermalink) + hook into PostManager + PublishingJob (try/catch, never fail publish).
Phase 2: PodPolicy + Admin PodController + routes + Blade (list/form/show/members) + server auth.
Phase 3: User CommunityController extend (discover/search/my/feed/notifications, join/leave/request/invite-accept) + Blade mobile-first (index/discover/show/feed/notifications cards) + API extend.
Phase 4: NotificationService harden (skip author, only approved, idempotent firstOrCreate, queue fanout, unread counts).
Phase 5: LagosVendor POD seeder (dev only, Matthew/Clark/Henry as ordinary users) + feature tests (admin, membership, publish integration, security) + run migrations + tests.
No auto like/comment/follow. No invented permalinks. No second social post for feed. No token logging.
