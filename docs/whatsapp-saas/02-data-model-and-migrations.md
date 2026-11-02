# 02 — Data Model & Migration Plan (Phase 4)

**Status:** APPROVED FOR IMPLEMENTATION
**Inspect-first rule honoured:** every proposal below was checked against the live schema in `database/migrations/` before being written.

Versioned Laravel migrations only. **Nothing is dropped or rewritten.** All new columns are nullable or defaulted ⇒ backward compatible; `down()` methods reverse exactly what `up()` did.

---

## M1. `create_whatsapp_conversations` (NEW TABLE) — thread entity

**File:** `database/migrations/2026_10_12_020000_create_whatsapp_conversations_table.php`

**Why:** GrowthBoost has no conversation thread — only the per-message `sales_conversations` log. Without a thread there is no place to hold who controls the conversation (AI vs human), summary/context, or checkout/closed states. Donor A (`conversation_sessions`) and donor B (stage router) prove the need; the master prompt requires the state set `AI_ACTIVE … CLOSED`.

**Equivalent existing table?** No. `sales_conversations` is message-grained with `conversation_id` unique per *message* (`'wa_'.messageId`) — it cannot represent a multi-turn thread. Two model aliases point at it; its contract is preserved untouched.

**Schema:**

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `tenant_id` | FK → `tenants` cascade | **tenant isolation anchor** |
| `tenant_whatsapp_settings_id` | FK → `tenant_whatsapp_settings` cascade | the specific connected number (multi-number ready) |
| `external_customer_phone` | string(32) | normalized digits of the WhatsApp customer |
| `external_thread_id` | string(191) nullable | reserved for Meta thread ids (currently phone-keyed) |
| `profile_name` | string(191) nullable | WhatsApp profile display name |
| `status` | string(20) default `AI_ACTIVE` | `AI_ACTIVE, HUMAN_REQUESTED, HUMAN_ACTIVE, AI_RESUMED, CHECKOUT_PENDING, ORDER_COMPLETED, CLOSED` — plain string (MySQL enum alters are painful); validated in `WhatsappConversation::STATUSES` |
| `summary` | text nullable | **SHIPPED (Round 2)** — bounded, threshold-regenerated conversation summary (see `maybeRefreshSummary()`); labelled non-authoritative in prompts |
| `summary_generated_at` | timestamp nullable | cost-bound marker (only ≥N new inbounds trigger a refresh) |
| `last_message_at` | timestamp nullable | updated on every inbound/outbound |
| `last_inbound_at` / `last_outbound_at` | timestamp nullable | window/metering helpers |
| `last_inbound_message_id` | string(191) nullable | Meta wamid of latest inbound |
| `human_user_id` | bigint nullable, index | merchant user currently in control |
| `human_requested_at` / `human_taken_over_at` / `ai_resumed_at` / `closed_at` | timestamp nullable | handoff audit trail |
| `metadata` | json nullable | profile flags/message types — never secrets |
| `timestamps` | | |

**Indexes / constraints:**
- **UNIQUE** `(tenant_id, tenant_whatsapp_settings_id, external_customer_phone)` — one thread per customer per number per tenant; two tenants may hold threads for the *same* phone (isolation proof).
- INDEX `(tenant_id, status)`, INDEX `(tenant_id, last_message_at)` — merchant conversation lists.

**Relationships:** `Tenant::whatsappConversations()` hasMany; `TenantWhatsappSettings::conversations()` hasMany; `WhatsappConversation::tenant()`, `::connection()`. Message rows stay in `sales_conversations` (matched by tenant + `metadata->phone`), no FK rewrite.

**Backward compatibility:** additive table only; existing rows/tools/tests unaffected.
**Rollback:** `down()` → `Schema::dropIfExists('whatsapp_conversations')` (nothing else depends on it).
**Data migration:** none — threads are created lazily on the next inbound message; pre-existing `sales_conversations` rows are **not** back-filled (old messages remain visible in the log).

---

## M2. `create_whatsapp_webhook_events` (NEW TABLE) — replay/idempotency claims

**File:** `database/migrations/2026_10_12_020100_create_whatsapp_webhook_events_table.php`

**Why:** replaces the unindexed `metadata->message_id` JSON-path `EXISTS` check (audit finding #5) with a race-safe unique insert — the donor-A `ProcessedWebhooks`/Redis-`SET NX` pattern rebuilt as a DB claim that works on any driver (this deployment uses the `database` queue and `array` cache in tests; Redis is not guaranteed).

**Equivalent existing table?** No. `post_webhook_logs` covers *social post* webhooks (log-not-claim semantics, different domain) — not reused.

**Schema:**

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `phone_id` | string(64) | Meta `phone_number_id` (the verified routing key) |
| `external_message_id` | string(191) | Meta `messages[].id` / status id |
| `tenant_id` | bigint nullable, index | resolved tenant (NULL = unknown number, still claimed) |
| `direction` | string(10) default `inbound` | `inbound` (reserved: `status`) |
| `event_type` | string(32) default `message` | `message` / `status` |
| `payload_hash` | char(64) | SHA-256 of raw body — detects same-id/different-content replays |
| `processed_at` | timestamp | |
| `created_at` | timestamp | |

**Indexes / constraints:** **UNIQUE** `(phone_id, external_message_id)` — the claim; INDEX `(tenant_id, created_at)`.

**Claim semantics:** `WhatsappWebhookEvent::claim()` inserts; a duplicate-key violation returns `false` ⇒ controller skips *all* processing. Unknown `phone_id` events are claimed with `tenant_id = NULL` so hostile replays cannot hammer resolution queries.

**Tenant isolation:** keyed by the verified `phone_id`, never payload-provided tenant ids.
**Backward compatibility:** additive. The legacy `sales_conversations` JSON check is **kept as a secondary guard** for rows predating this table.
**Rollback:** drop table; legacy check still provides weaker duplicate protection.
**Data migration:** none — claims start from deployment.

---

## M3. `extend_tenant_whatsapp_settings` (ALTER) — Cloud API connection lifecycle

**File:** `database/migrations/2026_10_12_020200_extend_tenant_whatsapp_settings_for_cloud_api.php`

**Why:** the connection record must hold what Meta actually requires (master Phase 2): WABA id, access token, token expiry, webhook subscription status, AI capability flags, handoff preference. Today these live in a *different* table (`connected_websites`) or nowhere.

**Equivalent existing fields?** Partially: `api_key` (webhook secret), `phone_id`, `business_number`, `display_name`, `is_connected`, `verification_status`, OTP fields. `connected_websites.whatsapp_access_token/_business_account_id` cover outbound but that store is *website*-scoped, not *connection*-scoped (split-store defect #1) — **kept intact** (other features read it); the connection row becomes the source of truth for webhook + AI surfaces, while `WhatsAppSender` continues to prefer `ConnectedWebsite` when present.

**New columns (all nullable/defaulted ⇒ backward compatible):**

| Column | Type | Default/notes |
|---|---|---|
| `waba_id` | string(64) nullable | WhatsApp Business Account ID |
| `access_token` | text nullable | **encrypted at rest** via `EncryptsAttributes` (M4) |
| `token_expires_at` | timestamp nullable | token-expiry visibility |
| `webhook_status` | string(20) default `unknown` | `subscribed` / `unsubscribed` / `unknown` |
| `webhook_subscribed_at` | timestamp nullable | |
| `ai_enabled` | boolean default `true` | merchant AI capability master switch |
| `ai_capabilities` | json nullable | reserved flags (`product_search`, `cart`, `checkout`) |
| `handoff_policy` | string(20) default `ai_first` | `ai_first` / `human_only` (`human_only` ⇒ AI never auto-replies on this number) |
| `last_inbound_at` | timestamp nullable | connection health/usage display |
| `onboarding_mode` | string(20) default `manual` | reserved: `manual` / `embedded_signup` (OAuth DEFER) |

**Index:** add `index('phone_id')` — webhook resolution queries it and the column is currently unindexed (silent audit fix).

**Backward compatibility:** existing rows keep working: `ai_enabled=true` preserves current behaviour; everything else NULL/default. `is_connected` semantics unchanged.
**Rollback:** `down()` drops only the added columns + new index.
**Data migration:** none.

---

## M4. Encryption-at-rest for WhatsApp secrets (MODEL-LEVEL, no schema change)

**Why:** audit finding #2 — `tenant_whatsapp_settings.api_key`, the new `access_token`, and `connected_websites.whatsapp_api_key/_whatsapp_access_token` are plaintext today.

**Approach — compatible encrypt-on-write, transparent decrypt-on-read (new trait `App\Traits\EncryptsAttributes`):**
- `setAttribute()`: for listed attributes, non-empty strings without the `enc2:` prefix → stored as `'enc2:'.encrypt($value)`.
- `getAttribute()`: `enc2:` prefix → `decrypt()`; **any other value returned as-is (legacy plaintext)** ⇒ no breaking read of existing production rows, no backfill, rollback-safe.
- Secrets are masked in API/UI output and never logged (`WhatsAppSender`/governance already avoid token logging — preserved).

**Equivalent existing mechanism?** None for WhatsApp. `TokenVault` stores social tokens as-is (not an encryption precedent). A raw `encrypted` cast was rejected because it throws `DecryptException` on legacy plaintext rows — exactly the rollout outage this trait avoids.

**Backward compatibility:** full (reads keep working; rows become encrypted lazily on next write).
**Rollback:** removing the trait would strand `enc2:` values ⇒ documented operational step: one-off decrypt backfill before permanent removal (command DEFER — only needed if reverted).
**Data migration:** none required; optional `whatsapp:rotate-secrets` command **DEFER**.

---

## Explicitly NOT introduced (and why)

| Candidate | Decision |
|---|---|
| New `conversations`/`messages` tables replacing `sales_conversations` | REJECTED — existing tools, tests and two model aliases depend on it |
| `whatsapp_customers` identity table | DEFER — `users(tenant_id, phone)` + thread `external_customer_phone` cover v1 |
| Cart/checkout mapping tables | NOT NEEDED — `carts`/`cart_items`/`orders` (+`idempotency_key`) exist and are authoritative |
| Conversation-summary generation jobs | DEFER — `summary` column reserved (matrix row 29) |
| Dropping `connected_websites.whatsapp_*` | REJECTED — outbound sender + website UX read it; consolidation is a later, data-migrating change |
| Donor schemas (A/B/C tables) wholesale | PROHIBITED by master rules — patterns only |

---

## Migration run order & safety

1. `2026_10_12_020000_create_whatsapp_conversations_table`
2. `2026_10_12_020100_create_whatsapp_webhook_events_table`
3. `2026_10_12_020200_extend_tenant_whatsapp_settings_for_cloud_api`
4. `2026_10_12_020300_widen_connected_websites_whatsapp_secret_columns` (raw MySQL DDL `MODIFY … TEXT` — `doctrine/dbal` is not a dependency here so `Blueprint::change()` is unavailable; widening only, guarded by driver check)

- Purely additive/nullable — deployable against production without downtime; old code ignores new columns.
- **No destructive statements** (`DROP` of existing data, `TRUNCATE`, column rewrites); each `down()` reverses exactly its `up()`.
- FK parents (all three) already exist; order above is sufficient.
- Execution: `php artisan migrate` in a normal maintenance window; tests replay the same migrations on `growthboost_test` via `RefreshDatabase`.
- Behavioural feature flag: the inbound AI path is configuration-gated (`config/ai-workforce.php` event registry + `WorkerSettingsService` mode), so behaviour rollback = revert one config line; schema can remain.
- **No production migration, credential rotation or deploy runs without explicit authorization.**