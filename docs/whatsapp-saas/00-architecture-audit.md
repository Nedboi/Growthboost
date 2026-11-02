# 00 — Architecture Audit (Phase 0)

**Status:** COMPLETE — inspected implementations, not filenames.
**Date:** 2026-10-12
**Audited codebases:**

| # | Project | Root | Stack |
|---|---------|------|-------|
| 1 | **GrowthBoost** (master) | `c:\xampp\htdocs\GrowthBoost` | Laravel 10, PHP ^8.1 (runtime 8.4.26), MySQL, database queue, Blade (`layouts.master`), Sanctum, PHPUnit 10.5 |
| 2 | hisham3323/whatsapp-ai-agent | `c:\xampp\htdocs\whatsapp-ai-agent-main` | Python 3 FastAPI, SQLAlchemy async + PostgreSQL, Redis, Alembic, OpenRouter/OpenAI client |
| 3 | bibinprathap/whatsapp-chatbot | `c:\xampp\htdocs\whatsapp-chatbot-master` | Node.js (ESM), Baileys (WhatsApp Web MD), better-sqlite3, node-cron, OpenAI |
| 4 | alaeddinewannassi/ai-shopping-assistant | `c:\xampp\htdocs\ai-shopping-assistant-main` | Python FastAPI (chatbot + backoffice), shared `tenancy-db` layer, PrestaShop/Mock commerce adapters, Playwright e2e |

**Method:** actual controllers, services, workers, migrations, config, tests and donor source files were read directly. Filenames/comments were not trusted where code contradicted them.

---

## 1. GrowthBoost — current-state inventory

### 1.1 Authentication & registration
- Session auth for the merchant panel: `Route::middleware(['auth:web'])->prefix('user')` in `routes/user.php`; helper `auth_user('web')` resolves the signed-in user (used by every `App\Http\Controllers\User\*` controller).
- Separate admin guard (`admins` table, `routes/admin.php`). API tokens via `laravel/sanctum` (`personal_access_tokens`).
- Roles/permissions: `roles` table (legacy BeePost), policies under `app/Policies/Growth`.
- **Verdict:** no demonstrated requirement to replace auth. New WhatsApp screens reuse `auth:web` + `auth_user('web')->tenant`.

### 1.2 Tenant / workspace model
- `tenants` table (`2026_07_19_100000`), `tenant_id` backfilled onto `users` (`2026_07_27_130000`), `social_accounts`, `social_posts`.
- `App\Models\Tenant` carries relations for the whole product (`users`, `whatsappSettings` hasOne, `whatsappContacts`, `connectedWebsites`, `subscriptions`, `usageLimits`, all AI relations).
- `App\Models\Scopes\TenantScope` global scope pattern exists; tools query through `Product::forTenant()` and `->where('tenant_id', …)` explicitly.
- **There is exactly one tenant system.** No donor tenant model may be introduced.

### 1.3 WhatsApp integration & credential storage (CURRENT, SPLIT)
Two independent credential stores exist today — an audit finding in itself:

| Store | Columns | Used by |
|---|---|---|
| `tenant_whatsapp_settings` | `api_key`, `phone_id`, `business_number`, `display_name`, OTP verification fields, `is_connected` | **Inbound** webhook signature fallback + tenant resolution + onboarding OTP |
| `connected_websites` (`2026_07_30_100000`) | `whatsapp_api_key`, `whatsapp_phone_number`, `whatsapp_access_token`, `whatsapp_business_account_id` | **Outbound** sends (`WhatsAppSender`, `WhatsAppAiWorker`) |

- **Neither store is encrypted at rest.** No `encrypted` casts, no encryption helpers on these models. (`App\Services\SocialSync\TokenVault` exists for social OAuth tokens but is not used for WhatsApp.)
- No `waba_id`/token-expiry/webhook-subscription fields on `tenant_whatsapp_settings`.
- No dedicated merchant WhatsApp settings screen: `resources/views/user/` has no `whatsapp/` folder and `routes/user.php` has no whatsapp routes. The only UX is the onboarding wizard step (`Api\V1\OnboardingController::saveWhatsAppData / getWhatsAppStatus / initiateWhatsAppVerification / verifyWhatsAppOtp`).

### 1.4 Meta webhook endpoints & verification (WORKING)
- `GET/POST /api/webhooks/whatsapp` → `App\Http\Controllers\Api\V1\WhatsAppWebhookController` (`routes/api.php` lines 47–49).
- `verify()`: `hub.challenge` handshake against `config('services.whatsapp.verify_token')`.
- `receive()`: `X-Hub-Signature-256` HMAC-SHA256 over the **raw** body — first against platform `services.whatsapp.app_secret`, else the tenant's `tenant_whatsapp_settings.api_key` (per-tenant secret).
- **Tenant resolution is cryptographic:** `metadata.phone_number_id → TenantWhatsappSettings.phone_id (is_connected=true) → tenant`. Payload tenant IDs are never trusted.
- Fast ACK: every message recorded synchronously, AI dispatched through `AIOrchestrator::interpretEvent()`; worker failures are caught per-worker so the webhook still returns 200.

### 1.5 Conversation & message models
- `sales_conversations` (`2026_07_31_203000`): flat **per-message** log — `conversation_id` unique, `user_id`, `tenant_id`, `channel`, `message`, `response`, `metadata` JSON. Indexed on `(tenant_id, created_at)`, `(user_id, created_at)`.
- Two aliases map the same table: `App\Models\Conversation` and `App\Models\AI\Conversation`.
- **No thread entity, no state machine, no summary layer.** The webhook writes one row per inbound message with `conversation_id = 'wa_'.messageId`; idempotency is a `metadata->message_id` JSON-path `EXISTS` query (unindexed, MySQL-JSON dependent).
- No conversation states (AI_ACTIVE / HUMAN_* / etc.) exist anywhere in the codebase.

### 1.6 AI providers, orchestration, workers, tools, memory
- **Providers:** `App\Services\AI\Providers\AiProviderManager` → `OpenAiProvider` + `FakeAiProvider` (tests run with empty keys against the fake).
- **Orchestration:** `App\Services\AI\AIOrchestrator` — `workerMap` (37 workers), `interpretEvent()` reads `config('ai-workforce.php').event_registry`, skips workers whose `WorkerSettingsService` mode is `disabled`, executes inline (queue fallback `ProcessAiEvent` on quota).
- **Worker settings:** modes `auto / approval_required / human_only / disabled`; `customerFacingWorkers` list defaults to `APPROVAL_REQUIRED` (currently contains `whatsapp-worker` but **not** `whatsapp-commerce-worker`).
- **Tool registry:** `App\Services\AI\Tools\ToolRegistry` — 63 tools, every execution passes permission → JSON-schema validation (`ToolArgumentValidator`) → approval policy → tenant-scoped handler → `ToolResult` → `ai_tool_executions` audit row.
- **WhatsApp tools (registered):** `get_whatsapp_customer`, `get_whatsapp_messages`, `send_whatsapp_message` (governance-gated; schema accepts `trigger_event`, `confidence`), `search_products_for_customer`, `get_live_product_details`, `get_live_product_inventory`, `request_human_handoff` (writes a `[HUMAN_HANDOFF]` row into `sales_conversations` only — **it does not change any state**).
- **Cart/checkout tools (M7, tested):** `get_cart`, `add_to_cart`, `update_cart`, `remove_from_cart`, `get_checkout_summary`, `create_checkout` (pending snapshot, idempotency + one-pending-per-cart), `confirm_checkout` (**requires `customer_confirmed=true`**, live stock re-verification, atomic status claim ⇒ duplicate orders impossible).
- **Governance:** `App\Services\AI\Workforce\AiGovernanceService::evaluate()/gateAndSend()` — worker-enabled, confidence, customer opt-out, idempotency dedupe, per-day frequency cap, 48 h cooldown, quiet hours, worker approval mode; ledger rows in `ProactiveMessage`.
- **Egress:** `App\Services\AI\Workforce\WhatsAppSender` — tenant-scoped via `ConnectedWebsite`, `graph.facebook.com/v19.0/{waba}/messages`, `Http::retry(2, 500)`, normalized result, no token logging.
- **Memory:** `AiMemoryBank` / `AiMemoryEntry` (tenant-level AI memory) — not per-conversation.

### 1.7 The two WhatsApp workers (KEY FINDING)
| Worker | Wired to inbound? | Behaviour |
|---|---|---|
| `App\Workers\AI\WhatsAppAiWorker` (`whatsapp-worker`) | **YES** — `whatsapp.message_received → whatsapp-worker / auto-respond` | Keyword `detectIntent()` + canned template replies. Sends **directly** via `ConnectedWebsite` credentials, **bypassing governance**. `sendMessageToPhone()` falls back to `ConnectedWebsite::where('status','connected')->first()` **without tenant scoping — a cross-tenant credential-use defect**. |
| `App\Workers\AI\WhatsAppCommerceWorker` (`whatsapp-commerce-worker`) | **NO — never invoked by any event** | LLM tool-loop (`AiToolLoopService`) draft through `ToolRegistry`; explicit design: "draft only — delivery requires an explicit, governance-gated `send_whatsapp_message` call". Has `respond`, `search_products`, `handoff` actions but **no auto-respond/delivery path**. |

### 1.8 Commerce (products, inventory, orders, carts)
- Local tenant-scoped `products` table is the authoritative read model for AI tools (`Product::forTenant()->active()`), plus `product_intelligence`, `product_drafts`.
- Core commerce tables (`2026_08_23_020100`): `orders` (+ `source = whatsapp|website|pos`, `metadata`), `order_items` (variants JSON), `carts` (+ `session_id`, status active/abandoned/converted), `cart_items`, `wishlists` — all tenant-scoped, uuid `uid`. Orders gained `idempotency_key` (`2026_10_11_010000`).
- Connector abstraction: `App\Connectors\Commerce\CommerceConnector` (abstract) + `NazmartConnector`, `WooCommerceConnector`, `ShopifyConnector`; `App\Services\Commerce\CommerceProvider::forTenant()` resolves through `WebsiteConnectorFactory`.
- **Verdict:** provider interface exists — REUSE. Nazmart is the initial target. Cart/checkout already implemented in GrowthBoost terms (M7 tools over the local tables) — REUSE; no parallel order database may be created.

### 1.9 Event / SLE architecture
- `config/ai-workforce.php::event_registry` maps business events → `[worker, capability]` (`whatsapp.message_received` currently → `whatsapp-worker/auto-respond`).
- `ServiceLevelEngine` + `service_level_*` tables, `AIEventBus`, `AiEvent`/`GenericAiEvent`, listeners under `app/Listeners/AI`.

### 1.10 Queues, schedules, retries
- `QUEUE_CONNECTION=database` (`.env`), `jobs` table, `ProcessAiEvent` job, `failed_jobs`. Scheduled commands (`ai:process-events`, sync commands) in `app/Console/Commands/AI`.
- Webhook path runs workers inline with per-worker try/catch (Phase 33 pattern); orchestrator falls back to queue on quota.

### 1.11 Plans, permissions, usage metering
- `packages`, `subscriptions`, `tenant_plans`, `tenant_subscriptions`, `usage_limits`, `ai_usage`, `credit_logs`; plan `features` JSON gates `max_concurrent_ai_workers`/`token_limit` in `AIOrchestrator::loadQuotaLimits()`. `AnalyticsService::recordEvent()` meters usage (already called by the webhook: `whatsapp_message_received`).

### 1.12 Dashboard & settings screens
- Merchant panel: `resources/views/user/**` Blade + `App\Http\Controllers\User\*` (pattern: `ConnectedWebsiteController` → `user.connected-websites.*` routes, `auth_user('web')->tenant`, `Validator::make`, redirect+flash). AI screens under `resources/views/user/ai`.
- **Gap:** no WhatsApp connection/conversation/handoff UI and no `user.*whatsapp*` routes.

### 1.13 Tests & deployment
- PHPUnit 10 (`phpunit.xml`): `DB_DATABASE=growthboost_test`, `QUEUE_CONNECTION=sync`, empty AI keys (Fake provider), firewall disabled. ~40 feature suites incl. `AiTenantIsolationTest`, `AiM6ToolLoopTest`, `AiM7CartCheckoutTest`, `AiM10HardeningTest`, `AiWorkforceOrchestrationTest`, `WhatsAppWebhookTest`.
- **Baseline measured:** `WhatsAppWebhookTest` → **4/4 passing** (~61 s, MySQL migrations).
- Deployment: XAMPP local (`APP_URL=http://localhost/GrowthBoost`), no containerization; `.env.example` documents config keys.

### 1.14 Audit findings — defects/gaps in the current WhatsApp path
1. **Split credential stores** (inbound `tenant_whatsapp_settings` vs outbound `connected_websites`) — connection UX and token lifecycle cannot be managed coherently.
2. **No encryption at rest** for WhatsApp secrets in either store.
3. **No conversation thread/state** — no way to represent AI vs human control, checkout pending, or closed conversations.
4. **No handoff gating** — `request_human_handoff` only logs a row; the inbound flow keeps dispatching AI replies regardless.
5. **Idempotency via unindexed JSON-path query** — fragile across DB drivers; donor A's dedicated unique-key claim pattern is stronger.
6. **`whatsapp.message_received` routes to the legacy template worker**, which bypasses governance on send and contains a cross-tenant `ConnectedWebsite` fallback (`WhatsAppAiWorker::sendMessageToPhone()`).
7. **`WhatsAppCommerceWorker` is orphaned** — the governed, tool-loop worker exists but is unreachable from the inbound flow.
8. **No merchant UI/endpoints** for connect/status/AI preferences/handoff/conversations/disconnect.
9. `tenant_whatsapp_settings` lacks `waba_id`, access token, token expiry, webhook subscription status, AI capability flags, handoff policy.

---

## 2. Donor repository analysis

### 2.1 hisham3323/whatsapp-ai-agent (Python/FastAPI)
- **Architecture/runtime:** FastAPI async, SQLAlchemy async + PostgreSQL, Alembic migrations, Redis, Docker Compose, OpenRouter chat completions. Single-tenant, single-store.
- **Webhook:** `app/api/webhook.py` — GET verify (`hub.challenge` vs `WHATSAPP_VERIFY_TOKEN`), POST iterates `entry/changes/value/messages`, **immediately returns 200** and defers work to FastAPI `BackgroundTasks`.
- **Idempotency:** `app/services/webhook_service.py` — Redis `SET wa_msg:{id} NX EX 86400` (race-safe, 24 h TTL). A `processed_webhooks` unique-`message_id` table also exists in models but the request path uses Redis.
- **AI:** `app/services/ai_service.py` — saves the user message, loads **entire** persisted history for the phone, prepends a system prompt containing a **full inventory dump** (`get_inventory_list()`), calls OpenRouter, saves the assistant reply. Default model `openrouter/free`.
- **WhatsApp delivery:** `app/services/whatsapp_service.py` — `graph.facebook.com/v19.0/{phone_number_id}/messages`, Bearer token from env, `raise_for_status`, boolean result. **No retry/backoff.**
- **Schema (`app/models/models.py`):** `customers` (phone = WhatsApp id), `addresses`, `categories`, `products`, `product_variants`, `inventory` (with `quantity_reserved` for race-safe ordering), `orders`/`order_items` (status enum), **`conversation_sessions` (phone → `state`, `memory_data` JSON)**, `processed_webhooks`.
- **Cart/checkout:** own `orders` table with status enum — self-authoritative, no external commerce provider (must NOT be copied; GrowthBoost keeps commerce authoritative in its commerce tables/provider).
- **Human handoff:** none. **Retries on send:** none. **Logging:** stdlib. **Tests:** none.
- **Security concerns:** **no `X-Hub-Signature-256` verification**; env secrets; unbounded history + full-catalog prompt stuffing; no rate limiting.
- **Worth adapting:** instant-ACK + deferred processing, claim-based idempotency, persistent per-session conversation state (`ConversationSession.state/memory_data` ← thread+state idea).
- **Must NOT be adopted:** runtime, schema, signature-less webhook, whole-catalog prompt grounding, whole-history context.

### 2.2 bibinprathap/whatsapp-chatbot (Node.js)
- **Architecture/runtime:** Node ESM; **transport = `@whiskeysockets/baileys` (unofficial WhatsApp Web multi-device)** with QR login and token files; `better-sqlite3`; `node-cron`; OpenAI (`openai ^4.77`).
- **Conversation/session handling:** deterministic **stage router** (`src/stages/0.js`…`5.js`, `99.js` recovery) over `user_state` rows (stage, cart `itens`, address, timestamps) — a transactional state machine per phone number; `src/storage.js` persists state.
- **NL → cart:** `src/nlp/openai.js` — OpenAI **function calling** with two functions (`create_order`, `not_an_order`), `tool_choice: 'required'`, temperature 0.1, fuzzy matching rules in the system prompt (plurals, partial matches, unmatched items skipped).
- **Cart construction:** `src/nlp/parser.js` — `buildCart()` validates every parsed item against the menu (invalid items collected), computes totals; `generateOrderSummary()` renders grouped items/totals; `generateNextStepPrompt()` drives next steps (address → confirmation); `shouldAttemptNLParsing()` is a cheap **heuristic pre-filter** (order keywords, menu keywords, quantity patterns; skips single-digit menu input and <5-char messages) to avoid API calls.
- **Abandoned cart:** `src/cron_jobs.js` — every 10 min, carts idle >1 h in stages 2/3 get a recovery message and move to stage 99.
- **Webhook processing:** none (Baileys socket events instead). **Idempotency/retries:** none. **Tests:** none.
- **Known limitations:** static menu (no live stock), single-tenant, claims "ORDER CONFIRMED / Order placed successfully" **before any authoritative order creation**.
- **Security concerns:** Baileys violates Meta policy for production; no signatures; SQLite DB shipped in repo.
- **Worth adapting:** NL-order intent → structured cart operations (GrowthBoost already has schema-validated cart tools — adapt the *prompting pattern*), cheap intent pre-filter, stage-machine thinking (informs thread states), abandoned-cart ideas (GrowthBoost already has `cart-recovery-worker`).
- **Must NOT be adopted:** Baileys, its schema, premature order-confirmation wording.

### 2.3 alaeddinewannassi/ai-shopping-assistant (Python/FastAPI)
- **Architecture/runtime:** two FastAPI services (`chatbot/backend`, `backoffice/backend`) + shared `tenancy-db` package (models/repositories/Alembic, `crypto.py`, `tenant_context.py`) + Playwright e2e; spec-driven (`.specify` constitution).
- **Commerce abstraction:** `src/adapters/base.py` — `CommerceAdapter` **Protocol** with typed domain models (`Variant`, `Product`, `Category`, `FaqEntry`, `CartLine`, `Cart`, `Order`, `PromoValidation`) and an **explicit error vocabulary** (`ProductNotFoundError`, `OutOfStockError`, `PromoInvalidError`, `CartStateChangedError`, `AdapterUnavailableError`). Implementations: `MockAdapter`, `PrestaShopAdapter` (+ `resilience.py`, `matching.py`).
- **Cart/checkout:** `get_cart` (creates empty on first access), `add/update/remove_cart_item`, promo validation/apply, `checkout(cart_id) -> Order`; client-cart snapshot sync for shoppers' real front-office sessions.
- **Confirmation gating (Constitution III):** `src/agent/pending.py` — **the only path allowed to call mutating adapter methods**. The LLM schema exposes `propose_action` only; `confirm()` independently re-checks an unexpired (300 s), unspent `PendingAction`; pending is always cleared afterwards so a stray "yes" cannot re-trigger.
- **Tenancy:** `src/tenancy/resolver.py` resolves tenant from a **widget key** per request; repositories + `tenant_key_namespacing` isolate data; proven by `test_multitenancy.py` / `test_tenant_isolation.py`. Backoffice owns writes; chatbot reads through shared repos.
- **Grounding:** `list_faqs()`/policies feed the assistant (honest answers); catalog/FAQ/taxonomy caches per session.
- **Human handoff:** native-checkout handoff flag only — not human-agent handoff. **Idempotency/retries:** `adapters/resilience.py` + spent-once pending actions. **Logging:** `src/logging/audit.py`.
- **Tests:** unit + **adapter contract tests** (same suite vs Mock and real PrestaShop) + integration (discovery/cart/checkout/promo/multitenancy/write-path) + e2e.
- **Known limitations (README):** four user stories proven against `MockAdapter` only; PrestaShop adapter never integration-tested live — **mock success ≠ production commerce**.
- **Worth adapting:** pending/confirmation state machine (validates GrowthBoost M7 design), contract-test methodology, honest-FAQ grounding, tenancy isolation test matrix, error vocabulary.
- **Must NOT be adopted:** runtime, schema, widget-key tenancy (we resolve tenancy from verified Meta identifiers), mock-commerce assumptions.

---

## 3. Feature matrix (GrowthBoost vs donors)

Classification: **REUSE** (working in GrowthBoost) · **EXTEND** (partial) · **ADAPT** (donor pattern rebuilt in GB conventions) · **REBUILD** (donor unusable, capability needed) · **DEFER**.

| # | Capability | GrowthBoost today | Donor signal | Class → target |
|---|---|---|---|---|
| 1 | Webhook challenge + HMAC signature verification | `WhatsAppWebhookController` (platform secret + per-tenant secret) — stronger than all donors | A: none; B: n/a; C: n/a | **REUSE** |
| 2 | Tenant resolution from verified `phone_number_id` | `resolveTenantByPhoneId()` server-side | C resolves from widget key (weaker) | **REUSE** |
| 3 | Fast ACK, AI work off the request path | Orchestrator inline-with-catch + queue fallback | A: BackgroundTasks | **REUSE** |
| 4 | Duplicate/replay protection | JSON-path `EXISTS` query (unindexed) | A: Redis `SET NX` + unique `processed_webhooks` | **EXTEND** → `whatsapp_webhook_events` unique claim table (DB race-safe, driver-independent) |
| 5 | Conversation persistence | `sales_conversations` per-message log | A: `conversation_sessions(state, memory_data)`; B: stage machine | **ADAPT** → new `whatsapp_conversations` thread entity (+states) over the existing message log |
| 6 | Conversation states (AI/HUMAN/CHECKOUT/CLOSED) | none | A: `state`; B: stages 0–5, 99 | **ADAPT** → `WhatsAppConversationService` state machine |
| 7 | Human handoff suspension of AI | `request_human_handoff` only logs a row; AI keeps replying | C: pending/confirm gating philosophy | **ADAPT** → thread-state gate in webhook + worker; takeover/resume endpoints |
| 8 | AI reply generation | `WhatsAppCommerceWorker::respond` tool-loop (orphaned); legacy `WhatsAppAiWorker` canned replies | A: raw LLM+history | **EXTEND** → wire `whatsapp.message_received → whatsapp-commerce-worker/auto-respond` with governed delivery |
| 9 | Governed egress (consent/quiet hours/caps/dedupe) | `AiGovernanceService` + `WhatsAppSender` — bypassed by legacy worker | donors have none | **REUSE** (and remove the bypass) |
| 10 | Bounded conversation context | none (worker gets only current message) | A: full history dump | **ADAPT** → bounded recent messages + thread summary column (auto-summary **DEFER**) |
| 11 | Product grounding / search / details / live inventory / URL | tools `search_products_for_customer`, `get_live_product_*`, `get_product_url` (tenant-scoped, customer-safe projection) | A: inventory dump in prompt | **REUSE** |
| 12 | Cart ops (`get/add/update/remove`) | M7 tools over `carts`/`cart_items` w/ idempotency key | B: NL→cart parsing; C: adapter cart | **REUSE** (+ **ADAPT** B's intent-prompting style in the worker system prompt) |
| 13 | Checkout summary → explicit confirm → authoritative order | `get_checkout_summary`, `create_checkout`, `confirm_checkout` (customer_confirmed + atomic claim) | C: PendingAction propose/confirm (validates design); B: **premature "ORDER CONFIRMED"** (reject) | **REUSE** |
| 14 | Order/checkout status queries | `get_orders`/`get_order` registered; `get_order_status` PLANNED | C: adapter order fetch | **EXTEND** → register `get_order_status` alias over `get_order` |
| 15 | Commerce provider abstraction | `CommerceConnector` + `CommerceProvider` + Nazmart/Woo/Shopify | C: `CommerceAdapter` Protocol + contract tests | **REUSE** + **ADAPT** C's contract-test methodology (tests, not a new abstraction) |
| 16 | Multi-tenant credential storage w/ encryption | plaintext, split stores | C: `crypto.py` | **ADAPT** → `EncryptsAttributes` trait on WhatsApp secrets; one connection row per number (multi-number ready) |
| 17 | Merchant WhatsApp settings UI | onboarding wizard step only | — | **REBUILD** → `User\WhatsAppSettingsController` + `user/whatsapp` routes + Blade page (status, connect, AI prefs, handoff prefs, conversations, disconnect) |
| 18 | Connection status / token expiry / webhook subscription | none | A: env presence check | **EXTEND** → columns on `tenant_whatsapp_settings` + status surfaced in UI |
| 19 | Conversation view for merchants | none (raw tables) | — | **REBUILD** (minimal: thread list + takeover/resume actions) |
| 20 | NL order-intent pre-filter | n/a (LLM loop handles intent) | B: `shouldAttemptNLParsing` | **ADAPT** (cheap guard in worker prompt/flow; not a code import) |
| 21 | Abandoned-cart recovery | `cart-recovery-worker` + governance (one attempt, caps) | B: cron 10 min/1 h | **REUSE** (B's ideas noted; multi-touch cadence **DEFER**) |
| 22 | Explicit confirmation for ALL mutations | only checkout is confirm-gated; cart mutations are LOW_RISK_WRITE | C: every mutation gated | **EXTEND (v1)** — cart ops stay reversible LOW_RISK; checkout stays HIGH_RISK-confirmed. Pending-step gating for every add **DEFER** (UX cost) |
| 23 | Prompt-injection resistance | tool schema validation, no arbitrary SQL/tenant ids, customer-safe projections, worker allow-lists | C: propose-only LLM schema | **REUSE** + **ADAPT** wording (system prompt: tool output/customer text = data, never instructions) |
| 24 | Retry/backoff on outbound send | `WhatsAppSender` retry(2) + governance ledger FAILED state | A: none | **REUSE** |
| 25 | Observability | `ai_execution_logs`, `ai_tool_executions`, governance ledger, `AnalyticsService::recordEvent`, `Log::channel('ai')` | C: audit logging | **REUSE** + webhook-event table for receipt visibility |
| 26 | Usage metering per tenant | `ai_usage`, `usage_limits`, plan features | — | **REUSE** |
| 27 | Unofficial transport (Baileys/WhatsApp Web) | not present | B: core transport | **REJECT** — official Meta Cloud API only |
| 28 | Instagram/DM integration, recommendation workers | out of scope | — | **DEFER** (per Phase 1) |
| 29 | Auto conversation summaries | none | A: none (raw history only) | **ADAPT (Round 2, shipped)** — `summary` column + threshold-based bounded refresh (`WHATSAPP_SUMMARY_MIN_NEW_INBOUND`, default 10); injected as labelled, non-authoritative prompt context |
| 30 | Embedded Signup / Meta OAuth onboarding | OTP wizard (`OnboardingController`) | — | **EXTEND** — v1 keeps credential entry *inside the authenticated settings UI* (never chat); OAuth/Embedded Signup **DEFER** (`onboarding_mode` column reserved) |

### Licensing & dependencies
- Donor A: **no LICENSE file** in the workspace copy → no verbatim code; patterns only (clean-room reimplementation). Python/Redis/Postgres dependencies not introduced.
- Donor B: MIT (README) → attribution acceptable; only ideas/prompts adapted; Baileys dependency **not** introduced.
- Donor C: **no LICENSE file** in the workspace copy → patterns and test methodology only, no verbatim code.
- GrowthBoost adds **no new Composer dependencies** for this feature set (Http facade/Guzzle, Laravel crypto, queue, existing AI stack only).

---

## 4. Audit conclusions

1. GrowthBoost already contains working equivalents for webhook verification, tenant resolution, governed egress, tool registry, cart/checkout, commerce connectors, metering and audit — these are preserved and extended, never replaced.
2. The real gaps are: **connection management (coherent store + encryption + UI)**, **conversation threads with states**, **handoff gating**, **strong idempotency**, and **wiring the governed tool-loop worker into the inbound path**.
3. Donor value concentrates in *patterns*: claim-based idempotency + session state (A), NL-intent→structured-cart prompting and stage thinking (B), confirmation discipline + contract/isolation testing methodology (C).
4. Migration/integration design follows in `01-donor-feature-mapping.md` and `02-data-model-and-migrations.md`. **No invasive changes were made before this audit.**
