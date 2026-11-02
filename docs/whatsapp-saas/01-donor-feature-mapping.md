# 01 — Donor Feature Mapping (Phase 3)

**Status:** COMPLETE
**Companion docs:** `00-architecture-audit.md` (evidence), `02-data-model-and-migrations.md` (schema)

Each entry: **source (repo + files) → problem it solves → GrowthBoost target component → adaptation required → proving tests.**

> Licensing: donors A and C ship no LICENSE file in these workspace copies and donor B is MIT. Nothing is copied verbatim; every item below is a clean-room reimplementation of a *pattern* inside GrowthBoost conventions.

---

## D1. Claim-based webhook idempotency (replay/duplicate protection)

- **Source:** hisham3323/whatsapp-ai-agent — `app/services/webhook_service.py` (Redis `SET … NX EX 86400`), `app/models/models.py::ProcessedWebhook` (unique `message_id`).
- **Problem:** Meta re-delivers webhooks; the current GrowthBoost check is an unindexed `metadata->message_id` JSON-path `EXISTS` query (driver-dependent, race-prone under concurrent deliveries).
- **GrowthBoost target:** new `whatsapp_webhook_events` table + `WhatsappWebhookEvent::claim()` used first-thing in `WhatsAppWebhookController::receive()`.
- **Adaptation:** DB unique index `(phone_id, external_message_id)` instead of Redis (cache driver is not guaranteed Redis here; a unique insert is race-safe on any driver). Claim *before* any writes; keep the legacy JSON check as a secondary guard for rows created before the migration. Record `tenant_id`, `payload_hash`, `processed_at` for observability. No donor runtime imported.
- **Tests:** `WhatsAppSaaSTest` — duplicate delivery yields 1 webhook-event row, 1 message row, 1 thread; unknown `phone_id` yields 0 rows.

## D2. Persistent conversation session with state (thread entity)

- **Source:** hisham3323/whatsapp-ai-agent — `app/models/models.py::ConversationSession` (`phone_number` unique, `state`, `memory_data` JSON); bibinprathap/whatsapp-chatbot — `src/stages/*.js` + `src/storage.js` (per-phone stage machine incl. abandoned/recovery stage).
- **Problem:** GrowthBoost has a flat per-message log (`sales_conversations`) and **no** representation of who controls the conversation (AI vs human), checkout pending, or closure — handoff and multi-turn memory are impossible to express.
- **GrowthBoost target:** new `whatsapp_conversations` table + `App\Models\WhatsappConversation` + `App\Services\WhatsApp\WhatsAppConversationService`; `sales_conversations` remains the message log (unchanged contract for existing tools/tests).
- **Adaptation:** states per the master prompt: `AI_ACTIVE, HUMAN_REQUESTED, HUMAN_ACTIVE, AI_RESUMED, CHECKOUT_PENDING, ORDER_COMPLETED, CLOSED`. Thread identity = `(tenant_id, tenant_whatsapp_settings_id, external_customer_phone)` unique — tenant **and** connection scoped, never phone-only (donor A's phone-only key collides across tenants). Bounded context: `recentMessages()` returns last N rows for the prompt; `summary` column reserved (auto-summary DEFER). Donor stage numbers are not adopted.
- **Tests:** `WhatsAppSaaSTest` — thread created per inbound message and tenant-scoped; unique constraint across tenants with the same customer phone; states transition only through service methods.

## D3. Human takeover suspends AI; authorized resume re-enables it

- **Source:** alaeddinewannassi/ai-shopping-assistant — `chatbot/backend/src/agent/pending.py` (single chokepoint for consequential operations, independent re-validation, spent-once semantics); GrowthBoost's own `request_human_handoff` tool (logs only today).
- **Problem:** GrowthBoost keeps dispatching AI replies after a handoff request — violating the master rule "when a conversation is under human control, the AI must not continue sending customer-facing replies."
- **GrowthBoost target:**
  1. `WhatsAppWebhookController` — upsert thread, **skip the AI dispatch** when the thread is `HUMAN_REQUESTED|HUMAN_ACTIVE|CLOSED` (message still recorded; analytics event `whatsapp_message_ai_suppressed`).
  2. `HandlesWhatsAppTools::requestHumanHandoff()` — additionally transitions the thread to `HUMAN_REQUESTED` (tenant-scoped lookup by phone).
  3. `WhatsAppCommerceWorker::autoRespond()` — re-checks the thread before drafting (defense in depth; mirrors donor C's "independently re-check" principle).
  4. Merchant endpoints `takeOver` / `resumeAi` — only an authenticated user of the **owning tenant** may transition; transitions are recorded on the thread (`human_user_id`, timestamps) for audit.
- **Adaptation:** donor C gates *mutations*; we gate *AI reply authority* — same chokepoint discipline, different axis. Resume sets `AI_RESUMED` (not `AI_ACTIVE`) so the audit trail shows an explicit human release.
- **Tests:** takeover → next webhook produces **no** `whatsapp-commerce-worker` execution row while the thread still records the message; resume → execution resumes; tenant B user cannot take over tenant A's thread (404).

## D4. Governed inbound auto-respond (LLM draft + governed delivery)

- **Source:** hisham3323/whatsapp-ai-agent — `app/api/webhook.py::process_and_reply` (background reply after ACK) — *structure only*; bibinprathap — sales-intent prompt wording; GrowthBoost `WhatsAppCommerceWorker` + `AiToolLoopService` + `AiGovernanceService` (existing).
- **Problem:** inbound events execute the legacy `whatsapp-worker` template replies that **bypass governance** and contain a cross-tenant `ConnectedWebsite` fallback; the governed tool-loop worker is orphaned (never invoked).
- **GrowthBoost target:** `config/ai-workforce.php` event registry `whatsapp.message_received → whatsapp-commerce-worker / auto-respond`; new `WhatsAppCommerceWorker::autoRespond()`; `WhatsAppAiWorker::sendMessageToPhone()` tenant-scoping fix.
- **Adaptation:**
  - `autoRespond()`: thread gate → bounded tool-loop draft (injection-resistant system prompt: tool output and customer text are *data*, never instructions; never claim an order/payment exists) → explicit `send_whatsapp_message` tool call (governance: consent, caps, dedupe, worker mode) → outbound row in `sales_conversations` **only when the send actually succeeded**; approval-pending/suppressed/failed outcomes are returned honestly and never recorded as delivered.
  - The legacy worker keeps its non-send actions (broadcast/generate) but the inbound path no longer uses it; its unscoped `ConnectedWebsite` fallback is fixed to `$this->tenant`.
  - Quiet-hours policy: inbound *replies* use `trigger_event = whatsapp_inbound_reply`; governance gains a narrow documented exemption for this trigger (service replies inside a customer-initiated conversation are not marketing; dedupe/frequency/cooldown still apply). Existing quiet-hours tests use `product.back_in_stock` and are unaffected.
  - Worker safety defaults: `whatsapp-commerce-worker` was deliberately NOT added to `WorkerSettingsService::$customerFacingWorkers` — several M6/M7/M10 tests rely on its AUTO default for direct execution. Autonomy is instead gated by (a) the merchant `ai_enabled` switch (endpoint sets `MODE_DISABLED` when off), (b) `handoff_policy`, and (c) the thread-state gate. This is a conscious, documented deviation from the customer-facing default convention.
- **Tests:** `WhatsAppSaaSTest` — AI executes for `AI_ACTIVE` thread (execution log + governance ledger `sent` with `Http::fake`); no execution when human-controlled; delivery failure → no delivered row, `delivered=false`; existing quiet-hours tests still pass (different trigger).

## D5. NL-order intent → structured cart operations (prompting pattern)

- **Source:** bibinprathap/whatsapp-chatbot — `src/nlp/openai.js` (function-calling intent classifier, `tool_choice: required`, temperature 0.1, generous fuzzy matching rules), `src/nlp/parser.js` (`buildCart` validation, `shouldAttemptNLParsing` pre-filter, order-summary formatting, next-step prompting).
- **Problem:** customers type orders conversationally ("2 red sneakers and a hoodie"); the agent must translate that into validated cart operations without trusting the model.
- **GrowthBoost target:** worker system prompt in `WhatsAppCommerceWorker` + existing `ToolRegistry` cart tools (`search_products_for_customer → get_product → add_to_cart → get_checkout_summary → create_checkout → confirm_checkout`).
- **Adaptation:** donor B's *code* is not imported (its schema, static menu and premature "ORDER CONFIRMED" wording are rejected). We adapt: (a) resolve items via `search_products_for_customer` before cart writes, (b) quantity/variant validation delegated entirely to schema-validated tools, (c) summary → explicit confirmation wording (matches M7 `confirm_checkout(customer_confirmed=true)`), (d) cheap intent guidance (non-product messages answered concisely without tool calls) — the donor's pre-filter idea. Unmatched/invalid items are reported honestly rather than silently dropped.
- **Tests:** existing `AiM7CartCheckoutTest` (cart mutations, confirmation, idempotent checkout) + `AiM6ToolLoopTest` (bounded loop) remain the proving suite; worker-level flow proven in `WhatsAppSaaSTest` via tool-loop execution.

## D6. Commerce adapter contract & tenant-isolation test methodology

- **Source:** alaeddinewannassi/ai-shopping-assistant — `chatbot/backend/src/adapters/base.py` (typed domain + error vocabulary), `tests/contract/test_adapter_contract.py`, `tests/integration/test_multitenancy.py`, `tenancy-db/tests/test_tenant_isolation.py`; README's honest caveat that Mock success ≠ production.
- **Problem:** GrowthBoost has three connectors (Nazmart/Woo/Shopify) without a shared behavioural contract, and tenant-isolation proof concentrated in AI tests.
- **GrowthBoost target:** no new abstraction (REUSE `CommerceConnector`/`CommerceProvider`); adopt the *methodology*: contract expectations exercised through the existing tools layer + tenant-isolation matrix for the WhatsApp surface.
- **Adaptation:** contract expectations documented and exercised via `search_products`, `get_product_inventory`, `get_cart`, checkout tools; real-Nazmart integration testing is environment-gated (documented limitation — the same honesty donor C applies to its PrestaShop adapter).
- **Tests:** `AiM7CartCheckoutTest` (authoritative stock re-check, out-of-stock refusal, duplicate-confirmation safety), `AiTenantIsolationTest`, new `WhatsAppSaaSTest` cross-tenant cases.

## D7. Explicit confirmation & spent-once semantics for checkout

- **Source:** alaeddinewannassi/ai-shopping-assistant — `src/agent/pending.py` (300 s staleness, cleared-after-confirm, independent re-validation).
- **Problem:** duplicate/"stray yes" confirmations must never create duplicate orders.
- **GrowthBoost target:** already implemented — `create_checkout` (pending snapshot, one-pending-per-cart, `idempotency_key`) and `confirm_checkout` (`customer_confirmed=true`, live stock re-verification, atomic status claim).
- **Adaptation:** none required in v1 (REUSE). The donor independently validates our design. Extending pending-step gating to plain `add_to_cart` is **DEFER** (matrix row 22).
- **Tests:** `AiM7CartCheckoutTest` (existing) — incl. duplicate confirmation and foreign-tenant checkout attempts.

## D8. Instant ACK / background processing (already satisfied)

- **Source:** A `app/api/webhook.py` (returns 200, then `BackgroundTasks`).
- **Problem:** slow AI/API work must not cause Meta webhook timeouts.
- **GrowthBoost target:** existing controller (record + `interpretEvent`, per-worker catch, orchestrator queue fallback) — REUSE.
- **Adaptation:** none; the new thread/claim work is O(1) DB writes inside the same request. Long AI loops stay governed by orchestrator quota → `ProcessAiEvent` queue.
- **Tests:** existing `WhatsAppWebhookTest` (200 responses even when workers fail), queue config stays `sync` only in tests.

---

## Explicitly NOT adopted

| Source | Item | Reason |
|---|---|---|
| B | Baileys / WhatsApp Web transport, QR login, token files | Unofficial transport — prohibited; Meta Cloud API only |
| B | "ORDER CONFIRMED / Order placed successfully" before order creation | Would violate authoritative-order rules |
| B | Static `menu.js` catalog, SQLite schema | GrowthBoost has live tenant products/inventory |
| A | FastAPI/Postgres/Redis runtime, Alembic schema | Second stack — unjustified; Laravel equivalents exist |
| A | Whole-inventory + whole-history prompt injection | Cost/latency/prompt-stuffing; replaced by bounded tool calls + bounded history |
| A | Signature-less webhook | Security regression |
| A/C | Their order tables as commerce source of truth | Commerce stays authoritative in GrowthBoost commerce tables/provider |
| C | Widget-key tenancy, MockAdapter as "production proof" | Weaker tenancy resolution; mocks prove nothing about live commerce |
| C | Promo engine | Not required for first release — DEFER |

---

### Delivery traceability (acceptance item → proving test)

| Master-prompt acceptance item | Test |
|---|---|
| Valid challenge / valid message / invalid signature rejected | `WhatsAppWebhookTest` (existing, passing) |
| Duplicate webhook → no duplicate processing | `WhatsAppSaaSTest::test_duplicate_webhook_is_claimed_once` + existing `WhatsAppWebhookTest` |
| Webhook for account A never routes into tenant B | `WhatsAppSaaSTest` thread/webhook tenant assertions |
| Human takeover suspends AI; authorized resume re-enables | `WhatsAppSaaSTest::test_human_takeover_suspends_ai_replies`, `::test_resume_ai_reallows_replies` |
| AI tools cannot bypass tenant scoping | existing `AiTenantIsolationTest`, `AiM10HardeningTest` |
| Cart mutations persist; checkout needs confirmation; duplicate confirm safe | existing `AiM7CartCheckoutTest` |
| Outbound failure never reported as delivered | `WhatsAppSaaSTest::test_delivery_failure_is_not_reported_as_sent` |
| Credentials encrypted at rest, secrets never logged | `WhatsAppSaaSTest::test_whatsapp_secrets_are_encrypted_at_rest` |
| Merchant cannot touch another tenant's connection/conversations | `WhatsAppSaaSTest::test_conversation_endpoints_are_tenant_scoped` |