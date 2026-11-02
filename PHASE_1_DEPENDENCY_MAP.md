# Phase 1 — Dependency Map & Source Protection

**Application:** GrowthBoost (thegrowthboost.com.ng) ↔ WhatsJet (whatsappbusiness.replenishworld.com.ng)  
**Branch:** `feature/whatsjet-integration`  
**Baseline commit:** `6f369a4` (initial baseline before WhatsJet integration)  
**Date:** 2026-11-02

---

## 1. Source Code Protection (Complete)

| Step | Status | Detail |
|------|--------|--------|
| Git initialized in GrowthBoost | ✅ | `git init` |
| Initial baseline committed | ✅ | Commit `6f369a4` on `main` |
| Feature branch created | ✅ | `feature/whatsjet-integration` |
| Working tree clean | ✅ | `git status` clean |

**No destructive changes made.** All tables, data, migrations, and production functionality preserved.

---

## 2. Application Versions

| Application | Path | Framework | Notes |
|-------------|------|-----------|-------|
| GrowthBoost | `C:\xampp\htdocs\GrowthBoost` | `laravel/framework ^10.10` (composer.json) | `php artisan --version` timed out on boot |
| WhatsJet | `C:\xampp\htdocs\test` | `laravel/framework ^12.0` (composer.json), confirmed `12.56.0` | Local copy at `test` folder |

**Version mismatch:** GrowthBoost is Laravel 10.x; WhatsJet is Laravel 12.x. They are independent applications communicating over HTTP — no shared codebase, so version mismatch is acceptable.

---

## 3. WhatsJet Source Completeness Assessment

The local WhatsJet copy (`C:\xampp\htdocs/test`) contains:

| Component | Status | Path |
|-----------|--------|------|
| Yantrana framework base | ✅ | `app/Yantrana/Base`, `Support`, `__Laraware` |
| WhatsAppService component | ✅ | `app/Yantrana/Components/WhatsAppService/` |
| Controllers | ✅ | `WhatsAppServiceController.php` (1180 lines), `WhatsAppTemplateController.php` |
| Services | ✅ | `WhatsAppApiService.php`, `WhatsAppConnectApiService.php`, `OpenAiService.php` |
| Engine | ✅ | `WhatsAppServiceEngine.php` (5061 lines) |
| Models | ✅ | `WhatsAppMessageLogModel`, `WhatsAppMessageQueueModel`, `WhatsAppTemplateModel`, `WhatsAppWebhookModel` |
| Routes | ✅ | `routes/api.php`, `routes/web.php`, `routes/auth.php`, `routes/channels.php`, `routes/console.php` |
| Vendor (Laravel 12) | ✅ | `vendor/laravel/framework` present |
| `.env` | ✅ | Configured for production (`whatsappbusiness.replenishworld.com.ng`) |
| Database migrations | ❌ **INCOMPLETE** | Only `2026_10_01_000000_create_whatsjet_locks_table.php` |
| DB tables referenced by models | ⚠️ | `whatsapp_message_logs`, `whatsapp_webhook_queue`, `vendors`, etc. — migrations missing locally |

**Critical finding:** WhatsJet's application source code is substantially complete, but **database migrations are incomplete** in the local copy. The models reference tables (`whatsapp_message_logs`, `whatsapp_webhook_queue`, `whatsapp_templates`, `vendors`) that lack local migration files. These tables exist in the production database at `whatsappbusiness.replenishworld.com.ng` but migration files are not present locally.

**Action required before Phase 2:** Either extract the missing WhatsJet migrations from production, or create them locally based on model definitions. Do not proceed with WhatsJet schema changes without confirming table existence.

---

## 4. GrowthBoost WhatsApp Dependency Map

### 4.1 Database Tables (Authoritative Mapping)

| Table | Purpose | Authoritative For | Migration |
|-------|---------|-------------------|-----------|
| `tenant_whatsapp_settings` | Tenant WhatsApp connection settings (Meta credentials, onboarding FSM) | Connection status, phone_id, waba_id, access_token (encrypted), ai_enabled, handoff_policy, onboarding_state | `2026_07_31_100005` + extensions |
| `whatsapp_conversations` | Conversation THREADS with AI/human state machine | Thread status (AI_ACTIVE → HUMAN_ACTIVE → CLOSED), summary, human takeover state | `2026_10_12_020000` |
| `whatsapp_webhook_events` | Idempotent webhook delivery claim | Replay/duplicate protection (unique on phone_id + external_message_id) | `2026_10_12_020100` |
| `whatsapp_message_templates` | Tenant-scoped Meta template registry | Template name, language, category, approval status, metadata | `2026_11_02_000000` |
| `tenant_whatsapp_contacts` | Tenant WhatsApp contacts | Contact name, phone, opt-in, verification | `2026_07_31_200001` |
| `whatsapp_migration_log` | Non-sensitive WhatsJet import log | Historical import records (deprecated post-migration) | `2026_10_28_000000` |
| `connected_websites` (whatsapp_* columns) | **LEGACY** WhatsApp transport credentials | Legacy whatsapp_api_key, whatsapp_phone_number, whatsapp_access_token, whatsapp_business_account_id | `2026_07_30_100000` |
| `sales_conversations` | Flat message log (shared across channels) | Actual message content, direction, metadata (NOT WhatsApp-specific; shared with other channels) | Pre-existing |
| `tenants` | Master tenant identity | Tenant ID (authoritative tenant source) | Pre-existing |

**Data reconciliation:**
- `whatsapp_conversations` owns thread **state** (AI/human control, summary, timestamps) — tenant-scoped via `tenant_id` + `tenant_whatsapp_settings_id`
- `sales_conversations` owns message **content** (flat log, channel='whatsapp', metadata JSON with phone, message_id, thread_id, direction)
- `tenant_whatsapp_settings` owns **connection credentials** (Meta tokens, phone_id, waba_id) — to be replaced by WhatsJet mapping
- No competing message histories exist; `whatsapp_conversations` + `sales_conversations` together form the complete conversation record

---

### 4.2 Models

| File | Responsibility | Dependencies | Depended Upon By |
|------|---------------|--------------|------------------|
| `TenantWhatsappSettings` | Encrypted connection + onboarding FSM | `EncryptsAttributes` trait, `Tenant` | WhatsAppSettingsController, WhatsAppConnectController, WhatsAppOnboardingController, WhatsAppSender, WhatsAppWebhookController, WhatsAppNotificationJob, WhatsAppVerificationService |
| `WhatsappConversation` | Thread state machine | `Tenant`, `TenantWhatsappSettings` | WhatsAppConversationService, WhatsAppSettingsController, WhatsAppWebhookController, WhatsAppCommerceWorker |
| `WhatsappWebhookEvent` | Idempotent claim | None | WhatsAppWebhookController |
| `WhatsappMessageTemplate` | Template registry | `Tenant`, `TenantWhatsappSettings` | WhatsAppSettingsController (index) |
| `TenantWhatsappContact` | Contacts | `Tenant` | TenantWhatsappSettings |

---

### 4.3 Services

| File | Responsibility | Transport Target | Callers |
|------|---------------|------------------|---------|
| `WhatsAppCloudApiService` | Direct Meta Graph API client | Meta Graph API (graph.facebook.com) | WhatsAppSettingsController, WhatsAppConnectController, WhatsAppWebhookSubscriptionJob |
| `WhatsAppConversationService` | Thread resolution, AI/human gating, checkout lifecycle | Local DB | WhatsAppSettingsController, WhatsAppWebhookController, WhatsAppCommerceWorker, HandlesWhatsAppTools, HandlesCartTools |
| `WhatsAppSender` | Single tenant-scoped egress for AI workforce | Meta Graph API (graph.facebook.com) | WhatsAppCommerceWorker, WhatsAppAiWorker, HandlesWhatsAppTools (sendWhatsApp tool), CartRecoveryAiWorker, ReferralAiWorker, ReengagementAiWorker, BackInStockAiWorker, PriceDropAiWorker, FeedbackRecoveryAiWorker, WorkforceController, ToolRegistry |
| `WhatsAppVerificationService` | OTP verification flow | Local + WhatsAppNotificationJob | OnboardingController, TenantWhatsappSettings |

**Critical compatibility rule:** `WhatsAppSender` is called by **7 AI workers + ToolRegistry + WorkforceController + HandlesWhatsAppTools**. Do not delete or change its public interface without updating all callers. The approved approach: **preserve the `WhatsAppSender::send()` interface, replace the underlying transport** (Meta Graph API → WhatsJet Integration Gateway).

---

### 4.4 Controllers

| File | Responsibility | Routes |
|------|---------------|--------|
| `WhatsAppSettingsController` | Index, connect, disconnect, AI preferences, conversations list/show, sendMessage, takeover/resume | `user.whatsapp.*` |
| `WhatsAppConnectController` | Show, connect, test, webhook subscribe, disconnect, refreshToken | `api.whatsapp.connect.*` |
| `WhatsAppOnboardingController` | Embedded Signup v4 start/callback/status | `user.whatsapp.onboarding.*` |
| `WhatsAppPaymentController` | WhatsApp subscription payment (yearly) | `user.whatsapp.payment.*` |
| `WhatsAppWebhookController` | Meta webhook verify + receive (HMAC-signed, tenant resolved by phone_number_id) | `api.webhooks.whatsapp` (verify/receive) |

### 4.5 Jobs / Workers

| File | Responsibility | Queue |
|------|---------------|-------|
| `ProcessWhatsAppInbound` | Queue dispatch to WhatsAppCommerceWorker | `ai-events` |
| `WhatsAppNotificationJob` | Stub notification job | `ai-low` |
| `WhatsAppWebhookSubscriptionJob` | Subscribes WABA to webhook | `whatsapp` |
| `WhatsAppAiWorker` | Direct Meta Graph API sending (legacy v19.0) | — |
| `WhatsAppCommerceWorker` | Governed tool-loop draft → send via WhatsAppSender | — |
| `CompleteOnboardingJob` | Dispatches WhatsAppNotificationJob | — |

### 4.6 AI Workers Using WhatsAppSender (Direct Meta Transport)

These 7 workers bypass `WhatsAppCommerceWorker` and call `WhatsAppSender::send()` directly:

| Worker | File |
|--------|------|
| CartRecoveryAiWorker | `app/Workers/AI/CartRecoveryAiWorker.php:113` |
| ReferralAiWorker | `app/Workers/AI/ReferralAiWorker.php:110,173` |
| ReengagementAiWorker | `app/Workers/AI/ReengagementAiWorker.php:176` |
| BackInStockAiWorker | `app/Workers/AI/BackInStockAiWorker.php:94,172` |
| PriceDropAiWorker | `app/Workers/AI/PriceDropAiWorker.php:110` |
| FeedbackRecoveryAiWorker | `app/Workers/AI/FeedbackRecoveryAiWorker.php:145` |
| WorkforceController | `app/Http/Controllers/Api/V1/WorkforceController.php:193` |

**AIOrchestrator** registers `whatsapp-worker` → `WhatsAppAiWorker` and `whatsapp-commerce-worker` → `WhatsAppCommerceWorker`.

---

### 4.7 Routes

| File | Route Group | Purpose |
|------|-------------|---------|
| `routes/api.php` | `webhooks/whatsapp` | Meta webhook verify (GET) + receive (POST), HMAC-signed |
| `routes/api.php` | `onboarding.whatsapp-setup` | Save WhatsApp onboarding data |
| `routes/api.php` | `whatsapp` | status, initiate-verification, verify-otp |
| `routes/api.php` | `whatsapp/connect` | show, connect, test, webhook, refresh-token, disconnect |
| `routes/user.php` | `whatsapp` | index, connect, disconnect, ai, conversations, takeover, resume, show, send |
| `routes/user.php` | `whatsapp.onboarding` | start, callback, status |
| `routes/user.php` | `whatsapp.payment` | create, process, callback |

---

### 4.8 Frontend Views

| File | Purpose |
|------|---------|
| `resources/views/user/whatsapp/index.blade.php` | WhatsApp settings dashboard |
| `resources/views/user/whatsapp/conversations.blade.php` | Conversation list |
| `resources/views/user/whatsapp/conversation_show.blade.php` | Single conversation view |
| `resources/views/user/whatsapp/onboarding.blade.php` | Onboarding page |
| `resources/views/user/whatsapp/payment/create.blade.php` | Payment page |
| `resources/views/user/whatsapp/payment/flutterwave.blade.php` | Flutterwave payment |
| `resources/views/user/whatsapp/payment/manual.blade.php` | Manual payment |
| `resources/views/onboarding/screen-whatsapp-setup.blade.php` | Onboarding WhatsApp setup |
| `resources/views/components/whatsapp-status.blade.php` | WhatsApp status component |

---

### 4.9 Config

| File | Key | Purpose |
|------|-----|---------|
| `config/services.php` | `whatsapp` | Meta app_id, app_secret, verify_token, api_version, embedded_signup config |
| `config/services.php` | `whatjet` | WhatsJet base_url, api_version, api_key, webhook_secret — **configured but unused** |
| `config/database.php` | `whatsapp` | WhatsJet DB connection (WHATSJET_DB_*) — configured but disabled on live |
| `config/ai-workforce.php` | `whatsapp.message_received` | Event routing to whatsapp-commerce-worker |
| `.env` | `WHATSAPP_*` | Meta credentials configured |
| `.env` | `WHATJET_*` | Empty/disabled |

---

### 4.10 Tests

| File | Coverage |
|------|----------|
| `tests/Feature/WhatsAppSaaSTest.php` | Thread isolation, replay claims, governed auto-respond, human takeover, tenant-scoped endpoints, encryption at rest |
| `tests/Feature/WhatsAppWebhookTest.php` | Signature verification, idempotency, persistence |
| `tests/Feature/WhatsAppEmbeddedSignupTest.php` | Onboarding FSM states |

---

## 5. Components to Retain / Adapt / Deprecate

| Component | Action | Reason |
|-----------|--------|--------|
| `TenantWhatsappSettings` model | **ADAPT** | Repurpose as tenant mapping; drop stored Meta credentials |
| `tenant_whatsapp_settings` table | **RETAIN** | Existing data; add mapping columns via forward migration |
| `WhatsappConversation` + `whatsapp_conversations` | **RETAIN** | Thread state machine; local projection |
| `WhatsappWebhookEvent` + `whatsapp_webhook_events` | **RETAIN** | Idempotency log; adapt for WhatsJet events |
| `WhatsappMessageTemplate` + `whatsapp_message_templates` | **RETAIN** | Template registry; sync from WhatsJet |
| `WhatsAppConversationService` | **RETAIN** | Thread state, AI/human gating |
| `ProcessWhatsAppInbound` job | **RETAIN** | AI dispatch; change egress target |
| `WhatsAppCommerceWorker` | **RETAIN** | Governed tool-loop; change egress from WhatsAppSender → IntegrationGateway |
| `WhatsAppSender` | **ADAPT** (preserve interface) | Called by 7+ workers; replace internal Meta transport with WhatsJet gateway |
| `WhatsAppCloudApiService` | **DEPRECATE** | Direct Meta transport replaced by WhatsJet |
| `WhatsAppConnectController` | **DEPRECATE** | Direct Meta connect replaced by WhatsJet provisioning |
| `WhatsAppOnboardingController` | **ADAPT** | Meta Embedded Signup stays; add WhatsJet provisioning call after authorization |
| `WhatsAppWebhookController` | **ADAPT** | Becomes WhatsJet webhook receiver (not Meta direct) |
| `WhatsAppSettingsController` | **ADAPT** | UI talks to WhatsJet gateway instead of Meta directly |
| `ConnectedWebsite.whatsapp_*` columns | **DEPRECATE** | Legacy transport; keep data, don't drop |
| `whatsapp_migration_log` | **DEPRECATE** | Superseded by new mapping table |
| `WhatsAppAiWorker` (direct Meta) | **DEPRECATE** | Direct Meta sending replaced by WhatsJet |
| `growthboost_whatsapp_integrations` | **CREATE** | New tenant mapping table |

---

## 6. WhatsJet Dependencies for Phase 2

| WhatsJet Component | Purpose | Used For Integration |
|-------------------|---------|---------------------|
| `WhatsAppServiceController` | Messaging, templates, webhook, health | Existing endpoints to reuse/adapt |
| `WhatsAppTemplateController` | Template management | Existing endpoints to reuse |
| `WhatsAppServiceEngine` | Core messaging engine | Business logic for provisioning/sending |
| `WhatsAppApiService` | Meta API client | Underlying Meta communication |
| `WhatsAppConnectApiService` | Connection/onboarding | Provisioning flow |
| `WhatsAppMessageLogModel` | Message logs | Conversation/message history |
| `WhatsAppWebhookModel` | Webhook queue | Event forwarding mechanism |
| `WhatsAppTemplateModel` | Templates | Template management |
| Routes `api.php` | API route registration | Add `/api/integrations/growthboost/v1/*` |

---

## 7. Blockers & Open Questions

1. **WhatsJet migrations incomplete locally:** Only 1 migration exists. The models reference `whatsapp_message_logs`, `whatsapp_webhook_queue`, `vendors`, etc. Need to confirm these tables exist in production DB or create migrations.

2. **WhatsJet service-to-service auth does not exist:** WhatsJet uses vendor session auth (`api.vendor.authenticate`). Need to build HMAC/API-key auth for GrowthBoost integration.

3. **WhatsJet webhook forwarding does not exist:** Webhooks are processed internally only. Need to build forwarding to GrowthBoost.

4. **Laravel version mismatch:** GrowthBoost (10.x) vs WhatsJet (12.x). Acceptable for HTTP integration, but config patterns differ.

5. **Meta Embedded Signup config IDs:** `META_EMBEDDED_SIGNUP_CONFIG_ID`, `META_EMBEDDED_SIGNUP_REDIRECT_URI` — need to confirm these are valid and approved.

---

**Phase 1 complete.** Dependency map documented. No destructive changes made. Ready to proceed to Phase 2 (WhatsJet Integration API) once migration completeness is confirmed.
