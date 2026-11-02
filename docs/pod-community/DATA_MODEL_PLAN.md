# DATA_MODEL_PLAN - reuse + extend (no duplicate tables)

## communities (logical pods) ADD:
- status varchar default active (active|suspended|archived)
- visibility varchar default public (public|private|invite_only)
- join_policy varchar default open (automatic|approval|invitation)
- member_limit int nullable
- image varchar nullable
- Keep: name, slug unique, description, logo, is_public, requires_approval, tenant_id, created_by
- Indexes: (status, visibility), (slug)

## community_members (logical pod_memberships) ADD:
- approved_by bigint nullable -> users.id
- invitation_token varchar nullable unique (invite-only flow)
- Keep unique (community_id, user_id); role member|moderator|admin; status pending|approved|rejected
- Indexes: (community_id, status), (user_id, status)

## community_posts (logical pod_feed_items) ADD:
- social_account_id bigint nullable -> social_accounts.id
- platform varchar nullable (instagram|facebook|tiktok...)
- external_post_id varchar nullable
- permalink text nullable (canonical ONLY - null when unavailable)
- preview_text text nullable, preview_media json nullable
- published_at timestamp nullable, feed_status varchar default visible (visible|unavailable|deleted)
- Unique (community_id, social_post_id) WHERE social_post_id NOT NULL for dedupe; index (community_id, created_at), (platform)

## community_notifications (reuse) ADD:
- actor_id bigint nullable -> users.id
- feed_item_id bigint nullable -> community_posts.id
- delivery varchar default queued (queued|delivered|failed)
- Unique (community_id, user_id, feed_item_id, type) for dedupe; index (user_id, is_read, created_at)

## social_posts: NO schema change (use link/external_url/platform_response). Resolver reads in order: permalink, external_url, link, platform_response->permalink|url|link.

## Rules: only active pods + approved members get feed/notifications; author excluded by default; leave/removal stops future delivery; same post appears once per pod, may appear in many pods.
