# FEATURE_REUSE_MATRIX - verified findings only

| Feature | GrowthBoost | Ocelot | BrightBeans | Decision |
|---|---|---|---|---|
| Authentication | Laravel guards web+admin, Sanctum API, auth_user() helper - VERIFIED | JWT + middleware (Node) - VERIFIED | Django auth + org middleware - VERIFIED | Preserve GrowthBoost, no change |
| Social accounts | social_accounts encrypted tokens, MediaPlatform, Registry providers, Account::send() - VERIFIED | GraphQL resolvers, no Laravel OAuth - VERIFIED | provider_factory + oauth_pkce + webhooks (Python) - VERIFIED | Preserve GrowthBoost, patterns only from refs |
| Published posts | social_posts + platform_response + external_url, two chokepoints - VERIFIED | Post nodes in Neo4j - VERIFIED | publisher engine + publish-confirmation tests - VERIFIED | Preserve + hook event after success |
| PODs + membership | communities + community_members + GrowthPod network - VERIFIED | groupRole/groupPermission - VERIFIED | Org/WorkspaceMembership + CustomRole + Invitation - VERIFIED | Reuse communities tables, extend with pod columns |
| Notifications | community_notifications + NotificationService + CommunityPostShared - VERIFIED | notification disable/migration scripts - VERIFIED | Notification + Delivery + Preference + engine/tasks retry - VERIFIED | Reuse + harden (skip author, queue, idempotency) |
| Unified feed | community_posts + CommunityActivity + Blade/API feed - VERIFIED | feed resolvers - VERIFIED | inbox app - VERIFIED | Reuse + extend (permalink, platform filter, states) |
| Admin management | Admin controllers + routes/admin.php, no POD section - VERIFIED | admin scripts - VERIFIED | Django admin.py per app - VERIFIED | Build Admin PodController + Blade views |
