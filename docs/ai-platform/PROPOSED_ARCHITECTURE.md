# GrowthBoost — Proposed AI Platform Architecture (Milestone 1)

**Status:** Proposal for approval before code work. Built **on top of** existing components — see `WORKSPACE_AUDIT.md`, `EXISTING_CAPABILITIES.md`, `INTEGRATION_GAPS.md`.

---

## 1. Principles (from the mandate, anchored in this codebase)

1. One tool registry — `App\Services\AI\Tools\ToolRegistry` remains the only gateway. The AI never registers tools, nor invokes classes/queries/shell directly.
2. One orchestrator — `App\Services\AI\AiOrchestrator` (active). Legacy `app/AI/` is preserved but never extended.
3. Server-side authority — tenant from authenticated identity/system event (`ToolContext`), never from model output or client input.
4. Laravel-native — no new runtime. Provider adapters live in `app/Services/AI/Providers/`.
5. Model plan ≠ authorization — validation, permissions, and approvals run server-side regardless of what the model proposes.
6. Reuse existing services — social sync, commerce Eloquent models, governance, WhatsApp sender are called, never re-implemented.

---

## 2. Target Execution Flow

```
User or System Event
        ↓
AI Entry Point            existing: AiAssistantController / webhook / config/ai-workforce events
        ↓
AI Orchestrator           AiOrchestrator::dispatchTask() + NEW controlled tool-loop runner
        ↓
Specialized AI Worker     existing workers (AiWorker) — responsibilities/tools declared, no direct DB
        ↓
Tool Registry             ToolRegistry::execute(ToolContext, name, args)   [UNCHANGED GATE]
        ↓
Schema Validation         ToolRegistry::validate() → extracted ToolArgumentValidator (enums/ranges/length)
        ↓
Permission + Tenant       ToolPermission matrix + ToolContext tenant + ownership checks in handlers
        ↓
Tool Handler              Concerns/Handles* handlers → existing Laravel services / Eloquent / connectors
        ↓
Structured Tool Result    ToolResult envelope (unchanged)
        ↓
AI Worker (+ provider)    AIProviderInterface adapters return model reasoning over tool results
        ↓
Response or Approved Action   approval_required flows → existing WorkforceController approve/reject
```

The orchestrator **never executes model-generated code** — only registered tool names with validated arguments, through `ToolRegistry`.

---

## 3. Components — Create vs Adapt (names follow existing conventions)

| Requested | Decision | Design |
|---|---|---|
| `AIOrchestrator` | **ADAPT** existing `App\Services\AI\AiOrchestrator` | Add `runToolLoop()` (bounded steps/tokens/cost) used by assistant-style tasks; `dispatchTask()` unchanged for events |
| `AIWorkerInterface` | **REUSE** `App\Contracts\AI\AiWorkerInterface` | No change |
| `ToolRegistry` | **REUSE + harden** | Call extracted validator; enforce `AIToolInterface`; unchanged public API |
| `AIToolInterface` | **CREATE** `App\Services\AI\Tools\AIToolInterface` | `handle(ToolContext, array): ToolResult`; `ToolDefinition` requires it (or wraps a callable once) |
| `ToolDefinition` | **REUSE** | Add interface enforcement + `timeout` field where applicable |
| `ToolExecutionContext` | **REUSE** `ToolContext` | Unchanged |
| `ToolArgumentValidator` | **CREATE** by extracting from `ToolRegistry::validate()` | JSON-schema subset: required, type, enum, min/max, maxLength, pattern; errors → `INVALID_INPUT` |
| `ToolPermissionService` | **ADAPT** — logic exists across `ToolPermission` + `ToolRegistry::execute()` | Extract only if it reduces duplication; otherwise keep as-is and document |
| `ToolExecutionService` | **REUSE** `ToolRegistry::execute()` | Unchanged |
| `ToolResult` | **REUSE** | Unchanged |
| `AIProviderInterface` | **CREATE** (the one genuinely missing core) | See §4 |
| `AIExecutionLogger` | **REUSE** `ToolExecutionLogger` + `AiExecutionLog` | Unchanged; provider usage rows reuse `AiUsage` |

---

## 4. Provider Abstraction (Milestone 2)

```
app/Services/AI/Providers/
├── AIProviderInterface.php        # complete(array $req): ProviderResponse — messages, tool_calls, usage, finish_reason
├── ProviderRequest.php / ProviderResponse.php / ProviderUsage.php   # provider-neutral DTOs
├── ProviderException.php          # normalized: rate_limit | auth | timeout | transient | invalid_request | server
├── ProviderCapabilities.php       # tools, streaming, structured_output, multimodal flags
├── OpenAiProvider.php             # payload mapping INSIDE adapter
├── AnthropicProvider.php          # only if key configured
└── GoogleProvider.php             # only if key configured
```

- **Config:** `config/ai-providers.php` — `default_provider`, `default_model`, per-task overrides, per-worker model overrides, explicit `fallback` map (capability-checked; **no automatic retry of non-idempotent or externally visible actions after a provider timeout**).
- **Behavior:** timeouts on every call; retry only transient errors (429/5xx/network) with backoff and max attempts; usage tokens recorded to `AiUsage` + orchestrator `trackTokenUsage()`; errors normalized before reaching workers.
- **Migration of gap A1:** `ContentWorker`/`SeoWorker`/`SmoWorker`/`CustomerSuccessWorker` drop their `callAiProvider()` copies in favor of the interface — same behavior, one code path.
- **Mocked by default** in tests; live calls unverified until `OPENAI_API_KEY` is provided (disclosed in `IMPLEMENTATION_STATUS.md`).

---

## 5. Controlled Orchestration (Milestone 6 shape)

1. Entry (authenticated request or trusted event) → context resolution (tenant, worker mode, user) — *exists*.
2. Intent → worker selection — *exists* (`resolveWorkerForTask`, event registry); LLM classification becomes an optional refinement behind the same map.
3. Supply minimum context + only `schemasForWorker()` — *exists*.
4. **NEW loop:** provider completes with `tool_calls` → each call validated/executed via `ToolRegistry` → results appended → repeat until: final answer, `max_tool_calls` (config, e.g. 8), token/cost budget, or timeout. The loop lives in the orchestrator, not in workers.
5. Approval-required results (`approval_required` + `approval_id`) stop the loop and surface through existing workforce approval APIs.
6. Async: long tasks dispatch Laravel jobs (`QUEUE_CONNECTION=database`, `ai-*` queues) and return status — webhooks never block.
7. Audit: every call already persisted by `ToolExecutionLogger`; the loop adds a run correlation id.

---

## 6. Security Model Summary (full detail in `SECURITY_MODEL.md`)

- **Tenant isolation:** `ToolContext` tenant server-side; handlers use `forTenant()` scoping (verified by tests); queue jobs carry verified tenant; future marketplace context explicitly separated from seller tenancy.
- **Permissions:** the 5 existing `ToolRisk` classes match the mandate's 5-level classification; enforcement at execution time via `ToolPermission` + worker modes + `AiGovernanceService`.
- **Untrusted content:** captions/messages/imports are data, never instructions — length caps and delimiters enforced at tool boundaries (B11); no tool output can widen permissions.
- **Credentials:** `TokenVault` for social tokens; secrets never logged (`ToolExecutionLogger` allow-list + HMAC hash); webhook HMAC verified; redaction in exceptions.
- **Idempotency:** message/social dedupe exists; add keys for cart/checkout/order tools (B12) before enabling them.

---

## 7. Tool Rollout by Milestone (aligned to roadmap §15)

| Milestone | Tools / capability |
|---|---|
| 2 | Provider abstraction (no new tools) |
| 3 | Registry hardening: validator, `AIToolInterface`, injection defenses, extended tests |
| 4 | Read-only additions: business context (B4), social read/sync wrapping (B6 read half) |
| 5 | Product Intelligence + Social Media workers wired to hardened registry |
| 6 | WhatsApp Commerce Worker: conversations, product search, live inventory (B7 read half) + tool loop |
| 7 | Cart/checkout tools with explicit confirmation + idempotency (B5, B12) |
| 8 | Commerce-provider integration after connector reconciliation + Nazmart contract verification (A5, B9) |
| 9 | SEO/SMO + analytics workers (2 SEO tools exist; add meta/keywords/alt-text generators) |
| 10 | Observability, hardening, full regression (incl. A4 flaky tests) |

Marketplace tools (B8) remain **blocked** on B9/B10.

---

## 8. Reference-Project Patterns Worth Using

- `SocialProviderRegistry` + interface → same pattern for AI providers and commerce adapters.
- `TokenVault` (encrypted tokens, refresh window) → pattern for any new stored credentials.
- Webhook HMAC + server-side tenant resolution (Meta/TikTok/WhatsApp) → required for any new inbound integration.
- Guarded migrations (`Schema::hasTable`) → pattern for Phase 9 additions.
- **Not adopted:** any direct cross-project database coupling; NewMarket/Nazmart internals are reference-only until contracts are verified.
