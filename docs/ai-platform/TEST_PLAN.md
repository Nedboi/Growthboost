# TEST_PLAN — GrowthBoost AI Platform

**Maintained. Updated 2026-10-12 (Milestone 10).** Mock external APIs; separate mocked vs live tests. Never disable tests, weaken auth, or swallow errors to fake success.

## 1. Baseline (M1 executed)

- `AiToolRegistryTest` 7/7 pass: unknown-tool reject, invalid args reject, schema enforced, unauthorized denied, consistent error envelope.
- `AiTenantIsolationTest` 2/2 pass: A cannot touch B products/orders/customers; jobs tenant-scoped.
- `AiWorkforceOrchestrationTest` 16/19 at M1: 3 pre-existing time failures (quiet-hours before dedupe at 22:00 Asia/Dhaka, `AiGovernanceService::evaluate`) — **fixed in M10** (A4): `evaluate()` now checks quiet hours LAST; the suite pins the clock via `Carbon::setTestNow(12:00)` and adds explicit quiet-hours + precedence tests → deterministic at any hour.
- Suites present, not re-run in M1: `SocialImportTenantIsolationTest`, `SocialOutboundGuardTest`, `SocialWebhookTest`, `WhatsAppWebhookTest`, `TokenVaultTest`, extraction/publish/duplication tests.

## 2. Per-area plan

- Registry: unknown/invalid/unauthorized cases; schema edges (enums/ranges/length after M3 validator); error-structure consistency; timeout behavior.
- Tenant isolation: products, orders, customers, social accounts, conversations tenant-scoped; queue-job tenant binding; marketplace discovery exposes no unauthorized seller rows.
- Orchestration: worker selection, tool availability (`schemasForWorker`), call-limit/recursion/timeout/cost budgets, provider failure + timeout, approval-required stop, async job status.
- Commerce: search, variant selection, inventory verify, cart mutations, checkout confirm (explicit consent), duplicate-order prevention (idempotency keys, M7), partial-sync reconciliation.
- M7 suite (`AiM7CartCheckoutTest`, 13 tests): registry exposure + risk classes; add/get roundtrip; tenant-scoped customer resolution (user_id/phone/no-id); idempotent add (`_idem` marker); update/remove; insufficient-stock rejection; checkout snapshot without commitment + idempotent prepare (`orders.idempotency_key` + per-cart reuse); mandatory `customer_confirmed` (false and missing both refused); confirm-once idempotency (retry → `already_confirmed`, order/item counts unchanged); live stock re-validation at confirm (checkout stays pending); foreign-tenant confirm denial; worker-mode approval gating (`approval_id` recorded, handler never runs); permission denial without `MANAGE_CART`.
- M9 suite (`AiM9SeoAnalyticsTest`, 13 tests): all 5 group-I tools registered proposal-only (READ risk, WRITE_SEO/WRITE_SOCIAL_DRAFT permission); meta/keywords/alt-text derived from merchant content and tenant-scoped (foreign product → `PRODUCT_NOT_FOUND`); `optimize_social_content` honors platform budget + strips HTML + enum enforcement; `generate_blog_draft` parses JSON, never writes to `blogs`, normalizes provider failure to `AI_PROVIDER_UNAVAILABLE`; worker schema scopes read-only (no publish/checkout/cart exposure); orchestrator routes `business-analytics-worker` + `seo-optimization-worker`; SEO tools denied without `WRITE_SEO`; regex `getSalesSummary`/`getTopProducts` path (ambiguous-column regression).
- M10 suite (`AiM10HardeningTest`, 10 tests): audit reads redact poisoned argument rows (secret-shaped keys, `Bearer`/`sk-`/JWT values) on both `present()` and the paginated list; deny resolves without executing and blocks a later approve (`already_resolved`, row counts unchanged); approve executes the handler exactly once (second attempt 409), links the new row via `replayed_from_id`, and still denies tools the worker lacks permission for; replay re-runs the FULL registry gate (permission-denied origin stays denied) with a fresh `replay:` correlation id and refuses approval-pending rows; tenant isolation on find/approvals/list/wrong-tenant claim (0 rows affected); HTTP surface (`/user/ai/tool-executions*`): unauthenticated 401, redacted list, approvals queue, cross-tenant 404, approve-once-then-409, deny without execution.
- Social: OAuth state validation, unauthorized-account reject, import dedupe (no duplicates on re-sync), missing-info handling, draft creation, publish-permission enforcement.
- Security: injection in captions/messages/imports cannot override instructions or widen permissions; malicious args rejected; unauthorized external send blocked; tokens redacted in logs; webhook signatures verified.

## 3. Mock vs live

Mocked (default): LLM providers, Meta/TikTok/WhatsApp sends, Nazmart/6amMart APIs. Live-gated: LLM calls need `OPENAI_API_KEY`; social publish needs app creds; WhatsApp needs tenant creds; Nazmart contract needs merchant API. Mark every live-dependent test `group live` + skip without creds; document unverified behavior in `IMPLEMENTATION_STATUS.md`.
