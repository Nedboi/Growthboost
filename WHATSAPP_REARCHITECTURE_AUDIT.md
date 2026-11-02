# WhatsApp Re-Architecture Audit & Reconciliation Report

**Project:** GrowthBoost → WhatsJet Integration  
**Status:** Phase Zero — Audit Complete (no changes made yet)  
**Date:** 2026-11-02

---

## Executive Summary

GrowthBoost already has a **substantial, production-tested WhatsApp SaaS implementation** that talks **directly to Meta's Graph API**, not WhatsJet. The architecture must change so that WhatsJet becomes the authoritative WhatsApp transport, accessed via service-to-service APIs through a new GrowthBoost **WhatsJet Integration Gateway**.

Key finding: GrowthBoost maintains **two parallel WhatsApp transports** that both hit Meta directly. These must be consolidated behind WhatsJet.

No destructive changes have been made. All tables, data, and production functionality are preserved in this report.

---

## A. GrowthBoost Audit

### Database Migrations (11 WhatsApp-related)

| Migration | Table | Purpose |
|-----------|-------|---------|
| `2026_07_30_100000_add_whatsapp_to_connected_websites.php` | `connected_websites` | Legacy transport store: `whatsapp_api_key`, `whatsapp_phone_number`, `whatsapp_access_token`, `whatsapp_business_account_id` (+ indexes) |
| `2026_07_31_100005_create_tenant_whatsapp_settings_table.php` | `tenant_whatsapp_settings` | Core tenant connection settings (phone_id, api_key, is_connected, verification_status, OTP fields) |
| `2026_07_31_200001_create_tenant_whatsapp_contacts_table.php` | `tenant_whatsapp_contacts` | Tenant WhatsApp contacts (opt-in, relationship) |
| `2026_10_12_020000_create_whatsapp_conversations_table.php` | `whatsapp_conversations` | Conversation THREADS with AI/human state machine (AI_ACTIVE → HUMAN_ACTIVE → CLOSED, etc.) |
| `2026_10_12_020100_create_whatsapp_webhook_events_table.php` | `whatsapp_webhook_events` | Replay/duplicate claim table (unique on phone_id + external_message_id) |
| `2026_10_12_020200_extend_tenant_whatsapp_settings_for_cloud_api.php` | `tenant_whatsapp_settings` | Extends with waba_id, access_token, token_expires_at, webhook_status, ai_enabled, handoff_policy, onboarding_mode, phone_id index |
| `2026_10_12_020300_widen_connected_websites_whatsapp_secret_columns.php` | `connected_websites` | Widens whatsapp secret columns to TEXT |
| `2026_10_28_000000_create_whatsapp_migration_log_table.php` | `whatsapp_migration_log` | Non-sensitive import log from WhatsJet (tenant_id, phone_id, waba_id, status) |
| `2026_10_29_000000_extend_tenant_whatsapp_settings_for_embedded_signup.php` | `tenant_whatsapp_settings` | Embedded Signup v4 FSM (onboarding_state, registration_state, webhook_subscription_state, business_portfolio_id, etc.) |
| `2026_11_01_012201_add_whatsapp_subscription_expiry_to_tenant_whatsapp_settings_table.php` | `tenant_whatsapp_settings` | Adds `whatsapp_subscription_expires_at` |
| `2026_11_02_000000_create_whatsapp_message_templates_table.php` | `whatsapp_message_templates` | Tenant-scoped Meta template registry |

### Models

| File | Responsibility |
|------|----------------|
| `app/Models/TenantWhatsappSettings.php` | Encrypted connection (api_key, access_token via `EncryptsAttributes`), onboarding FSM, `isReady()`, `markReady()`, `markDisconnected()` |
| `app/Models/WhatsappConversation.php` | Thread state machine (7 statuses), `recentMessages()`, tenant-scoped |
| `app/Models/WhatsappWebhookEvent.php` | Idempotent claim (`claim()` with duplicate detection) |
| `app/Models/WhatsappMessageTemplate.php` | Template registry |
| `app/Models/TenantWhatsappContact.php` | Contacts |

### Services

| File | Responsibility | Transport Target |
|------|----------------|------------------|
| `app/Services/WhatsApp/WhatsAppCloudApiService.php` | Direct Meta Graph API client: validate, subscribe webhook, send text/media/interactive/template, upload/download media, refresh tokens | Meta Graph API |
| `app/Services/WhatsApp/WhatsAppConversationService.php` | Thread resolution, AI/human handoff gating, checkout lifecycle, bounded summaries | Local DB |
| `app/Services/AI/Workforce/WhatsAppSender.php` | Single tenant-scoped egress for AI workforce; reads `TenantWhatsappSettings`, POSTs to graph.facebook.com | Meta Graph API |
| `app/AI/Services/WhatsAppVerificationService.php` | OTP verification flow | Local |

### Controllers

| File | Responsibility |
|------|----------------|
| `app/Http/Controllers/User/WhatsAppSettingsController.php` | Index, connect (store), disconnect, AI preferences, conversations list/show, sendMessage, takeover/resume |
| `app/Http/Controllers/User/WhatsAppConnectController.php` | Show, connect, test, webhook (subscribe), disconnect, refreshToken |
| `app/Http/Controllers/User/WhatsAppOnboardingController.php` | Embedded Signup v4 start/callback/status |
| `app/Http/Controllers/User/WhatsAppPaymentController.php` | WhatsApp subscription payment (yearly); sets `whatsapp_subscription_expires_at` |
| `app/Http/Controllers/Api/V1/WhatsAppWebhookController.php` | Meta webhook verify + receive: HMAC signature, idempotent claim, tenant resolution by phone_number_id, persists to `sales_conversations`, dispatches `ProcessWhatsAppInbound` job |

### Jobs / Workers

| File | Responsibility |
|------|----------------|
| `app/Jobs/AI/ProcessWhatsAppInbound.php` | Queue (ai-events) dispatch to WhatsAppCommerceWorker |
| `app/Jobs/WhatsAppNotificationJob.php` | Stub (logs only) |
| `app/Jobs/WhatsAppWebhookSubscriptionJob.php` | Subscribes WABA to webhook |
| `app/Workers/AI/WhatsAppAiWorker.php` | **Direct Meta Graph API sending** (v19.0, uses `ConnectedWebsite` credentials) |
| `app/Workers/AI/WhatsAppCommerceWorker.php` | Governed tool-loop draft → `send_whatsapp_message` tool → `WhatsAppSender`; records outbound rows only on confirmed send |

### Routes

**`routes/user.php`** (`user.whatsapp.*`):
- index, connect, disconnect/{id}, ai.update, conversations, conversations/{id}/takeover, conversations/{id}/resume, conversations/{id}, conversations/{id}/send
- onboarding: start, callback, status
- payment: create, process, callback/{trxCode}/{status}

**`routes/api.php`**:
- `api.webhooks.whatsapp` → verify (GET) / receive (POST), HMAC-signed, no Sanctum (tenant resolved cryptographically from phone_number_id)
- `api.onboarding.whatsapp-setup`
- `api.whatsapp.*` → status, initiate-verification, verify-otp
- `api.whatsapp.connect.*` → show, connect, test, {connection}/webhook, {connection}/refresh-token, {connection} (delete)

### Frontend Views

- `resources/views/onboarding/screen-whatsapp-setup.blade.php`
- `resources/views/components/whatsapp-status.blade.php`
- `user.whatsapp.index`, `user.whatsapp.conversations`, `user.whatsapp.conversation_show` (referenced by controllers)

### Config

**`config/services.php`**:
- `whatsapp`: app_id, app_secret, verify_token, api_version, embedded_signup_config_id, embedded_signup_redirect_uri
- `whatjet`: base_url, api_version, api_key, webhook_secret, timeout — **configured but unused**

**`config/database.php`**:
- `whatsapp` connection (WHATSJET_DB_* env) — configured but disabled on live server

**`.env`**:
- Meta/Facebook app credentials configured
- `WHATSAPP_APP_ID`/`WHATSAPP_APP_SECRET`/`WHATSAPP_VERIFY_TOKEN` set
- `WHATJET_BASE_URL`/`WHATJET_API_KEY`/`WHATJET_WEBHOOK_SECRET` empty (disabled)

### Tests (3 files)

| File | Coverage |
|------|----------|
| `tests/Feature/WhatsAppSaaSTest.php` | Thread isolation, replay claims, governed auto-respond, human takeover, tenant-scoped endpoints, encryption at rest |
| `tests/Feature/WhatsAppWebhookTest.php` | Signature verification, idempotency, persistence |
| `tests/Feature/WhatsAppEmbeddedSignupTest.php` | Onboarding FSM states |

---

## B. WhatsJet Audit (local copy at `C:\xampp\htdocs/test`)

The `test` folder is a **partial Laravel install** (only `User.php` model, one lock migration). The actual WhatsJet source (`App\Yantrana\Components\*`) is present under `test/app/Yantrana/`. Routes reference real controllers.

### Confirmed Capabilities

| Capability | Status | Evidence |
|------------|--------|----------|
| Multi-account / tenant isolation | YES | Vendor-based; all WhatsApp routes scoped by `vendorUid` with `api.vendor.authenticate` middleware |
| WhatsApp credentials per vendor | YES | `embedded-signup-process`, `register-phone-number`, `business-profile/update`, `display-name/update`, `two-step-verification/update` |
| WABA IDs / Phone Number IDs | YES | `syncPhoneNumbers` (engine `processSyncPhoneNumbers`), `registerPhoneNumber` |
| Access tokens stored | YES | In vendor settings (encrypted) |
| Send messages (text/media/template/interactive) | YES | `apiSendChatMessage`, `apiSendMediaChatMessage`, `apiSendTemplateChatMessage`, `apiSendInteractiveChatMessage` |
| Incoming message processing | YES | `webhook` (GET verify + POST process) → `WhatsAppServiceEngine->processWebhook()` |
| Conversations / history | YES | `message-log`, `prepareMessageLogList`, `chatView`, `getContactChatData`, `unreadCount` |
| Media handling | YES | `apiSendMediaChatMessage`, `prepareSendMediaUploader`, `uploadTempMedia` |
| Template management | YES | `WhatsAppTemplateController`: show/list/create/update/sync/delete/analytics |
| Message statuses | YES | `apiGetMessageStatus` |
| API authentication | YES | Vendor session/API token auth |

### WhatsJet GAPS (required for this integration)

| Required | WhatsJet Status |
|----------|-----------------|
| GrowthBoost integration endpoints (`/api/integrations/growthboost/*`) | ❌ MISSING |
| Service-to-service auth (HMAC/OAuth2 client creds, API key, timestamp, nonce) | ❌ MISSING (vendor session auth only) |
| Webhook FORWARDING to external app (GrowthBoost) | ❌ MISSING (webhook processed internally only) |
| Programmatic account provisioning via service API | ❌ MISSING (vendor registration is user-facing) |
| GrowthBoost tenant mapping | ❌ MISSING |
| GrowthBoost tenant isolation enforcement on service API | ❌ MISSING |

### Compatibility Conclusion

WhatsJet is a **complete, vendor-isolated WhatsApp BSP** with messaging, templates, media, webhooks, health checks, and embedded signup. It is a sound backend. However, it **lacks the service-to-service integration layer** GrowthBoost needs. That layer must be built in WhatsJet and consumed by GrowthBoost. WhatsJet's vendor model maps cleanly to GrowthBoost tenants.

---

## C. Reconciliation Plan

### 1. Components that DUPLICATE WhatsJet (delegate transport to WhatsJet)

These talk directly to Meta and should be replaced with WhatsJet Integration Gateway calls:

- `WhatsAppCloudApiService` — all Meta Graph API calls → replace with WhatsJet gateway
- `WhatsAppSender` — direct Meta POST → replace with WhatsJet outbound API
- `WhatsAppAiWorker::sendWhatsAppMessage` — direct Meta → replace with WhatsJet
- `ConnectedWebsite.whatsapp_*` columns (legacy transport) → **deprecate**, do not drop

### 2. Components that REMAIN (GrowthBoost owns — untouched)

- `Tenant` auth, tenants, subscriptions, billing
- `TenantWhatsappSettings` → **repurpose** as tenant mapping table (rename/redefine to `growthboost_whatsapp_integrations`); keep tenant_id, connection_status, waba_id, phone_number_id, display_phone_number, ai_enabled, webhook_sync_status; **drop stored Meta access_token/secrets** (WhatsJet holds credentials now)
- `WhatsappConversation` + `whatsapp_conversations` — keep as local conversation projection (tenant-scoped)
- `WhatsappWebhookEvent` + `whatsapp_webhook_events` — keep as idempotency/event log (adapt for WhatsJet webhook payloads)
- `WhatsappMessageTemplate` + `whatsapp_message_templates` — keep as local template registry (synced from WhatsJet)
- `WhatsappConversationService` — keep (thread state machine, AI/human gating)
- `ProcessWhatsAppInbound` job, `WhatsAppCommerceWorker` — keep (AI integration); change egress from Meta → WhatsJet outbound API
- `WhatsAppVerificationService`, `WhatsAppNotificationJob` — keep (notification infra)
- Existing AI workers, Nazmart, 6amMart, social integrations — **untouched**

### 3. Components to ADAPT to WhatsJet APIs

- `WhatsAppWebhookController` → becomes GrowthBoost **webhook receiver** for WhatsJet-forwarded events (signature verified with `WHATJET_WEBHOOK_SECRET`, tenant resolved via mapping table, NOT phone_number_id→TenantWhatsappSettings)
- `WhatsAppSettingsController` → connection UI talks to WhatsJet Integration Gateway (provisioning/status/disconnect) instead of Meta directly
- `WhatsAppOnboardingController` → Meta Embedded Signup remains (merchant authorizes Meta), but after authorization GrowthBoost calls WhatsJet provisioning API instead of storing Meta tokens
- `WhatsAppPaymentController` → subscription gating remains

### 4. Redundant Controllers/Services to Remove (after dependency check)

- `WhatsAppConnectController` (direct Meta connect) → replaced by WhatsJet gateway flow
- `WhatsAppCloudApiService` → replaced by `WhatsJetIntegrationGateway` service
- `WhatsAppSender` → replaced by gateway `sendMessage()`
- `ConnectedWebsite.whatsapp_*` columns → deprecate (safe forward migration, keep data)

### 5. Database Tables No Longer Required (deprecate, do NOT drop)

- `whatsapp_migration_log` — was for importing WhatsJet connections; superseded by `growthboost_whatsapp_integrations`. Mark deprecated.
- `ConnectedWebsite.whatsapp_*` columns — legacy transport; deprecate.

**Rule:** No `DROP TABLE` or data deletion. Use safe forward migrations + documented deprecation strategy.

### 6. New Table Required

`growthboost_whatsapp_integrations`:

| Field | Type | Notes |
|-------|------|-------|
| id | bigint PK | |
| tenant_id | bigint FK → tenants | Unique per tenant |
| whatsapp_provider | string | 'whatjet' |
| provider_account_id | string | WhatsJet account ID |
| provider_user_id | string | WhatsJet user ID |
| provider_whatsapp_account_id | string | WhatsJet WhatsApp account ID |
| waba_id | string | Meta WABA ID |
| phone_number_id | string | Meta Phone Number ID (unique across tenants) |
| display_phone_number | string | |
| business_email | string | |
| connection_status | string | connected/disconnected/suspended/failed |
| provisioning_status | string | REQUESTED/SUBSCRIPTION_PENDING/AWAITING_META_AUTHORIZATION/META_AUTHORIZED/PROVISIONING/ACTIVE/FAILED/SUSPENDED/DISCONNECTED |
| meta_onboarding_status | string | |
| ai_enabled | boolean | |
| webhook_sync_status | string | |
| last_synced_at | timestamp | |
| created_at, updated_at | timestamps | |

Constraints: unique on `tenant_id`; unique on `phone_number_id`.

### 7. New Service: `WhatsJetIntegrationGateway`

Location: `app/Services/WhatsJet/IntegrationGateway.php`

Responsibilities:
- Service-to-service auth (API key + HMAC signature + timestamp + nonce/replay protection)
- Account provisioning / lookup / suspend / activate / disconnect
- Connection status
- Send messages (text/media/template/interactive)
- Conversations / messages retrieval
- Template management
- Media management
- Webhook sync / delivery status sync

### 8. WhatsJet Side (to be built in `test`)

New endpoints under `/api/integrations/growthboost/*`:
- POST accounts — provision
- GET accounts/{id} — lookup
- PATCH accounts/{id}/status — suspend/activate
- POST accounts/{id}/disconnect — disconnect
- GET accounts/{id}/conversations — list conversations
- GET conversations/{id}/messages — list messages
- POST messages/send — send message
- GET templates — list templates
- POST templates — create template
- GET health — health check

Plus:
- Service-to-service auth middleware (HMAC + timestamp + nonce)
- Webhook forwarding to GrowthBoost webhook receiver (signed, timestamped, idempotent)

---

## Pre-Conditions Before Any Changes

1. **No git repo exists** in GrowthBoost (`fatal: not a git repository`). Initialize git + create a feature branch before restructuring.
2. WhatsJet needs **new integration endpoints + service-to-service auth + webhook forwarding** built before GrowthBoost can consume them.
3. No destructive changes (drops/deletes) until this plan is approved.

---

## Implementation Stages (per Master Prompt)

| Stage | Focus |
|-------|-------|
| 1 | Audit and architecture reconciliation (this document) |
| 2 | WhatsJet integration API (endpoints + auth + forwarding) |
| 3 | GrowthBoost tenant mapping (`growthboost_whatsapp_integrations`) |
| 4 | Meta onboarding (Embedded Signup, unchanged flow + WhatsJet provisioning call) |
| 5 | Automated account provisioning (state machine, idempotent) |
| 6 | Webhook forwarding and synchronization (WhatsJet → GrowthBoost) |
| 7 | GrowthBoost WhatsApp Inbox (merchant UI) |
| 8 | Template management interface |
| 9 | GrowthBoost AI integration (existing AI orchestrator, egress via WhatsJet) |
| 10 | Admin Provisioning Centre |
| 11 | Production testing and deployment |

---

## Final Acceptance Criteria (summary)

1. Vendor subscribes to GrowthBoost
2. Opens Business → Channels → WhatsApp
3. Connects Meta business account
4. GrowthBoost provisions WhatsJet account
5. Mapping saved
6. WhatsApp number active
7. Customer sends WhatsApp message
8. WhatsJet receives/processes
9. WhatsJet forwards event to GrowthBoost
10. GrowthBoost identifies correct tenant
11. Message appears in vendor's GrowthBoost Inbox
12. Vendor replies through GrowthBoost
13. WhatsJet delivers reply through Meta
14. Delivery statuses synchronize
15. Merchant manages templates from GrowthBoost
16. Merchant enables GrowthBoost WhatsApp AI
17. AI retrieves real tenant-specific commerce info
18. AI replies through WhatsJet
19. Merchant takes over conversation
20. Multiple tenants operate independently
21. No merchant logs into WhatsJet
22. No merchant accesses another merchant's account/messages

---

**No files were modified, no tables dropped, no data deleted during this audit.** Awaiting approval to proceed with Stage 1.
