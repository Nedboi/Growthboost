# GrowthBoost — Integration Gaps (Milestone 1)

**Purpose:** Honest list of what exists-but-incomplete, what is missing, and what must be deferred. Each gap maps to a milestone. Nothing here is claimed as implemented.

---

## A. EXISTS BUT INCOMPLETE

| # | Gap | Evidence | Impact | Target |
|---|---|---|---|---|
| A1 | ✅ **RESOLVED (M2, 2026-10-09)** — workers now delegate to `AiProviderManager::attempt()`; raw HTTP, `generateText()` and `getApiKey()` copies deleted. Also fixed: old workers read non-existent `services.openai.api_key` (config defines `services.openai.key`) so they *always* failed with "API key not configured" | `app/Workers/AI/{Content,Seo,Smo,CustomerSuccess}Worker::callAiProvider()`; `app/Services/AI/Providers/*`; tests `AiProviderLayerTest` 12/12 | Resolved — Anthropic/Google selection now returns clean "Unknown AI provider" error until adapters land (M8+) | Done |
| A2 | ✅ **RESOLVED (M3, 2026-10-09)** — validation extracted to `ToolArgumentValidator`: enum (numeric-tolerant), minimum/maximum, minLength/maxLength, format (email/url/uuid), array items + maxItems, nested objects with recursive required, unknown-property rejection when schema declares `properties`, global caps (30 args, 20k chars, 500 items, depth 5). No coercion — reject or pass untouched | `app/Services/AI/Tools/ToolArgumentValidator.php`; tests `AiToolValidationTest` | Done |
| A3 | ✅ **RESOLVED (M3, 2026-10-09)** — `App\Contracts\AI\AIToolInterface` added; `ToolDefinition` accepts interface instances or legacy closures and **enforces the `ToolResult` return type** (non-ToolResult → RuntimeException → normalized `TOOL_EXECUTION_FAILED`, never leaked to the model) | `app/Contracts/AI/AIToolInterface.php`, `ToolDefinition::handle()` | Done |
| A4 | ✅ **RESOLVED (M10, 2026-10-12)** — `AiGovernanceService::evaluate()` reordered: quiet hours now run LAST (after dedupe/frequency/cooldown), so deterministic suppression reasons are never masked and the outcome no longer depends on wall-clock time; orchestration tests pin the clock (`Carbon::setTestNow` at 12:00) + 2 explicit quiet-hours/precedence tests added | `app/Services/AI/Workforce/AiGovernanceService.php`; `tests/Feature/AiWorkforceOrchestrationTest.php` (17/17 incl. 2 new A4 tests) | Resolved — governance outcomes deterministic in any timezone/hour | Done |
| A5 | **Duplicate commerce connector abstractions** — `app/Connectors/*` and `app/Connectors/Commerce/*` both define Nazmart/Shopify/WooCommerce connectors with different contracts | Both directories inspected | Extending the wrong one creates a second abstraction (explicitly forbidden) | Milestone 8 (reconcile first) |
| A6 | **`publish_social_post` registered with risk/permission semantics needing review against external-communication rules** | `RegistersSocialTools.php` | Public publishing must default to approval unless merchant opt-in | Milestone 4 review |
| A7 | **Assistant intent classification is keyword-based, no LLM loop** | `AiAssistantController::classify()` | No real tool-calling conversation; single deterministic dispatch only | Milestone 6 |
| A8 | **Token/cost observability split** — `AiUsage` (AiEngineService) vs `trackTokenUsage()` (orchestrator) vs nothing for worker HTTP calls | Three separate paths | Incomplete cost picture once provider abstraction lands | Milestone 2 + 11 |
| A9 | **Legacy orchestrator (`app/AI/`) still coexists** | `docs/AI_WORKFORCE_INVENTORY.md` §2 (documented as retained) | Risk of new code registering with the wrong orchestrator | Ongoing rule: never extend legacy |

---

## B. MISSING (required by roadmap, no existing equivalent)

| # | Missing component | Notes | Target milestone |
|---|---|---|---|
| B1 | ✅ **DONE (M2, 2026-10-09)** — `AIProviderInterface` + `AiProviderRequest/Response` + `OpenAiProvider` (text, multimodal flag, tool-calling, structured output, SSE streaming, usage, timeouts, transient retry, error normalization, capability detection) + `AiProviderManager` (explicit registry, per-worker overrides, capability-checked explicit fallback). Anthropic/Google adapters remain open | `app/Contracts/AI/`, `app/Services/AI/Providers/`, `config/ai-providers.php`, `tests/Feature/AiProviderLayerTest.php` | Done (OpenAI); Anthropic/Google → later |
| B2 | ✅ **DONE (M6, 2026-10-11)** — `AiToolLoopService`: offers only `schemasForWorker()` schemas, executes every proposed call through `ToolRegistry::execute()` (independent permission/schema/approval re-check), unregistered names never dispatched, bounded by max steps (≤10), per-call tokens (≤4000), cumulative token budget, length-capped tool results. Plan ≠ authorization: approval-gated risks still return `approval_required`. Consumed by `WhatsAppCommerceWorker::respond` | `app/Services/AI/AiToolLoopService.php`; tests `AiM6ToolLoopTest` 10/10 | Anthropic/Google adapters remain open; native per-tool provider messages pending adapter upgrade |
| B3 | ✅ **DONE (M3, 2026-10-09)** — `ToolArgumentValidator` extracted and wired into `ToolRegistry::validate()`; see A2 | `app/Services/AI/Tools/ToolArgumentValidator.php` | Done |
| B4 | ✅ **DONE (M4, 2026-10-09)** — `get_business_context` (BusinessProfile + TenantBrandProfile + TenantContactSettings, field-whitelisted), `get_connected_channels` (ConnectedWebsite column-whitelist — api_credentials/WhatsApp tokens never serialized), `get_business_policies` + `get_business_faqs` (honest `configured=false` contracts — **no policy/FAQ content model exists**; table creation deferred per roadmap §13) | `Concerns/RegistersBusinessTools.php`, `Concerns/HandlesBusinessTools.php`, tests `AiBusinessToolsTest` | Done |
| B5 | **Cart/checkout tools**: `get_cart`, `add_to_cart`, `update_cart`, `remove_from_cart`, `create_checkout`, `confirm_checkout`, `get_checkout_summary`, `get_order_status`, `get_inventory_summary` | Tables exist (`carts`, `cart_items`, `orders`); no handlers | **6–7** |
| B6 | 🟡 **READ HALF DONE (M4, 2026-10-09)** — `get_imported_social_content` (SocialContent, tenant-scoped, captions capped 500 chars — B11 partial), `sync_social_account` / `sync_social_media` (queue the EXISTING `social-import-worker` event via `ProcessAiEvent`; ownership/connection/provider-registry validated; async — never inline platform calls). **Write half remaining:** `optimize_social_caption` (M9), `extract_product_information` + `create_product_from_social_draft` + `get_product_social_sources` (M7) | `Concerns/RegistersSocialTools.php`, `Concerns/HandlesSocialTools.php` | 7 (write half) |
| B7 | **Conversation tools**: `get_whatsapp_conversation`, `get_conversation_context`, `get_conversation_messages`, `search_products_for_customer`, `request_human_handoff` | `Conversation`/`Message` models exist; no tools; Instagram CS conversations **deferred** | 6 |
| B8 | **Marketplace tools** (`search_marketplace_products`, `compare_seller_offers`, `verify_seller_inventory`, `get_seller_details`, …) | Depends on B9/B10 | Deferred (see C) |
| B9 | **Verified Nazmart API contract** | Connector assumes `api/v1` + Bearer; local Nazmart exposes consumer API without that prefix | 8 |
| B10 | **6amMart identification + contract** | No 6amMart project in workspace; NewMarket unconfirmed | 8 (blocked) |
| B11 | **Prompt-injection defenses as code** | Untrusted content (captions, messages, imports) must be length-capped, delimiters enforced, and never interpolated into privileged instructions; currently only `strip_tags` in places | 3 + 6 |
| B12 | ✅ **RESOLVED (M7, 2026-10-11)** — idempotency for cart/checkout: `add_to_cart` optional `idempotency_key` (per-cart-item `_idem` replay marker in `variants` JSON); `create_checkout` optional `idempotency_key` persisted in new `orders.idempotency_key` column with composite unique `(tenant_id, idempotency_key)` (race-safe) + one-pending-checkout-per-cart reuse; `confirm_checkout` is an atomic conditional status claim (`awaiting_confirmation` → `pending`) inside a transaction — a retried or concurrent confirm can never create a duplicate order | Migration `2026_10_11_010000_add_idempotency_key_to_orders_table.php`; `HandlesCartTools`; tests `AiM7CartCheckoutTest` 13/13 | Done |

---

## C. EXPLICITLY DEFERRED (per roadmap §15 and audit findings)

| Deferred item | Reason |
|---|---|
| Marketplace negotiation / cross-vendor checkout | No verified marketplace APIs (B9/B10) |
| Advanced recommendation tools beyond existing 5 | Existing `ProductRelationshipService`-backed tools already cover FBT/upsell/cross-sell; further work needs data validation first |
| Automated marketing campaigns | Requires consent/quotas proven at scale; governance exists but campaign-level caps don't |
| Instagram customer-service conversations | Platform permission/eligibility constraints; separate milestone per roadmap |
| Consolidation/removal of legacy `app/AI/` orchestrator | Retained by design (`AI_WORKFORCE_INVENTORY.md`); removal risks breaking legacy jobs — separate refactor |
| Writing directly to Nazmart/6amMart databases | Forbidden unless existing architecture securely requires it (roadmap §11) |
| New tables for tool definitions | Registry is code-defined and explicit; DB tool storage is unnecessary now (roadmap §13) |

---

## D. REUSE / MODIFY / CREATE DECISION SUMMARY

| Component | Decision |
|---|---|
| `ToolRegistry` + `ToolContext`/`ToolDefinition`/`ToolResult`/`ToolPermission`/`ToolRisk`/`ToolExecutionLogger` | **REUSE** (extend validation: A2/A3/B11) |
| `AiOrchestrator` (`app/Services/AI`) + `config/ai-workforce.php` registry | **REUSE** as the single orchestrator (add tool-calling loop beside `dispatchTask`) |
| Legacy `app/AI/` orchestrator | **PRESERVE, never extend** |
| `WorkerSettingsService` + `AiGovernanceService` + `WhatsAppSender` | **REUSE** (approval/governance is the enforcement point) |
| `WorkerSettingsService` worker modes + `ToolRisk` approval policy | **REUSE** |
| Social sync stack (`SocialSync`, `SocialImport`, extraction/publish workers) | **REUSE** — AI tools wrap these services; no parallel integration |
| `Product`/order/cart Eloquent models + tenant scoping | **REUSE** |
| `AiEngineService` quota logic (`AiUsage`) | **REUSE** quota; **REPLACE** call path behind provider abstraction |
| Per-worker `callAiProvider()` copies | **REPLACE** with provider adapters (A1) |
| Connector layer | **REUSE after reconciling** A5; do not add a third abstraction |
| Nazmart connector contract | **VERIFY then MODIFY** (B9) |
| NewMarket/6amMart | **BLOCKED** pending identification (B10) |
| Useful reference patterns: `SocialProviderRegistry` + interface pattern, `TokenVault`, webhook HMAC pattern, guarded migrations | **REUSE as patterns** for provider adapters and commerce adapters |

---

## E. ENVIRONMENT / CREDENTIAL GAPS (affect verification honesty)

- `.env` has `OPENAI_API_KEY=` **empty** → all LLM-backed behavior currently returns graceful fallbacks. Provider abstraction tests must therefore be **mock-based**; live calls unverified.
- No Anthropic/Google keys present either (only `.env.example` placeholders).
- WhatsApp sends require tenant WhatsApp credentials (fail-safe to `failed` state without them, per prior audit).
- ffmpeg absent unless installed (video frames degrade by design).
- Meta/TikTok app credentials and webhook secrets required for live social verification; mock/webhook-signature tests already exist.
