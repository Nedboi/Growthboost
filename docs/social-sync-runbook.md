# Social Inbound Sync — Runbook (Phases 1–5)

Inbound-only program. **Outbound publishing (`PublisherService`,
`Account::send/post*`, `SocialPost`) is frozen** — guarded by
`tests/Feature/SocialOutboundGuardTest.php`.

## Architecture

```
Connect (OAuth, per-platform Account::authRedirect/getAccessToken)
  → social_accounts (encrypted token + expiry, tenant-scoped)
  → TokenVault (Phase 2: proactive refresh, single-flight, reconnect flags)
  → Sync (Phase 1+4: hourly fan-out + cursor pagination + per-run rows)
  → Webhooks (Phase 3: Meta HMAC + TikTok secret, fast ACK, targeted jobs)
  → SocialContent (unique tenant/platform/post_id — reruns are idempotent)
  → existing draft → review → commerce pipeline (untouched)
```

## Key files

| Area | Files |
|---|---|
| Token health | `app/Services/SocialSync/TokenVault.php`, `Exceptions/TokenRefreshException.php`, `TikTokPkceStore.php` |
| Pagination | `app/Services/SocialSync/PlatformPaginator.php` |
| Sync engine | `app/Workers/AI/SocialContentSyncWorker.php`, `app/Jobs/{SyncAllSocialContentJob,SyncSocialContentJob,SyncSingleSocialAccountJob}.php` |
| Webhooks | `app/Http/Controllers/Api/V1/{MetaSocialWebhookController,TikTokSocialWebhookController}.php` |
| Observability | `app/Models/SocialSyncRun.php`, `GET /api/social-content/sync-health` |
| Commands | `social:refresh-tokens`, `social:backfill` |
| Kill-switch | `SOCIAL_SYNC_V2` (`config/social-import.php`) |

## Operations

```bash
# Token refresh runs every 30 min via scheduler; content sync hourly.
php artisan schedule:list | grep -i social

# Manual refresh / backfill (idempotent — safe to rerun):
php artisan social:refresh-tokens --platform=instagram
php artisan social:backfill --platform=tiktok --cap=200
php artisan social:backfill --account=42 --cap=500

# Emergency rollback (restores legacy fail-on-expiry, single-page sync):
SOCIAL_SYNC_V2=false
```

## Webhook subscriptions

- Meta App Dashboard → Webhooks → `https://<host>/api/webhooks/social/meta?platform=instagram`
  (same endpoint for `?platform=facebook`; `object` field routes automatically).
  Set `INSTAGRAM_WEBHOOK_VERIFY_TOKEN` (+ `FACEBOOK_*`) and app secret(s).
- TikTok app callbacks → `https://<host>/api/webhooks/social/tiktok`,
  optional `TIKTOK_WEBHOOK_CLIENT_SECRET` (permissive when empty).

## Retired (Phase 5)

- `AccountConfig` (private Instagram username/password login) — instantiation
  throws. Violates Meta Platform Terms. Deletion candidate next release.
- Donor packages (`codebar-ag`, `dymantic`) were reference-only and are NOT
  composer dependencies. Do not install them (PHP/Laravel version skew +
  dead Basic Display API + single-user token stores).

## Monitoring

- `GET /api/social-content/sync-health?days=7` — per-account latest run +
  rollup (runs, new items, errors), token/reconnect flags.
- `ai` log channel: `Social token refreshed`, `Social sync skipped`,
  `Meta/TikTok social webhook …`, `Social backfill page walk finished`.
- `social_sync_runs` table: every (account × trigger) run with
  success/partial/error/skipped + counts.
