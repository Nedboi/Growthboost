# Facebook Inbound Media Sync

Tenant-scoped Facebook media import into the same GrowthBoost Social Media
Library used by Instagram. **Outbound Facebook posting
(`Account\facebook\Account::send/post*`, `PublisherService`,
`SocialAccountController@store/reconnect`) is untouched** — guarded by
`tests/Feature/SocialOutboundGuardTest.php`.

## Flow

```
User → /user/social/facebook/connect → Meta OAuth (Page scopes) → /callback
  → code exchange → short→long-lived USER token
  → /me + /me/accounts (authorized Pages only)
  → one SocialAccount per Page (Page token encrypted, tenant from session)
  → FacebookMediaSyncJob (ai-medium queue)
  → shared sync orchestrator cursor walk → normalize → SocialContent rows
  → hourly incremental / manual re-sync
```

## New files

| File | Role |
|---|---|
| `Services/SocialSync/Providers/FacebookSocialProvider.php` | Graph API adapter implementing `SocialMediaProviderInterface` (connect/callback/refreshToken/getAccount/listMedia/getMedia/normalize/disconnect) |
| `Services/SocialSync/FacebookOAuthStateStore.php` | Cache state store (`facebook_oauth:` namespace, CSRF + user/platform binding, 10 min TTL, one-time) |
| `Http/Controllers/User/FacebookConnectController.php` | connect/callback/sync/disconnect (session tenant only; queues first sync for every Page authorized in the handshake) |
| `Jobs/FacebookMediaSyncJob.php` | Per-account queued sync (ai-medium, tries 3, no retry on auth) |
| `resources/views/user/social/account/facebook-connect.blade.php` | Connect page |
| `tests/Feature/FacebookInboundSyncTest.php` | 21 tests (OAuth, tokens, pages, media, pagination, sync, dedupe, normalization, errors, rate limits, disconnect) |

## Reused (not duplicated)

- `SocialMediaProviderInterface` + `ProviderException` taxonomy + `SocialProviderRegistry` (`facebook` slug registered)
- `InstagramSyncService` — the SHARED provider-agnostic orchestrator (cursor walk, `$since`, dedupe upsert on `(tenant, platform, platform_post_id)`, `SocialSyncRun` rows); platform comes from the provider
- `TokenVault` (validToken → `access_token_expire_at = NULL` means Facebook never triggers an exchange; `TokenRefreshException` is translated to `ProviderException(AUTH)` by the provider)
- `SocialAccount` (encrypted `token`/`refresh_token`, `hidden`, `tenant_id`), `SocialContent`, `SocialSyncRun`, `MediaPlatform` (`slug = facebook`, same `configuration` keys as Instagram: `client_id`, `client_secret`, `app_version`, `graph_api_url`)
- `ai-medium` queue, `ai` log channel, `response_status()`, `translate()`

## Token model

- `token` = **Page access token** (from `/me/accounts`). Derived from a
  long-lived user token it does not expire, so
  `access_token_expire_at = NULL` — `TokenVault` will never try to exchange
  it (an exchange would actually invalidate Page tokens).
- `refresh_token` = **long-lived USER token** (60 days,
  `refresh_token_expire_at`) — kept for identity re-resolution and the
  official disconnect revocation `DELETE /{user-fbid}/permissions`.
- Auth failures (code 190/102/…, "Error validating access token",
  expired/revoked/permission, subcodes 458-492) map to
  `ProviderException(AUTH)` → `TokenVault::markNeedsReconnect` → reconnect
  UX; rate limits (HTTP 429, codes 4/17/32/613/80004) back off and record
  an error run without flagging reconnect.

## Surfaces

Only officially authorized Facebook surfaces are read: **Pages** the
merchant's user token granted (`pages_show_list`, `pages_read_engagement`,
`pages_read_user_content`) via `GET /{page-id}/feed` with `paging.next`
cursor pagination. Normalization maps to the shared library shape:

- single photo → `image` (media_url = attachment image src)
- single video → `video` (media_url NULL — feed attachments expose only
  the preview image; thumbnail + permalink stored, mirroring Instagram reels)
- album (subattachments > 1) → `carousel` (all children kept in `metadata.children`)
- text/share → `feed`

## Scheduled sync

No new scheduler entry was added — the existing hourly pipeline already
covers Facebook:

```
Console\Kernel (hourly, withoutOverlapping)
  → SyncAllSocialContentJob (platforms: instagram, facebook, tiktok)
  → SyncSocialContentJob(tenant, 'facebook') on ai-medium
  → AiEvent('social-import-worker')
  → SocialContentSyncWorker (SOCIAL_SYNC_V2 default on)
  → InstagramSyncService::sync → SocialProviderRegistry['facebook']
  → FacebookSocialProvider listMedia/normalizeMedia → SocialContent upsert
```

`FacebookMediaSyncJob` is only for the **connect-time first sync** and the
**manual `/user/social/facebook/sync` trigger** (mirrors
`InstagramMediaSyncJob`). Hourly runs reuse the same shared orchestrator
through the worker. `social:refresh-tokens` (every 30 min) is a no-op for
Facebook because Page tokens are stored with
`access_token_expire_at = NULL`.

## Gotchas

- Same `social_accounts.platform` VARCHAR **column-shadows-relation** issue
  as Instagram — provider uses `resolvePlatform()` (`getRelation()` + lazy
  fallback). Do not "fix" by renaming; outbound code depends on it.
- `callback()` persists **every** Page authorized in the handshake (one
  `SocialAccount` each) and returns the first; the controller queues the
  first sync for all of them.
- `InstagramSyncService` is shared by both platforms despite its name —
  do not fork a Facebook-specific orchestrator; log lines are
  platform-tagged instead.
- App boot is slow in this environment — run phpunit detached
  (`Start-Process` + log polling) rather than in a blocking command.
