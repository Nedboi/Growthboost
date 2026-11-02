# Instagram Inbound Media Sync

Tenant-scoped Instagram media import into the GrowthBoost Social Media
Library. **Outbound Instagram posting (`Account::send/postFeed/postReel/
postStory`, `PublisherService`) is untouched** — guarded by
`tests/Feature/SocialOutboundGuardTest.php`.

## Flow

```
User → /user/social/instagram/connect → Meta OAuth → /callback
  → code exchange → short→long-lived token → Pages→IG identity
  → SocialAccount (encrypted token, tenant from session)
  → InstagramMediaSyncJob (ai-medium queue)
  → InstagramSyncService cursor walk → normalize → SocialContent rows
  → hourly incremental / webhook / manual re-sync
```

## New files

| File | Role |
|---|---|
| `Services/SocialSync/Contracts/SocialMediaProviderInterface.php` | Adapter contract (connect/callback/refreshToken/getAccount/listMedia/getMedia/normalize/disconnect) |
| `Services/SocialSync/Contracts/ProviderException.php` | auth/rate_limit/transient/config taxonomy |
| `Services/SocialSync/Providers/InstagramSocialProvider.php` | Graph API implementation (IMAGE/VIDEO/REEL/CAROUSEL_ALBUM+children) |
| `Services/SocialSync/SocialProviderRegistry.php` | slug→provider map (next adapters plug in here) |
| `Services/SocialSync/InstagramSyncService.php` | Queue-safe sync orchestrator (cursor walk, $since, idempotent upsert, run rows) |
| `Services/SocialSync/InstagramOAuthStateStore.php` | Cache state store (CSRF + user binding, 10 min TTL) |
| `Http/Controllers/User/InstagramConnectController.php` | connect/callback/sync/disconnect (session tenant only) |
| `Jobs/InstagramMediaSyncJob.php` | Per-account queued sync (tries 3, no retry on auth) |
| `resources/views/user/social/account/instagram-connect.blade.php` | Connect page |
| `database/migrations/2026_10_09_*_add_carousel_*.php` | `carousel` enum value (MySQL; SQLite no-op) |
| `tests/Feature/InstagramInboundSyncTest.php` | 15 tests (all required areas) |

## Reused (not duplicated)

- `SocialAccount` (encrypted `token`/`refresh_token`, `hidden`, `tenant_id`) + `MediaPlatform` + `SocialContent` (dedupe key) + `SocialSyncRun` + `User/Tenant` + web `auth` guard
- `TokenVault` (proactive refresh, reconnect flags) + `TikTokPkceStore` pattern
- `ai-medium` queue, `ai` log channel, `sync-health` endpoint
- `AccountType::PROFILE`, `StatusEnum`, `response_status()`, `translate()`

## Gotchas

- `$account->platform` returns the legacy VARCHAR **column**, shadowing the
  BelongsTo relation. Provider uses `resolvePlatform()` (`getRelation()` +
  lazy fallback). Do not "fix" by renaming — outbound code depends on it.
- `Http::fake()` stubs stack per-pattern: tests use distinct hosts.
- Test DB (`growthboost_test`) was missing `tenant_id`, `last_synced_at`,
  `social_contents`, `social_sync_runs` — backfilled to production parity.
