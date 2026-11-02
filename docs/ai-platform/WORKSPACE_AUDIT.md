# GrowthBoost AI Platform — Workspace Audit (Milestone 1)

**Date:** 2026-10-09
**Scope:** Full inspection of `c:\xampp\htdocs` workspace, with deep inspection of GrowthBoost and lighter verification of reference projects. No code was modified during this audit.

---

## 1. Projects Identified

| Directory | Framework / Runtime | Role | Verified how |
|---|---|---|---|
| `GrowthBoost` | Laravel 10 (`^10.10`), PHP `^8.1` (tests ran on PHP 8.4.26, PHPUnit 10.5.40) | **Primary product** — multi-tenant AI commerce platform (ex-BeePost; `BeePost v2.2 Nulled.rar` present at root) | Deep inspection: composer, config, app tree, migrations, routes, tests |
| `nazzmart` | Laravel (PHP `^8.3`), modular (`core/Modules` + plugins), multi-tenant route files (`tenant.php`, `tenant_api.php`, `tenant_admin.php`) | Reference — Nazmart standalone-store commerce platform | Root + `core/` structure, `composer.json`, route files |
| `NewMarket` | Laravel (PHP `^8.2`), modules: `Blog`, `TaxModule`, `AI`, `MarketplaceRecommendationEngine`; multi-vendor models (`Seller`, `Shop`, `SellerProduct`, order/earning tables); app name **MarketSquare** | **Candidate** 6amMart-style multi-vendor marketplace | Structure, `composer.json`, `.env`, models, `modules_statuses.json` |
| Others (`whatsapp-ai-agent-main`, `laravel-instagram-feed-master`, `RetailAI`, etc.) | Various | Not required for Milestone 1; existence noted only | Directory listing |

### ⚠ Verification notes

- **No directory named `6ammart` exists in the workspace.** `NewMarket` (MarketSquare) is the only multi-vendor marketplace codebase found. Treat NewMarket as an *unconfirmed* 6amMart stand-in until the product owner confirms. All 6amMart integration planning is **deferred** (see `INTEGRATION_GAPS.md`).
- Nazmart and NewMarket were inspected at structure/API level only. **No database credentials, running instances, or live APIs were exercised.** No claim in this audit implies their APIs work.


---

## 2. GrowthBoost — Audit Detail

### 2.1 Runtime & Dependencies

- `laravel/framework ^10.10`, `laravel/sanctum ^3.2`, `guzzlehttp/guzzle ^7.2`, `orhanerday/open-ai ^4.9`, `socialiteproviders/{instagram,tiktok,twitter,youtube,linkedin}`, `laravel/socialite`.
- Queue: `QUEUE_CONNECTION=database`. Cache/session: file. Deployment: XAMPP subdirectory (`http://localhost/GrowthBoost`), Apache `.htaccess` front controller.
- ⚠ **Do NOT run `route:cache`** on this subdirectory install (documented breakage in `GROWTHBOOST_GAP_REVIEW.md`). ⚠ **Do NOT run `config:cache` while testing** — it overrides `phpunit.xml`'s test DB and previously caused 105 false failures.

### 2.2 Authentication, Tenancy, Authorization

- Custom multi-tenancy: `tenant_id` foreign keys + `App\Models\Scopes\TenantScope` + `Product::scopeForTenant()` query scope; `app('tenant')` container helper; `tenant` middleware on protected API routes (`Route::middleware(['auth:sanctum','tenant'])` in `routes/api.php`).
- Auth: `auth:sanctum` for API, web guard for dashboard; separate Admin + User areas (`app/Http/Controllers/{Admin,User}`); policies in `app/Policies`.
- No package-based tenancy (no stancl/tenancy). **Existing tenancy is preserved** — no migration proposed.

### 2.3 Database

- MySQL via XAMPP; ~108 migrations; guarded/idempotent pattern already used (`if (!Schema::hasTable(...))` in `2026_08_23_020100_create_core_commerce_tables.php` → `orders`, `order_items`, `carts`, `cart_items`, `wishlists`).
- AI/social migrations: `ai_usage`, `ai_infrastructure_tables`, `ai_workforce_tables`, `ai_tool_executions` (2026_09_24), `ai_job_executions`, `social_contents`, `social_product_imports`, `product_social_sources`, `social_sync_runs`, `ai_growth_intelligence_tables`.
- Existing AI models (`app/Models/AI/`): `AiToolExecution`, `AiExecutionLog`, `AiWorkerRun`, `AiEvent`, `AiMemoryBank`, `AiOpportunity`, `AiRecommendation`, `ProactiveMessage`, `CustomerProfile`, `WorkerSetting`, and more.

### 2.4 AI Systems Found — **three overlapping orchestrator systems already exist**

| System | Location | Status |
|---|---|---|
| **Active workforce orchestrator** | `app/Services/AI/AIOrchestrator.php` (`class AiOrchestrator`): `dispatchTask()`, `resolveWorkerForTask()`, worker quotas, `selectProvider()`, `interpretEvent()` via `config/ai-workforce.php` event registry, `toolSchemasForWorker()` | **ACTIVE — reuse as the single orchestrator** |
| Legacy event orchestrator | `app/AI/Orchestrator/AIOrchestrator.php` + `app/AI/Workers/*` (18 workers) + `config/ai.php` worker map | **LEGACY — preserved, not to be extended** (see `docs/AI_WORKFORCE_INVENTORY.md` §2) |
| Content-optimization service | `app/Services/AI/AIOrchestrationService.php` (heuristic caption/SEO scoring, no LLM) | Utility service; reuse heuristics, not an orchestrator |


### 2.5 Tool Registry — **already exists and passes tests**

`app/Services/AI/Tools/`:

- `ToolRegistry` — single gateway: unknown-tool rejection → worker permission check → schema validation → approval policy → handler → structured result. Handlers live in `Concerns/Handles*` traits; registrations in `Concerns/Registers*` traits.
- `ToolDefinition`, `ToolContext` (server-resolved `Tenant`, worker type, correlation id), `ToolResult` (normalized envelope), `ToolPermission` (13 permission constants + worker→permission matrix), `ToolRisk` (5 risk classes), `ToolExecutionLogger` (persists to `ai_tool_executions` with tenant-salted HMAC arg hash, allow-listed arg reference, no secrets).
- **40 tools registered** — full list in `TOOL_CATALOG.md`.
- Approval flow: `HIGH_RISK_WRITE`/`PUBLISH` require tenant worker mode `AUTO`, otherwise return `approval_required` + `approval_id`.
- Tests: `tests/Feature/AiToolRegistryTest.php` — **7/7 passing** (permissions, unknown tool, schema validation, tenant isolation, URL scoping, search scoping, schema filtering).

### 2.6 Workers & Governance

- **Active:** `app/Workers/AI/` (24 workers, base class `AiWorker` implementing `App\Contracts\AI\AiWorkerInterface`, writes `AiExecutionLog`). `ProductIntelligenceAiWorker` and `TenantSuccessAiWorker` already route data access **through `ToolRegistry`**.
- Additional worker set: `app/Services/AI/Workers/` (SEO/SMO/Content/Analytics/Growth/…).
- Governance: `Workforce/WorkerSettingsService` (AUTO / APPROVAL_REQUIRED / HUMAN_ONLY / DISABLED per worker per tenant), `Workforce/AiGovernanceService` (opt-in, confidence, quiet hours, idempotency-key dedupe, daily frequency cap, cooldown → allow/approval/suppress), `Workforce/WhatsAppSender` (single tenant-scoped egress with retry/backoff).
- Event registry: `config/ai-workforce.php` maps event types → worker/capabilities (single source of trigger policy).

### 2.7 AI Provider Integration — **fragmented (main Phase 2 gap)**

| Component | Mechanism | Limitation |
|---|---|---|
| `app/Services/AiEngineService.php` | `orhanerday/open-ai` package, OpenAI only, per-tenant token quota (`AiUsage`) | No tool calling, no streaming; call path still package-based (quota reused; adapter-backed rewrite deferred) |
| `app/Workers/AI/{Content,CustomerSuccess,Seo,Smo}Worker` | ✅ **M2 RESOLVED** — all four delegate `callAiProvider()` to `AiProviderManager::attempt()`; duplicated raw HTTP/`generateText()`/`getApiKey()` removed; also fixed wrong config key (`services.openai.api_key` → `services.openai.key`) | Provider payloads live only in `app/Services/AI/Providers/OpenAiProvider.php`; timeouts/retries/usage normalization via manager |
| `app/Services/AI/AIOrchestrator::selectProvider()` | Returns `['provider','model']` from a provider map | Selection only; performs no calls |
| `.env.example` | `OPENAI_API_KEY`, `ANTHROPIC_API_KEY`, `GOOGLE_AI_KEY` | `.env` currently has `OPENAI_API_KEY=` **empty** → generation degrades gracefully (documented in `GROWTHBOOST_GAP_REVIEW.md`) |

**No `AIProviderInterface` exists. No LLM function-calling loop exists** (`tool_calls`/`tool_choice` appear nowhere in `app/`). Tool execution today is *deterministic* — workers call `ToolRegistry` directly with fixed argument builders; the merchant assistant (`AiAssistantController`) uses keyword-based intent classification with **no LLM in the request path**.

### 2.8 Social Sync — mature, reuse-first

- `app/Services/SocialSync/`: `SocialMediaProviderInterface` + `SocialProviderRegistry` (instagram/facebook/tiktok providers), `TokenVault` (token storage + refresh inside 24h window), `InstagramSyncService` (provider-agnostic cursor walk, `$since`, dedupe upsert on `(tenant, platform, platform_post_id)`, `SocialSyncRun` rows), OAuth state stores (CSRF, one-time, TTL), `PlatformPaginator`.
- Webhooks: `MetaSocialWebhookController`, `TikTokSocialWebhookController` — HMAC/app-secret signature verification, tenant resolved server-side from platform account id; `WhatsAppWebhookController` with `X-Hub-Signature-256`.
- Import: `app/Services/SocialImport/` — `SocialImportService`, `DuplicateDetectionService`, `VideoFrameExtractorService` (ffmpeg capability detection with graceful fallback), SEO enrichment.
- Social→product: `SocialProductExtractionWorker`, `SocialProductPublishWorker`, `SocialProductImport` + `product_social_sources` mapping tables, guarded by tests (`SocialProductExtractionTest`, `SocialToProductConversionTest`, `SocialProductDuplicateDetectionTest`, `SocialProductPublishingTest`).
- Publish path: existing SMO pipeline (`publish_social_post` tool description: "via the existing SMO pipeline").
- Docs: `docs/instagram-inbound-sync.md`, `facebook-inbound-sync.md`, `tiktok-inbound-sync.md`, `social-sync-runbook.md`.

### 2.9 Commerce

- Local commerce tables exist (products, orders, carts, cart_items, wishlists) with tenant scoping; `HandlesCommerceTools`/`HandlesProductTools` serve real data.
- Connector layer: `app/Connectors/` (WooCommerce, Shopify, WordPress, Magento, OpenCart, REST, GraphQL, Laravel, Hexacom, Vendora + **two Nazmart connectors**: `app/Connectors/NazmartConnector.php` (v2 API) and `app/Connectors/Commerce/NazmartConnector.php` (v1 API)) behind `App\Contracts\AI\CommerceConnectorInterface` / `BaseCommerceConnector` / `WebsiteConnectorFactory`.
- ⚠ **Duplicate abstraction warning:** `app/Connectors/Commerce/*` (3 files) overlaps `app/Connectors/*`. This must be reconciled before extending (Phase 8), not duplicated again.
- ⚠ GrowthBoost's `NazmartConnector` targets `{$baseUrl}/api/v1/...` with a Bearer key; the local Nazmart codebase exposes its public API under `routes/api.php` with **no `api/v1` prefix found**. The connector contract is **unverified against the local Nazmart code** and may be aspirational.

### 2.10 WhatsApp

- Cloud API webhook (`WHATSAPP_APP_SECRET`/`VERIFY_TOKEN`, signature verified), `WhatsAppSender` egress, `whatsapp-worker` with `send_whatsapp_message` tool, governance gate for proactive sends, `TenantWhatsappSettings`/`TenantWhatsappContact` models.
- Cart/checkout **tables exist** (`carts`, `cart_items`, `orders`), but **no cart/checkout tools registered yet** (Milestone 6/7 work).

### 2.11 Jobs, Events, Observability

- Queues: `ai-high/medium/low/batch` (`config/ai.php`), database driver; jobs in `app/Jobs/AI/`.
- Execution logging: `ai_tool_executions` (per tool call), `ai_execution_logs` (per worker run), `ai_worker_runs`, `ai_job_executions`; `Log::channel('ai')`.
- Admin surfaces: `AiDashboardController` (opportunities, performance, approve/dismiss), `WorkforceController` (`/api/ai/workforce/*` — worker modes, limits, pause/resume, message approve/reject, health), `AiAssistantController` (`/api/ai/assistant/ask|tools`, throttled `ai-assistant` limiter).

### 2.12 Test Baseline (executed during this audit)

| Suite | Result |
|---|---|
| `tests/Feature/AiToolRegistryTest.php` | **7/7 pass** (17 assertions) |
| `tests/Feature/AiTenantIsolationTest.php` | **2/2 pass** |
| `tests/Feature/AiWorkforceOrchestrationTest.php` | **16/19 pass — 3 FAIL (pre-existing)** |

**Failure analysis (pre-existing, not caused by this milestone):** `test_governance_suppresses_duplicate_idempotency_key`, `test_governance_enforces_frequency_cap`, and `test_governance_requires_approval_for_customer_facing_worker_by_default` expect specific reasons/decisions but receive `quiet_hours`/`suppress`, because `AiGovernanceService::evaluate()` checks quiet hours (21:00–08:00) **before** dedupe/frequency/approval, and the app timezone is `Asia/Dhaka` — this audit ran at 22:00 local time. These tests are **time-of-day dependent (flaky)**. Fix (freeze time in tests or reorder evaluation) is deferred to the hardening milestone — **not silently patched here**.

Other suites present: social sync/import/webhook/token-vault tests, WhatsApp webhook test, tenant isolation tests for social import, pod/growth tests. Full-suite run was not completed in this milestone.

---

## 3. Reference Projects — Audit Summary

### 3.1 Nazmart (`nazzmart/`)

- Laravel/PHP 8.3, multi-tenant route files (`tenant.php`, `tenant_api.php`, `tenant_admin.php`), modular domain packages in `core/Modules` (Product, Inventory, CouponManage, Campaign, WebHook, ShippingModule, TaxModule, SupportTicket, Wallet, CommissionManage, …).
- Public storefront API `routes/api.php`: category/product search (`POST /category/{id}`, `GET /search-items`), user register/login/OTP — **consumer-style API; no token-authenticated merchant API under `api/v1` detected**.
- ⚠ GrowthBoost's Nazmart connector assumes `api/v1` + Bearer API key + merchant id — **mismatch unverified and likely**. No direct database writes permitted; an API contract review is required before Milestone 8.

### 3.2 NewMarket / MarketSquare (`NewMarket/`)

- Laravel/PHP 8.2 multi-vendor marketplace (DB `marketsquare`): `Seller`, `Shop`, `SellerProduct`, `Order/OrderDetail/OrderStatusHistory`, earnings/commission models; modules `AI` and `MarketplaceRecommendationEngine` enabled.
- Root `routes/api.php` absent — API surface **not audited**.
- ⚠ Identity as "6amMart" **unconfirmed**. Defer all 6amMart tool planning.

---

## 4. Existing Documentation Reused (not duplicated)

- `docs/AI_WORKFORCE_INVENTORY.md` — worker inventory with statuses, duplicate-worker analysis.
- `docs/AI_WORKFORCE_AUDIT_REPORT.md` — prior enrichment report, production-readiness table.
- `docs/GROWTHBOOST_AI_ARCHITECTURE.md` — tenant model, data flow, dashboard endpoints, worker registration procedure.
- `docs/AI_ORCHESTRATOR.md` — legacy orchestrator contract.
- `docs/*-inbound-sync.md`, `docs/social-sync-runbook.md` — social sync internals.
- `GROWTHBOOST_GAP_REVIEW.md` — launch-day fixes, deployment pitfalls, test-suite warnings.

---

## 5. Audit Verdict

1. GrowthBoost **already has** a controlled tool registry, risk/permission model, execution logging, governance, tenant-scoped tool handlers, and passing tests for the core guarantees. The correct strategy is **adaptation and completion**, not rebuilding.
2. Genuine foundational gaps: (a) **no AI provider abstraction and no LLM tool-calling loop**; (b) provider HTTP duplicated per worker and OpenAI-only despite multi-provider selection; (c) **three orchestrator systems coexisting** — only the active one may be extended; (d) **tool coverage gaps** vs the Phase 3 capability map; (e) **unverified commerce connector contracts** (Nazmart mismatch, 6amMart absent).
3. Nothing in this audit required destructive changes. Code work begins only after `INTEGRATION_GAPS.md` + `PROPOSED_ARCHITECTURE.md` are accepted.


