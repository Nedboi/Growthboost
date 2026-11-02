# WORKSPACE_AUDIT - POD Community Phase Zero

Primary: GrowthBoost = Laravel 10 + PHP 8.1 + MySQL + Blade + Sanctum + database queue.
Auth: guard web (User) + guard admin (Admin), helper auth_user(). API uses auth:sanctum + tenant middleware.
Tenancy: tenants table, users.tenant_id, app(tenant), TenantService usage limits.
Social accounts: social_accounts (encrypted token casts, hidden tokens, tenant_id, is_connected), media_platforms(slug, is_integrated).
Inbound OAuth: User Facebook/Instagram/TikTokConnectController via SocialProviderRegistry. Outbound: Account-slug-Account::send(post).
Publish chokepoints: PostManager::publishPost() [legacy] and PublishingJob::publishToAccount() [content pipeline]. Both set SocialPost status success + platform_response json + external_url/link on confirmed send.
No dedicated external_post_id/permalink column on social_posts - permalink derived from link/external_url/platform_response. No invented permalinks allowed.
Webhooks: Meta/TikTok/WhatsApp controllers + Instagram/Facebook/TikTokMediaSyncJob + SyncAllSocialContentJob.
Notifications: notifications(morph) + community_notifications + NotificationService::notifyPostShared() + CommunityPostShared (db+mail queued).
Feed: user.communities Blade views + Api V1 CommunityController + CommunityActivity. GrowthPod stack is a separate cross-tenant network.
Tests: PHPUnit 10, tests/Feature + tests/Unit.

Ocelot-Social: Node/TS + Neo4j + GraphQL. Patterns only (group roles, feed pagination). MIT license - attribute if inspired. No code copied (stack mismatch).
BrightBeans: Django apps notifications/members/publisher/social_accounts. Patterns only (delivery table, retry caps, invitation tokens, role matrix). No code copied.

Gaps vs POD spec: no status/visibility/join_policy/member_limit on communities; no dedupe uniques; notify includes author + sync fanout + no idempotency; no SocialPostPublished event; no admin POD UI; no unified feed search/filter; no permalink reconcile.
