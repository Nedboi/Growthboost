# WhatsJet -> GrowthBoost WhatsApp Business API Integration Audit

**Phase:** Phase 1 — Audit & Migration Plan (NO code changes, NO credential migration performed)
**Status:** FOR REVIEW — implementation must not begin until this report is reviewed and approved
**Date:** 2026-10-28
**Workspace:** `c:\xampp\htdocs\GrowthBoost` (destination) + `c:\xampp\htdocs\test` (donor, WhatsJet)
**Test user:** `flytechng@gmail.com` (exists in both systems)

---

## 1. Executive Summary

GrowthBoost already contains a **substantial, working WhatsApp Business (Cloud API) integration** implemented under the "WhatsApp SaaS" workstream (docs in `docs/whatsapp-saas/`). All migrations have run, all models/services/controllers/workers/jobs/routes/views/tests exist, and the AI workforce event registry already routes `whatsapp.message_received` to the governed `whatsapp-commerce-worker`.

**What is missing for the local test user `flytechng@gmail.com`:** an actual WhatsApp connection row in GrowthBoost. `tenant_whatsapp_settings` is empty for tenant 1 (the tenant this user belongs to), and `connected_websites` has no WhatsApp rows. No credentials have been migrated from WhatsJet.

**WhatsJet (`test/`)** is a proprietary livelyworks application with a working WhatsApp Cloud API implementation. Its database (`whatsapp`) contains a WhatsApp connection for vendor 1 ("Re-Plenish Tech"), which is the vendor tied to `flytechng@gmail.com`. Credentials present: phone number ID, business account ID, access token, app ID — all encrypted with WhatsJet's `APP_KEY`, not GrowthBoost's.

**Key architectural implication:** WhatsJet does NOT need to be embedded or run as a runtime dependency. GrowthBoost's native implementation already covers transport, webhooks, conversations, AI governance, and UI. The integration work is limited to: (a) securely migrating the one WhatsJet connection into GrowthBoost's encrypted credential store, (b) associating it with the existing GrowthBoost user/tenant, and (c) verifying end-to-end.

---

## 2. Methodology & Scope

- Read actual source code (controllers, services, workers, models, migrations, routes, config, tests) in both repositories — filenames and comments were not trusted where code contradicted them.
- Queried both local MySQL databases directly (growthboost and whatsapp) to inspect live schema and data for flytechng@gmail.com.
- Reviewed existing design docs in docs/whatsapp-saas/ (00 architecture audit, 01 donor feature mapping, 02 data model & migrations, 03 implementation notes).
- Did NOT modify code, migrate credentials, run migrations, or call external Meta APIs.
- Out of scope for Phase 1: writing migration code, building UI, contacting Meta, rotating tokens.

## 3. WhatsJet Audit (Donor — c:\xampp\htdocs\test)

### 3.1 Stack & Architecture
- Framework: Laravel (PHP), proprietary "Yantrana" component-based architecture (app/Yantrana/Components/{Controller, Engine, Repository, Model}).
- License: Proprietary (livelyworks, © 2024-2026). No LICENSE file in workspace copy — patterns only may be adapted, no verbatim code copying.
- Database: MySQL whatsapp (host localhost, user universal). Test DB whatsapp_test also exists.
- App URL: https://whatsappbusiness.replenishworld.com.ng

### 3.2 WhatsApp Business API Implementation (Donor)
Located in app/Yantrana/Components/WhatsAppService/:

| Component | File | Purpose |
|---|---|---|
| API service | Services/WhatsAppApiService.php | Graph API v25.0 client: templates, send text/media, block/unblock contact, webhook subscribe/unsubscribe, debug token |
| Connect service | Services/WhatsAppConnectApiService.php | Embedded Signup (Meta OAuth token exchange oauth/access_token), app-scoped webhooks |
| Engine | WhatsAppServiceEngine.php | Campaign/message scheduling, webhook receipt, contact/bot/campaign orchestration (5061 lines) |
| Template engine | WhatsAppTemplateEngine.php | Template CRUD + analytics |
| Controller | Controllers/WhatsAppServiceController.php | webhook(), sendChatMessage(), sendChatMessageMedia(), sendTemplateMessageProcess(), sendTemplateMessageView() |
| Models | WhatsAppWebhookModel, WhatsAppMessageLogModel, WhatsAppMessageQueueModel, WhatsAppTemplateModel | whatsapp_webhook_queue, whatsapp_message_logs, whatsapp_message_queue, whatsapp_templates |
| Repositories | WhatsAppMessageQueueRepository, WhatsAppMessageLogRepository, WhatsAppTemplateRepository | Atomic claim-for-processing (claimForProcessing), retries |
| Job | Jobs/ProcessCampaignMessagesJob | Mutex-guarded campaign dispatch, tries=3, backoff [30,120,300], timeout=900 |
| Job | Jobs/ProcessMessageWebhookJob | Calls artisan whatsapp:webhooks:process |

### 3.3 Donor Meta App Configuration & Auth
- Base endpoint: https://graph.facebook.com/v25.0/
- Auth: long-lived access token + app ID/app secret stored per vendor in vendor_settings
- Embedded Signup: supported (processEmbeddedSignUp, exchanges request_code for token via oauth/access_token)
- Webhook: subscribed per WABA; webhook URL pattern https://whatsappbusiness.replenishworld.com.ng/whatsapp-webhook/{vendor_uid}

### 3.4 Supported Message Types
Text, image, document, media, template (HSM), interactive, blocking/unblocking contacts. Templates stored in whatsapp_templates with template_id, status (APPROVED), category, language.

### 3.5 Webhook & Message Reception
- Inbound webhooks queued to whatsapp_webhook_queue (headers, payload, status, attempted_at, vendors__id)
- Message log whatsapp_message_logs stores inbound + outbound with __data JSON (webhook_responses, contact_data, media_values, template info)
- Webhook signature handling present in controller layer

### 3.6 Token Lifecycle
- Access token stored in vendor_settings (whatsapp_access_token, whatsapp_access_token_expired flag)
- Token info endpoint (debug_token) used to inspect validity/scopes
- No automatic token refresh observed in code paths reviewed

### 3.7 Tenant / Ownership Model
- Ownership via vendors__id (integer vendor ID) on all WhatsApp tables
- Users table ties a user to vendors__id; no tenant_id concept
- whatsapp_message_queue / whatsapp_message_logs / whatsapp_templates all carry vendors__id

### 3.8 AI Integration
- Services/OpenAiService.php — OpenAI client used inside the WhatsAppServiceEngine for reply generation/bot replies
- Bot flows (bot_flows, bot_replies tables), contact labels, campaign-based messaging
- No separate AI orchestrator; AI is embedded in the WhatsApp service engine

### 3.9 Credential Security
- Secrets stored as Laravel-encrypted strings in vendor_settings.value (encrypted with WhatsJet's APP_KEY)
- Not encrypted at rest with a GrowthBoost key
- No frontend exposure of tokens (server-side only)

### 3.10 Reusable vs. WhatsJet-Specific
| Reusable (patterns only — clean room) | WhatsJet-specific (NOT adopted) |
|---|---|
| Claim-based idempotency for message queue | Yantrana component engine (Controller/Engine/Repository) |
| Webhook queue + retry semantics | vendors__id tenancy model |
| Template storage + approval status | Proprietary livelyworks license |
| Embedded Signup OAuth flow pattern | Baileys/WhatsApp Web transport (not present here — Cloud API only) |
| Token debug/inspection via Meta | — |

---

### 4.4 WhatsApp Implementation — Already Present
All of the following exist and migrations have RUN (confirmed via migrations table):

| Layer | File / Table | Notes |
|---|---|---|
| Credential model | app/Models/TenantWhatsappSettings.php | api_key, access_token, phone_id, waba_id, token_expires_at, webhook_status, ai_enabled, handoff_policy, is_connected, onboarding_mode; uses EncryptsAttributes |
| Legacy outbound store | app/Models/ConnectedWebsite.php | whatsapp_api_key, whatsapp_phone_number, whatsapp_access_token, whatsapp_business_account_id; uses EncryptsAttributes |
| Thread model | app/Models/WhatsAppConversation.php | States AI_ACTIVE…CLOSED; unique (tenant_id, tenant_whatsapp_settings_id, external_customer_phone) |
| Webhook event model | app/Models/WhatsAppWebhookEvent.php | claim() with unique (phone_id, external_message_id) idempotency |
| Contact model | app/Models/TenantWhatsappContact.php | — |
| Encryption trait | app/Traits/EncryptsAttributes.php | enc2:-prefix encrypt-on-write, transparent decrypt-on-read, legacy plaintext compatible |
| Cloud API client | app/Services/WhatsApp/WhatsAppCloudApiService.php | validateCredentials(), sendMessage(), normalizePhone(), forTenant(), forConnection() |
| Conversation service | app/Services/WhatsApp/WhatsAppConversationService.php | resolveThread(), touchInbound/Outbound(), requestHandoff(), takeOver/resumeAi, maybeRefreshSummary(), aiAllowedForThread() |
| Webhook controller | app/Http/Controllers/Api/V1/WhatsAppWebhookController.php | verify() (GET hub.challenge), receive() (POST, HMAC X-Hub-Signature-256, claim→resolve tenant→persist→dispatch queue) |
| Connect controller | app/Http/Controllers/User/WhatsAppConnectController.php | show, connect (validate vs Meta before save), test, webhook (subscribe), refreshToken, disconnect |
| Settings controller | app/Http/Controllers/User/WhatsAppSettingsController.php | index, store (connect/update), destroy (disconnect/wipe secrets), updateAiPreferences, conversations, takeOver, resumeAi; masks secrets |
| Queued AI dispatch | app/Jobs/AI/ProcessWhatsAppInbound.php | queue: ai-events, tries=3, backoff [10,30,60], timeout=180, tenant-scoped |
| Legacy AI worker | app/Workers/AI/WhatsAppAiWorker.php | Uses ConnectedWebsite (legacy outbound store) |
| Governed AI worker | app/Workers/AI/WhatsAppCommerceWorker.php | autoRespond() — thread gate, bounded tool-loop, governance-gated send_whatsapp_message |
| Notification job | app/Jobs/WhatsAppNotificationJob.php | OTP / notification sends |
| Routes (API) | routes/api.php | webhooks/whatsapp GET/POST → WhatsAppWebhookController |
| Routes (user) | routes/user.php | user.whatsapp.* (index, connect, disconnect, ai.update, conversations, takeover, resume) |
| Views | resources/views/user/whatsapp/ | index.blade.php, conversations.blade.php |
| Config | config/services.php | whatsapp (app_id/app_secret/verify_token/api_version); whatjet (WhatJet BSP section) |
| Config | config/ai-workforce.php | whatsapp.message_received → whatsapp-commerce-worker/auto-respond; whatsapp.message_sent → customer-intelligence-worker/record_engagement; whatsapp.summary_min_new_inbound |
| Migrations (all ran) | database/migrations/ | 6 whatsapp migrations, additive, backward-compatible |
| Tests | tests/Feature/WhatsAppSaaSTest.php, WhatsAppWebhookTest.php | Thread states, replay claims, tenant isolation, handoff gating, encryption, multi-number, signatures, idempotency |

---

### 4.5 Existing Social Integrations (Facebook, Instagram, TikTok)
- app/Models/BusinessSocialAccount.php — connected social accounts
- app/Http/Controllers/User/SocialAccountController.php + Admin/SocialAccountController.php
- app/Services/SocialSync/ + app/Services/SocialImport/
- Webhooks: MetaSocialWebhookController, TikTokSocialWebhookController at webhooks/social/meta and webhooks/social/tiktok
- Token storage: App\Services\SocialSync\TokenVault (NOT used for WhatsApp today)
- Jobs: InstagramMediaSyncJob, TikTokMediaSyncJob, SyncSocialAccountsJob, etc.

### 4.6 AI Architecture
- config/ai-workforce.php event registry (authoritative)
- App\Services\AI\AiOrchestrator — interprets events, selects workers
- App\Services\AI\Tools\ToolRegistry + App\Services\AI\Tools\ToolContext — tenant-scoped tool execution
- App\Services\AI\AiToolLoopService — governed tool-loop drafting
- App\Services\AI\AiGovernanceService — consent, caps, dedupe, quiet hours
- Existing tests: AiTenantIsolationTest, AiM10HardeningTest, AiM7CartCheckoutTest

### 4.7 Commerce
- App\Models\Product (tenant-scoped via forTenant() / tenant_id), carts, cart_items, orders (idempotency_key)
- Nazmart integration (config/nazmart.php) — server-to-server, disabled by default

### 4.8 Current WhatsApp State for flytechng@gmail.com
- tenant_whatsapp_settings for tenant 1: EMPTY (no WhatsApp connection)
- connected_websites with WhatsApp for tenant 1: EMPTY
- whatsapp_conversations: EMPTY
- whatsapp_webhook_events: EMPTY
- sales_conversations (whatsapp channel): EMPTY

---

## 5. Component Mapping Report

| WhatsJet component | GrowthBoost equivalent | Action |
|---|---|---|
| WhatsApp credentials (vendor_settings: phone ID, WABA ID, access token, app ID/secret) | TenantWhatsappSettings (phone_id, waba_id, access_token, api_key) — encrypted via EncryptsAttributes | Migrate (decrypt with WhatsJet APP_KEY, re-encrypt with GrowthBoost APP_KEY) |
| WhatsApp account/vendor (vendors, vendors__id) | Tenant + TenantWhatsappSettings (tenant_id) | Map vendor 1 → tenant 1 via flytechng@gmail.com (email is the only stable link) |
| Webhook controller (WhatsAppServiceController::webhook) | WhatsAppWebhookController::receive | REUSE (already signature-verified, tenant-resolved, idempotent) |
| Message sending (WhatsAppApiService) | WhatsAppCloudApiService::sendMessage | REUSE (official Graph API, validation before save) |
| Message queue (whatsapp_message_queue, claimForProcessing) | whatsapp_webhook_events.claim() + ProcessWhatsAppInbound queue job | REUSE (DB unique-claim instead of Redis) |
| Conversation/thread state | WhatsappConversation (states AI_ACTIVE…CLOSED) | REUSE (already implemented) |
| Message log (whatsapp_message_logs) | sales_conversations (channel=whatsapp) + whatsapp_conversations | REUSE (existing flat log preserved) |
| Templates (whatsapp_templates) | tenant_whatsapp_settings.whatsapp_message_template | REUSE (store template name/reference only) |
| OpenAI service (OpenAiService) | AiOrchestrator + ToolRegistry + AiToolLoopService + AiGovernanceService | PORT patterns into existing AI workforce (no separate orchestrator) |
| Embedded Signup (processEmbeddedSignUp) | onboarding_mode column reserved; WhatsAppConnectController | DEFER — requires Meta app + app review; v1 = manual credential entry in authenticated UI |
| Frontend UI (WhatsJet Yantrana controllers/views) | resources/views/user/whatsapp/ + WhatsAppSettingsController | REUSE (Blade index + conversations already exist) |
| Encryption (WhatsJet APP_KEY) | EncryptsAttributes + Crypt (GrowthBoost APP_KEY) | REIMPLEMENT — keys differ; must re-encrypt |
| Tenancy (vendors__id) | tenant_id + TenantScope | MAP via user email; cannot use vendor ID directly |

### 5.1 WhatsApp AI Mapping
| WhatsJet AI | GrowthBoost equivalent | Action |
|---|---|---|
| OpenAI reply generation inside engine | AiOrchestrator::interpretEvent('whatsapp.message_received', …) | REUSE |
| Bot flows/stage machine | WhatsappConversation status state machine | REUSE (states already defined) |
| Product lookup | ToolRegistry tool search_products_for_customer (tenant-scoped via Product::forTenant()) | REUSE |
| Human handoff | request_human_handoff tool + WhatsappConversationService::requestHandoff/takeOver/resumeAi | REUSE |

---

## 6. Account Mapping Analysis — flytechng@gmail.com

### 6.1 GrowthBoost side (verified from DB)
| Attribute | Value |
|---|---|
| User id | 10 |
| Email | flytechng@gmail.com |
| Tenant id | 1 |
| Tenant name | Diag Tenant |
| Existing WhatsApp connection | NONE (tenant_whatsapp_settings empty) |

### 6.2 WhatsJet side (verified from DB)
| Attribute | Value |
|---|---|
| User _id | 3 |
| Email | flytechng@gmail.com |
| vendors__id | 1 |
| Vendor title | Re-Plenish Tech |
| Mobile | 2349159354885 |

### 6.3 WhatsJet WhatsApp connection for vendor 1 (from vendor_settings)
| Field | Value |
|---|---|
| Phone number ID | 1266064523254756 |
| Display phone number | +234 915 935 4885 |
| Verified name | Re-plenish |
| Platform type | CLOUD_API |
| Quality rating | GREEN |
| Phone status | CONNECTED |
| WABA ID | whatsapp_business_account_id (Laravel-encrypted value present) |
| Access token | whatsapp_access_token (Laravel-encrypted, whatsapp_access_token_expired=0) |
| App ID | 1317039170500976 (from whatsapp_token_info_data) |
| Business ID | 108805230064242 (from whatsapp_health_status_data) |
| Webhook URL | https://whatsappbusiness.replenishworld.com.ng/whatsapp-webhook/2e60b28f-9501-11f1-8be8-98af65faea8c |
| Token valid | is_valid=true, expires_at=0 (no expiry) |

### 6.4 Mapping Decision
```
GrowthBoost user flytechng@gmail.com (id=10)
  → tenant id=1 ("Diag Tenant")
    → TenantWhatsappSettings (new row)
        → phone_id = 1266064523254756
        → waba_id = <from WhatsJet>
        → access_token = <from WhatsJet, re-encrypted>
        → business_number = +2349159354885
        → display_name = Re-plenish
```

- Email identifies the intended local test account but is NOT sufficient to establish WhatsApp Business account ownership. Ownership is established by matching phone_id (1266064523254756) and waba_id from WhatsJet to the connection being migrated.
- No other GrowthBoost user has a WhatsApp connection, so there is no risk of overwriting another user's connection.
- The WhatsJet vendor ID (1) does NOT directly equal GrowthBoost tenant ID (1) — the link is established only through flytechng@gmail.com existing in both. This must be recorded in the migration log (non-sensitive).

---

## 7. Credential Analysis

### 7.1 Credentials present in WhatsJet for vendor 1
Phone number ID, WABA ID, access token, app ID, app secret, business ID, webhook configuration. Token marked not expired. Token info shows is_valid=true.

### 7.2 Critical security findings
1. WhatsJet credentials are encrypted with WhatsJet's APP_KEY (base64:PvaHBkavqMitdtcJ02Mv6VaDYXtBkk5wkyhEqkByvvM=). GrowthBoost uses a different APP_KEY. They CANNOT be decrypted by GrowthBoost directly. Migration must:
   - Decrypt with WhatsJet's key (local-only, one-off)
   - Re-encrypt with GrowthBoost's EncryptsAttributes / Crypt
   - Never log or output plaintext
2. Neither GrowthBoost WhatsApp store was encrypted before EncryptsAttributes was added (audit finding in docs/whatsapp-saas/00-architecture-audit.md). The trait is compatible with legacy plaintext rows (reads them as-is, encrypts on next write).
3. .env contains real APP_KEYs for both apps. These must never be committed. .env.example already has placeholders.
4. Token validity must be verified against https://graph.facebook.com/{version}/me (or /debug_token) without logging the token before marking the connection usable.

### 7.3 Missing / unknown
- Whether the WhatsJet access token is still live with Meta (needs verification — Phase 3/5)
- Whether the webhook is still subscribed at Meta (webhook subscription is per phone number at Meta, not stored as a boolean we can trust)

## 8. Missing Pieces, Incompatible Schemas, Security Issues, Migration Risks

| # | Item | Detail | Risk |
|---|---|---|---|
| 1 | No WhatsApp connection for flytechng@gmail.com in GrowthBoost | tenant_whatsapp_settings empty for tenant 1 | Must be created via migration |
| 2 | Encryption key mismatch | WhatsJet APP_KEY ≠ GrowthBoost APP_KEY; values are Laravel encrypt() strings | Must decrypt+re-encrypt; cannot copy ciphertext directly |
| 3 | Tenancy model mismatch | WhatsJet uses vendors__id; GrowthBoost uses tenant_id | Map only via verified user email + phone_id/waba_id match |
| 4 | Token validity unverified | Token may be revoked/expired at Meta despite expired=0 flag | Verify via Graph API before marking connected |
| 5 | Webhook subscription status | WhatsJet's webhook points to its own URL; GrowthBoost needs its own webhook subscribed at Meta | Re-subscribe webhook to GrowthBoost endpoint after migration |
| 6 | No Embedded Signup/OAuth in v1 | WhatsJet supports it; GrowthBoost reserves onboarding_mode=manual; OAuth deferred (needs Meta app review) | Manual credential entry acceptable for dev; not production default |
| 7 | Dual credential store | tenant_whatsapp_settings (inbound) + connected_websites (outbound, legacy) both hold WhatsApp secrets | Consolidation deferred; both encrypted, both tenant-scoped |
| 8 | sales_conversations has no phone column | Phone lives in metadata JSON; thread history filtered in PHP | Already handled by WhatsappConversation::recentMessages() |
| 9 | No whatsapp_customers identity table | Covered by users(tenant_id, phone) + thread external_customer_phone | Acceptable for v1 |
| 10 | Donor license is proprietary | WhatsJet is livelyworks proprietary, no LICENSE file | Clean-room pattern adaptation only; no verbatim code copy |

---

## 9. Proposed Implementation Plan (Phase 2–8)

Stop here: No destructive changes before this plan is reviewed.

### Phase 2 — Ownership & Account Mapping
- Confirm GrowthBoost user flytechng@gmail.com → tenant 1 (done in audit).
- Create a local-only migration/import command that:
  - Looks up the GrowthBoost user by email
  - Resolves the tenant
  - Looks up WhatsJet vendor 1's WhatsApp connection (phone_id + waba_id)
  - Creates/updates ONE TenantWhatsappSettings row for tenant 1, keyed by phone_id (idempotent: updateOrCreate on tenant_id + phone_id)
  - Records migration status + non-sensitive identifiers (phone_id, waba_id, masked phone, status) — NOT secrets
- Guard: if a different tenant already owns this phone_id, abort with a mismatch flag.

### Phase 3 — Secure Credential Migration
- One-off local script (not part of deployment):
  - Decrypt WhatsJet values using WhatsJet's APP_KEY
  - Re-encrypt using EncryptsAttributes (Crypt::encryptString) into TenantWhatsappSettings.access_token, api_key
  - Store waba_id, phone_id, business_number, display_name, token_expires_at, webhook_status
  - Verify token against graph.facebook.com/{version}/debug_token (or /me) — log only success/failure, never token
  - Set is_connected, verification_status='verified' only on successful verification
- Idempotent: rerunning does not duplicate rows; updates in place by phone_id.
- Do NOT run automatically in deployment; do NOT commit credentials to Git.

### Phase 4 — Native WhatsApp Channel UI
- WhatsApp already appears in resources/views/user/whatsapp/index.blade.php (connection card, masked phone, status, AI/handoff prefs).
- Verify the UI lists the migrated connection for tenant 1.
- Connect/reconnect/disconnect actions exist (WhatsAppSettingsController).
- Do not break Facebook/Instagram/TikTok (BusinessSocialAccount untouched).

### Phase 5 — Webhooks & Messaging
- Webhook endpoint api/webhooks/whatsapp already implemented with HMAC signature verification + idempotent claim.
- After migration, subscribe GrowthBoost's webhook URL to the phone number ID via Meta (using migrated token).
- Outbound send via WhatsAppCloudApiService::sendMessage (tenant-scoped).
- Message persistence to sales_conversations + WhatsappConversation thread already implemented.
- Resolve ownership server-side from phone_id → TenantWhatsappSettings → tenant_id (never trust payload user/tenant IDs).

### Phase 6 — AI Integration
- config/ai-workforce.php already routes whatsapp.message_received → whatsapp-commerce-worker/auto-respond.
- WhatsAppCommerceWorker::autoRespond() already: thread gate → bounded tool-loop (ToolRegistry tenant-scoped) → governance-gated send → record outbound row only on confirmed send.
- Product search via search_products_for_customer tool (tenant-scoped Product::forTenant()).
- Human handoff via request_human_handoff tool + takeOver/resumeAi.
- Do NOT create a separate AI orchestrator.

### Phase 7 — Data Model Integration
- No new tables needed: whatsapp_conversations, whatsapp_webhook_events, tenant_whatsapp_settings, connected_websites all exist.
- All new columns from migrations are already present and additive.
- No production columns dropped/renamed.

### Phase 8 — Testing & Acceptance
- Run existing WhatsAppSaaSTest and WhatsAppWebhookTest (use Http::fake for graph.facebook.com, QUEUE_CONNECTION=sync).
- Add a local integration test for the migration command (idempotency, tenant scoping, no duplicates).
- End-to-end test with real Meta credentials only if network/credentials are available; otherwise mark as "requires external configuration".

---

## 10. Files Already Present (No Creation Needed)

These are implemented and should be preserved/extended, not rebuilt:

app/Models/TenantWhatsappSettings.php, app/Models/WhatsAppConversation.php, app/Models/WhatsAppWebhookEvent.php, app/Models/ConnectedWebsite.php, app/Traits/EncryptsAttributes.php, app/Services/WhatsApp/WhatsAppCloudApiService.php, app/Services/WhatsApp/WhatsAppConversationService.php, app/Http/Controllers/Api/V1/WhatsAppWebhookController.php, app/Http/Controllers/User/WhatsAppConnectController.php, app/Http/Controllers/User/WhatsAppSettingsController.php, app/Jobs/AI/ProcessWhatsAppInbound.php, app/Jobs/WhatsAppNotificationJob.php, app/Workers/AI/WhatsAppAiWorker.php, app/Workers/AI/WhatsAppCommerceWorker.php, routes/api.php (webhooks/whatsapp), routes/user.php (user.whatsapp.*), resources/views/user/whatsapp/{index,conversations}.blade.php, config/services.php (whatsapp + whatjet sections), config/ai-workforce.php (whatsapp.event_registry + whatsapp.summary), database/migrations/ (6 whatsapp migrations), tests/Feature/WhatsAppSaaSTest.php, tests/Feature/WhatsAppWebhookTest.php, docs/whatsapp-saas/{00,01,02,03}.md.

## 11. Files to Create (Phase 2–8)

1. docs/integrations/whatsjet-growthboost-integration-audit.md — this document
2. database/migrations/2026_10_28_xxxxxx_create_whatsapp_migration_log.php — non-sensitive migration status/audit table (phone_id, waba_id, tenant_id, status, error, created_at; NO secrets)
3. app/Console/Commands/WhatsAppMigrateConnectionCommand.php — local-only idempotent import command for flytechng@gmail.com
4. Updated .env.example — document required WhatsApp env vars (already partially present)
5. Migration/deployment runbook — how to verify token, subscribe webhook, rotate secrets

## 12. Open Questions / Decisions Needed Before Implementation

1. Credential verification: Do we have network access to call Meta's Graph API from this environment to verify the WhatsJet access token? If not, the connection can be stored but marked verification_status='pending' until verified.
2. Webhook subscription: Who owns subscribing GrowthBoost's webhook URL to phone ID 1266064523254756 at Meta? Requires a Meta app with WhatsApp product and webhook callback registration.
3. Tenant confirmation: Is tenant 1 ("Diag Tenant") the intended GrowthBoost business for flytechng@gmail.com, or should a new tenant be provisioned via GrowthBoost's existing onboarding rules? (Audit found exactly one tenant for this user.)
4. Embedded Signup: Defer to a later milestone (needs Meta app review). Confirm manual credential entry is acceptable for the local test.

## 13. Immediate Next Step (Pending Review)

This audit is complete. No code changes or credential migration have been made. Upon review approval, implementation begins with Phase 2 (account mapping) and the local-only idempotent import command, followed by token verification (Phase 3) before any connection is marked usable.