# SECURITY_MODEL — GrowthBoost AI Platform

**Maintained. Updated 2026-10-09 (Milestone 1).** All claims anchored in inspected code.

## 1. Enforcement point

Single gateway: `ToolRegistry::execute(ToolContext, tool, args)` (`app/Services/AI/Tools/ToolRegistry.php`):

1. Unknown tool → `UNKNOWN_TOOL` (`denied`). 2. Worker permission (`ToolPermission::forWorker`) → `PERMISSION_DENIED` (`denied`). 3. Schema validation via `ToolArgumentValidator` (M3: required + types + enum + min/max + minLength/maxLength + format email/url/uuid + array items + nested objects + unknown-key rejection + global caps 30 args / 20k chars / 500 items / depth 5) → `INVALID_INPUT` (`failed`). 4. Approval policy (`requiresApproval` by `ToolRisk`) → `approval_required` row, handler NOT run. 5. Tenant-scoped handler (`Handles*` traits, `Product::forTenant($ctx->tenant->id)`); handler must return `ToolResult` (enforced — `AIToolInterface` or closure, non-ToolResult → `TOOL_EXECUTION_FAILED`). 6. Exceptions collapse to generic `TOOL_EXECUTION_FAILED`; details to `report($e)` only. 7. Every outcome persisted to `ai_tool_executions`.

The model can only request a registered tool by name with arguments. No registration, class invocation, query, or shell path exists for it.

## 2. Tenant isolation

- `ToolContext` tenant resolved server-side (authenticated event/user), never from AI output or frontend input.
- Handlers scope via `$ctx->tenant->id` (verified in `HandlesProductTools`; `SocialContent::forTenant` ownership check before drafts).
- Ownership validated for products, customers, orders, conversations, social accounts, tasks.
- Queue jobs carry verified tenant; run records tenant-keyed.
- Argument hash HMAC-salted per tenant — no cross-tenant correlation.
- Future marketplace discovery context must be separated from seller tenancy (no tools registered until B9/B10 resolved).
- Verified: `AiTenantIsolationTest` 2/2, `SocialImportTenantIsolationTest` (Milestone 1).

## 3. Permissions & risk

13 permissions in `ToolPermission.php`; 19 worker types in `WORKER_DEFAULTS` (least-privilege; unknown worker → `[]`, deny by default). `schemasForWorker()` exposes only granted tools.

| Risk | Behavior |
|---|---|
| `READ` | automatic |
| `LOW_RISK_WRITE` | automatic (internal drafts/records) |
| `HIGH_RISK_WRITE` | approval unless worker mode AUTO |
| `PUBLISH` | approval unless AUTO |
| `EXTERNAL_COMMUNICATION` | registry `false`; governed by `AiGovernanceService` (see §4). Review item A6 — compensating control, flagged M4. |

Approval-pending → `approval_pending` row + UUID `approval_id`; merchant approves via workforce APIs.

## 4. External-communication governance

`AiGovernanceService::evaluate` gates every AI-initiated message before `WhatsAppSender`, in order: worker enabled, confidence threshold, customer known + `marketing_opt_in`, idempotency-key dedupe, daily cap, cooldown, quiet hours (evaluated LAST among suppressors so deterministic reasons are never masked by the clock — M10/A4), worker mode (non-AUTO → approval_required). Suppressions recorded with reason. Order placement needs explicit customer confirmation except narrow pre-authorized workflows.

## 5. Injection & untrusted content

Captions, imports, messages, descriptions = untrusted data; never override instructions or widen permissions. Current: only `strip_tags` in places — systematic defense is gap B11 (length caps, delimiters, malicious-argument tests; M3+M6).

## 6. Credentials

`TokenVault` encryption; logger allow-lists reference keys + salted HMAC only (never tokens, secrets, bodies); summaries truncated. Webhook HMAC verified (WhatsApp/Meta/TikTok + tests). OAuth state stores per platform (CSRF/PKCE) + ownership checks. Secrets redacted in logs.

## 7. Idempotency

Messages: `ProactiveMessage` key dedupe. Social: upsert on `(tenant,platform,platform_post_id)`. Cart/checkout (M7, gap B12 resolved): `add_to_cart` optional `idempotency_key` → `_idem` replay marker in the cart-item `variants` JSON (retry returns the cart unchanged); `create_checkout` optional `idempotency_key` → `orders.idempotency_key` column with composite unique `(tenant_id, idempotency_key)` (race-safe — a concurrent double-submit loses the insert and returns the existing checkout) plus one-pending-checkout-per-cart reuse; `confirm_checkout` never inserts blindly — it claims `awaiting_confirmation → pending` with a conditional UPDATE inside a transaction, so retried/concurrent confirms return `already_confirmed` and `order_items` is written exactly once. No blind retries of non-idempotent ops.

## 8. Commerce-changing actions (M7)

Two-phase commit, both phases gated: `create_checkout` (LOW_RISK_WRITE) only snapshots prices/availability into a PENDING `orders` row (`awaiting_confirmation`) — it never mutates stock, inserts order items or sends messages. `confirm_checkout` (HIGH_RISK_WRITE) requires ALL of: (a) schema-required `customer_confirmed=true` argument — a model plan, implied consent or a repeated call never substitutes for explicit customer approval; (b) worker-mode approval gate (blocked with `approval_id` unless the tenant set the worker to AUTO); (c) live re-verification of every snapshot line against current product/stock (`STOCK_UNAVAILABLE` leaves the checkout pending); (d) tenant-scoped checkout lookup (`CHECKOUT_NOT_FOUND` cross-tenant — tenant identity always comes from `ToolContext`, never AI arguments). Cart identity resolves from a customer verified INSIDE the tenant (`user_id`/`phone` → `CUSTOMER_NOT_FOUND` for foreign customers). Marketing/sending remains governed separately (`send_whatsapp_message` + `AiGovernanceService`).

## 9. Audit, approvals & replay (M10)

Every registry call is persisted to `ai_tool_executions` (grant/deny/fail/approval-pending) with a tenant-salted HMAC of the arguments plus a whitelist-only reference snapshot — never raw arguments or secrets. M10 made that log inspectable and actionable for the merchant (`ToolExecutionAuditService` + `User\AiToolAuditController` under `/user/ai/tool-executions*`), with three hardening guarantees: (1) **unconditional redaction** — every read passes a recursive scrub (secret-shaped keys → `[redacted]`; `Bearer …`/`sk-…`/JWT-shaped values scrubbed) so even historic or poisoned rows cannot leak credentials, on top of the write-time whitelist; (2) **once-only approvals** — `approve`/`deny` claim the pending row with a conditional UPDATE (`resolution IS NULL`); the loser of any race gets `already_resolved` and nothing executes twice; approval satisfies ONLY the worker-mode gate — permission and schema gates re-run before the handler (a poisoned pending row for a tool the worker may not use is still denied); deny never executes anything; (3) **replay through the full gate** — retry/replay re-runs the call via `ToolRegistry::execute()` (permission → validation → approval → handler) with arguments rebuilt exclusively from the whitelist-only snapshot, so replay cannot smuggle arguments the logger would not have recorded; approval-pending rows cannot be replayed (they must be resolved). All lookups/resolutions are tenant-scoped (foreign uids 404; the resolution claim carries a `tenant_id` guard). Re-executions link back via `replayed_from_id`.
