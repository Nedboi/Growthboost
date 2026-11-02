# GrowthBoost — Existing AI Capabilities (Milestone 1)

**Purpose:** Map of what already exists and works today, so new work reuses it instead of duplicating it. Companion to `WORKSPACE_AUDIT.md`; statuses are evidence-based (code inspected, tests executed where noted).

Status vocabulary: **WORKING** (code + tests support it) · **PARTIAL** (works with limitations noted) · **PRESENT/UNVERIFIED** (code exists, no test evidence gathered in this milestone).

---

## 1. AI Execution Pipeline (as it exists today)

```
Business event / HTTP request / artisan command
        ↓
App\Services\AI\AiOrchestrator  (dispatchTask / interpretEvent — config/ai-workforce.php registry)
        ↓
Worker selection (resolveWorkerForTask) + worker mode gate (WorkerSettingsService)
        ↓
Worker (app/Workers/AI/* extends AiWorker → AiWorkerInterface)
        ↓
ToolRegistry::execute(ToolContext, tool, args)   ← permission → schema → approval → handler
        ↓
Tenant-scoped handler (Concerns/Handles* traits) → Eloquent / existing services
        ↓
ToolResult envelope → worker logic → response / queued action
        ↓
ToolExecutionLogger → ai_tool_executions  +  AiWorker base → ai_execution_logs
```

**What is NOT in this pipeline today:** an LLM choosing tools via function-calling. Workers invoke tools programmatically with deterministic argument builders. `AiAssistantController::ask()` classifies intent by keyword matching, then dispatches one task — no model loop, no token budgeting, no multi-step reasoning. This is the core Phase 1/6 gap.

---

## 2. Component Inventory vs Requested Names

| Requested component | Existing equivalent | Location | Status |
|---|---|---|---|
| AIOrchestrator | `AiOrchestrator` (active) + legacy `AIOrchestrator` | `app/Services/AI/AIOrchestrator.php`, `app/AI/Orchestrator/` | WORKING (active); legacy preserved |
| AIWorkerInterface | `AiWorkerInterface` + `WorkerInterface` (legacy) | `app/Contracts/AI/AiWorkerInterface.php`, `app/AI/Contracts/` | WORKING |
| ToolRegistry | `ToolRegistry` | `app/Services/AI/Tools/ToolRegistry.php` | WORKING (7/7 tests) |
| ToolDefinition | `ToolDefinition` | `app/Services/AI/Tools/ToolDefinition.php` | WORKING |
| ToolExecutionContext | `ToolContext` (tenant, worker, user, correlation id, SLE event) | `app/Services/AI/Tools/ToolContext.php` | WORKING |
| ToolArgumentValidator | inline `ToolRegistry::validate()` (required fields + type coercion) | `ToolRegistry` ~lines 187–215 | PARTIAL — no enum/length/nested validation; extractable in Phase 3 |
| ToolPermissionService | `ToolPermission` (constants + `WORKER_DEFAULTS` matrix) + registry check | `ToolPermission.php`, `ToolRegistry::execute()` | WORKING |
| ToolExecutionService | `ToolRegistry::execute()` itself | `ToolRegistry.php` | WORKING |
| ToolResult | `ToolResult` (success/error/approvalRequired envelope) | `ToolResult.php` | WORKING |
| ToolArgumentValidator | ✅ **EXISTS (M3)** — extracted from `ToolRegistry::validate()`: enum, min/max, minLength/maxLength, format (email/url/uuid), array items, nested objects, unknown-key rejection, global caps | `app/Services/AI/Tools/ToolArgumentValidator.php` | WORKING (15/15 tests) |
| AIToolInterface | ✅ **EXISTS (M3)** — `App\Contracts\AI\AIToolInterface`; `ToolDefinition` accepts interface or closure, enforces `ToolResult` return | `app/Contracts/AI/AIToolInterface.php`, `ToolDefinition::handle()` | WORKING |
| AIToolInterface (was: implicit callables) | implicit — handler callables typed `fn(ToolContext, array): ToolResult` in `ToolDefinition` | `ToolDefinition.php` | SUPERSEDED by `AIToolInterface` row above (M3) |
| AIProviderInterface | ✅ **EXISTS (M2)** — `App\Contracts\AI\AIProviderInterface` + `AiProviderRequest`/`AiProviderResponse`; adapters `OpenAiProvider`, `FakeAiProvider`; manager `App\Services\AI\Providers\AiProviderManager` | `app/Contracts/AI/`, `app/Services/AI/Providers/`, `config/ai-providers.php` | WORKING (mocked-tested; live OpenAI unverified — no key) |
| AIExecutionLogger | `ToolExecutionLogger` (per call) + `AiWorker` → `AiExecutionLog` (per run) | `app/Services/AI/Tools/ToolExecutionLogger.php` | WORKING |

---

## 3. Registered Tools (40)

Registered in `ToolRegistry::boot()` via `Concerns/Registers*` traits. Full schemas: `TOOL_CATALOG.md`.

| Category | Tools |
|---|---|
| Product (10) | `get_product`, `search_products`, `get_product_url`, `get_product_inventory`, `get_product_categories`, `get_product_variants`, `get_low_stock_products`, `create_product_draft`, `update_product`, `update_product_seo` |
| Commerce (5) | `get_store`, `get_store_url`, `get_orders`, `get_order`, `get_sales_summary` |
| Customer (5) | `search_customers`, `get_customer`, `get_customer_orders`, `get_customer_preferences`, `update_customer_insights` |
| Recommendations (5) | `get_cross_sell_products`, `get_upsell_products`, `get_related_products`, `get_customer_recommendations`, `create_recommendation_opportunity` |
| Social (6) | `get_connected_social_accounts`, `get_social_posts`, `get_social_post`, `get_social_analytics`, `create_social_post_draft`, `publish_social_post` |
| WhatsApp (3) | `get_whatsapp_customer`, `get_whatsapp_messages`, `send_whatsapp_message` |
| Analytics (4) | `get_sales_analytics`, `get_product_analytics`, `get_top_products`, `get_customer_analytics` |
| SEO/SMO (7) | `generate_seo_content`, `generate_hashtags`, `generate_meta_description`, `generate_product_keywords`, `generate_product_alt_text`, `optimize_social_content`, `generate_blog_draft` *(all proposal/draft only — applying goes through `update_product_seo`)* |

Security behavior verified by tests: unknown tool → `UNKNOWN_TOOL`; missing/typed args → `INVALID_INPUT`; out-of-permission → `PERMISSION_DENIED`; cross-tenant id → `*_NOT_FOUND`; schemas filtered per worker (`schemasForWorker`).

---

## 4. Workers (active set, `app/Workers/AI/`)

24 workers on the `AiWorker` base (health counters, `AiExecutionLog`, retries/timeout properties). Highlights:

- **Tool-registry-backed:** `ProductIntelligenceAiWorker` (search/get/inventory/draft/SEO tools), `TenantSuccessAiWorker` (assistant insights).
- **Governance-backed sends:** `WhatsAppAiWorker`, `CartRecoveryAiWorker`, `ReengagementAiWorker`, `PriceDropAiWorker`, `BackInStockAiWorker`, `ReferralAiWorker`, `FeedbackRecoveryAiWorker` — egress through `WhatsAppSender` + `AiGovernanceService` (consent, quiet hours, caps, idempotency dedupe).
- **Intelligence:** `CustomerIntelligenceAiWorker` (Customer 360, signals), `RecommendationAiWorker`/`UpsellAiWorker`/`CrossSellAiWorker` (real market-basket via `ProductRelationshipService`), `InventoryAiWorker`, `OwnerInsightAiWorker`, `BusinessOpportunityAiWorker`.
- **Social pipeline:** `SocialContentSyncWorker`, `SocialProductExtractionWorker`, `SocialProductPublishWorker`.
- **Content:** `SeoWorker`, `SmoWorker`, `ContentWorker` — ⚠ these carry the duplicated raw-OpenAI HTTP noted in the audit.
- Settings/modes: `WorkerSettingsService` (AUTO/APPROVAL_REQUIRED/HUMAN_ONLY/DISABLED, limits, pause/resume), API at `/api/ai/workforce/*`.

---

## 5. Social Synchronization (reuse target for Milestone 7)

| Capability | Component | Status |
|---|---|---|
| Provider abstraction | `SocialMediaProviderInterface` + `SocialProviderRegistry` (instagram/facebook/tiktok) | WORKING |
| Encrypted token storage/refresh | `TokenVault` (+ `TokenVaultTest`) | WORKING |
| Sync with dedupe | `InstagramSyncService` (cursor walk, `since`, upsert on `(tenant,platform,platform_post_id)`, `SocialSyncRun`) | WORKING (per-provider tests) |
| OAuth state/CSRF/PKCE | `InstagramOAuthStateStore`, `FacebookOAuthStateStore`, `TikTokOAuthStateStore`, `TikTokPkceStore` | WORKING |
| Inbound webhooks | `MetaSocialWebhookController`, `TikTokSocialWebhookController` (HMAC verify, server-side tenant resolution) + tests | WORKING |
| Import + duplicate detection | `SocialImportService`, `DuplicateDetectionService`, `SocialImportTenantIsolationTest` | WORKING |
| Video frames (ffmpeg optional) | `VideoFrameExtractorService` + graceful fallback tests | WORKING (capability-gated) |
| Social→product mapping | `ProductSocialSource`, `SocialProductImport`, extraction/publishing workers + tests | WORKING |
| Outbound publishing | SMO pipeline via `publish_social_post` tool + `SocialOutboundGuardTest` | WORKING |

---

## 6. Commerce & Orders

- Local tenant-scoped models: `Product` (`forTenant`, `active`, `inStock` scopes); `orders`/`order_items`/`carts`/`cart_items`/`wishlists` tables (guarded migration); served by `HandlesCommerceTools`/`HandlesProductTools` → **WORKING with tests**.
- Connector layer (`WebsiteConnectorFactory`, `CommerceConnectorInterface`, 11+ connectors incl. two Nazmart variants) → **PRESENT/UNVERIFIED**; contract mismatch with local Nazmart noted in audit.

## 7. WhatsApp

- Inbound webhook with `X-Hub-Signature-256` verification (`WhatsAppWebhookTest`), outbound via `WhatsAppSender` (retry/backoff, tenant-scoped), governance gate, `send_whatsapp_message` tool (EXTERNAL_COMMUNICATION risk), settings/contacts models → **WORKING (credential-gated sends fail-safe)**.

---

## 8. Observability & Controls

- Per-call: `ai_tool_executions` (status, error code, duration, tenant-salted args hash, allow-listed args reference, approval ids).
- Per-run: `ai_execution_logs`, `ai_worker_runs`, `ai_job_executions`; `Log::channel('ai')`.
- APIs: `/api/ai-dashboard/*` (opportunities approve/dismiss, performance), `/api/ai/workforce/*` (modes, limits, pause/resume, message approve/reject, health), `/api/ai/assistant/ask|tools` (throttled).
- Token/cost: `AiUsage` per-tenant quota in `AiEngineService`; orchestrator `trackTokenUsage()`/`enforceTenantQuota()`.

---

## 9. Test Evidence (executed 2026-10-09)

- `AiToolRegistryTest` 7/7 pass · `AiTenantIsolationTest` 2/2 pass · `AiWorkforceOrchestrationTest` 16/19 (3 pre-existing time-dependent failures — quiet hours at 22:00 Asia/Dhaka; documented in `WORKSPACE_AUDIT.md` §2.12 and `TEST_PLAN.md`).
- Social/WhatsApp suites exist but were not re-run in this milestone.


