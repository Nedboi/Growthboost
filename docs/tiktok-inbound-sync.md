# TikTok Inbound Media Sync

Tenant-scoped TikTok media import into the same GrowthBoost Social Media
Library used by Instagram and Facebook. **Outbound TikTok posting
(`Account\tiktok\Account::send`, `PublisherService`,
`CoreController` `/account/tiktok/*`, `SocialAccountController@store`) is
untouched** — only shared token infrastructure is reused.

## Display API audit (Phase 1 findings)

| Item | Finding |
|---|---|
| Endpoints used | `POST /v2/video/list/` (cursor + `has_more`, `max_count` ≤ 20, rate-limited), `POST /v2/video/query/` (by `video_ids`), `GET /v2/user/info/`, OAuth code + PKCE (`S256`) |
| Scopes | `user.info.basic`, `user.info.profile`, `video.list` (inbound least-privilege; publishing adds `video.publish` in its own flow) |
| Visibility | **Public videos only** — no full private history, no unlisted listing |
| Webhooks | None for media changes — only deauthorization webhook; sync is polling-driven |
| Tokens | access ~86400 s, refresh (rotating) ~365 d; refresh via `grant_type=refresh_token` |
| Approval | Unaudited/dev apps expose **owner + testers only**; full history requires App Review + product activation |
| Media files | Display API exposes **no video file URLs** — cover image + permalink only |
| Data Portability API | Not usable for this flow (different product, per-user export) |

## Flow

```
User → /user/social/tiktok/connect → TikTok OAuth (Login Kit, PKCE) → /callback
  → code exchange (/v2/oauth/token/, code_verifier)
  → /v2/user/info/ (viewer identity)
  → one SocialAccount per TikTok user (open_id, tokens encrypted, tenant from session)
  → TikTokMediaSyncJob (ai-medium queue)
  → shared sync orchestrator cursor walk → normalize → SocialContent rows
  → hourly incremental / manual re-sync
```

## New files

| File | Role |
|---|---|
| `Services/SocialSync/Providers/TikTokSocialProvider.php` | Display API adapter implementing `SocialMediaProviderInterface` (connect/callback/refreshToken/getAccount/listMedia/getMedia/normalize/disconnect) |
| `Services/SocialSync/TikTokOAuthStateStore.php` | Cache state store (`tiktok_oauth:` namespace, CSRF + user/platform binding, 10 min TTL, one-time) — PKCE verifier reuses the shared `TikTokPkceStore` |
| `Http/Controllers/User/TikTokConnectController.php` | connect/callback/sync/disconnect (session tenant only) |
| `Jobs/TikTokMediaSyncJob.php` | Per-account queued sync (ai-medium, tries 3, no retry on auth) |
| `resources/views/user/social/account/tiktok-connect.blade.php` | Connect page |
| `tests/Feature/TikTokInboundSyncTest.php` | 26 tests (OAuth/PKCE, tokens, media, pagination, sync, dedupe, normalization, errors, rate limits, refresh, disconnect, routes) |

## Reused (not duplicated)

- `SocialMediaProviderInterface` + `ProviderException` taxonomy + `SocialProviderRegistry` (`tiktok` slug registered)
- `InstagramSyncService` — the SHARED provider-agnostic orchestrator (cursor walk, `$since`, dedupe upsert on `(tenant, platform, platform_post_id)`, `SocialSyncRun` rows); platform comes from the provider
- `TokenVault` (`validToken` → refresh inside the 24 h window; TikTok branch maps `access_token`/`refresh_token`/`expires_in`/`refresh_expires_in`) → `Account\tiktok\Account::refreshAccessToken`
- `TikTokPkceStore` (shared with the outbound connect flow; state nonces never collide)
- `SocialAccount` (encrypted `token`/`refresh_token`, `hidden`, `tenant_id`), `SocialContent`, `SocialSyncRun`, `MediaPlatform` (`slug = tiktok`, configuration keys `client_key`, `client_secret`, `app_version`, optional `api_base_url` / `authorize_url` overrides)
- `ai-medium` queue, `ai` log channel, `response_status()`, `translate()`

## Token model

- `token` = **access token** (~86400 s), `access_token_expire_at` from `expires_in` — `TokenVault` refreshes via `grant_type=refresh_token` inside the 24 h window.
- `refresh_token` = **rotating refresh token** (`refresh_token_expire_at` from `refresh_expires_in`, ~365 d) — also used for the official `POST /v2/oauth/revoke/` disconnect.
- Error taxonomy: HTTP 429 / `rate_limit*` → `RATE_LIMIT` (error run, stays connected); 401/403, `invalid_grant`, `access_token*`, `scope`, `permission`, `revoked/expired` → `AUTH` → `TokenVault::markNeedsReconnect` (reconnect UX); everything else → `TRANSIENT` (retry later).

## Normalization

Display API returns videos only — one shared library shape:

- video → `video` (always; `media_url` NULL — no file URLs officially exposed)
- `cover_image_url` → `thumbnail_url`, `share_url`/`embed_link` → `permalink`
- `title` + `video_description` → `caption` (matches legacy outbound library rows so dedupe keys line up), `video_description` → `description`
- `create_time` (epoch s) → `published_at`; counts/duration → `metadata`

## Scheduled sync

No new scheduler entry — the existing hourly pipeline already lists
`tiktok` (`SyncAllSocialContentJob` → `SyncSocialContentJob(tenant, 'tiktok')`
→ `SocialContentSyncWorker` V2 → `SocialProviderRegistry['tiktok']`).
`TikTokMediaSyncJob` is for the **connect-time first sync** and the manual
`/user/social/tiktok/sync` trigger. `social:refresh-tokens` (every 30 min)
rotates TikTok tokens through the shared vault.

## App configuration (TikTok for Developers console)

1. Create an app; activate **Display API** product (Content Posting API only if publishing).
2. Add redirect URIs: `/user/social/tiktok/callback` (inbound, this doc) **and** `/account/tiktok/callback` (existing outbound) — Login Kit allows up to 10.
3. Request scopes: `user.info.basic`, `user.info.profile`, `video.list` (+ `video.publish` for outbound).
4. Fill `media_platforms.configuration` for slug `tiktok`: `client_key`, `client_secret`, `app_version` (default `v2`).
5. **Unaudited apps**: only the developer account + added testers' public videos are visible; submit App Review for full scope.

## Gotchas

- Same `social_accounts.platform` VARCHAR **column-shadows-relation** issue — provider uses `resolvePlatform()`; do not "fix" by renaming (outbound depends on it).
- **`TokenVault::performRefresh()` fix**: it read `$account->platform` (the shadowing column/null) and therefore rejected every row with "no platform". It now resolves the relation (`getRelationValue`), which is what makes TikTok (and any) token refresh work.
- `listMedia()` clamps `max_count` to **20** (Display API hard cap) — the orchestrator's 25-item page size is intentionally reduced.
- `InstagramSyncService` is shared by all three platforms — do not fork a TikTok-specific orchestrator.
- App boot is slow in this environment — run phpunit detached (`Start-Process` + log polling) rather than in a blocking command:
  `C:\xampp\php\php.exe vendor\phpunit\phpunit\phpunit tests\Feature\TikTokInboundSyncTest.php`