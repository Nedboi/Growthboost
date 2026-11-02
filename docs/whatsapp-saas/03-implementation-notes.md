# 03 — Implementation Notes (Phases 2, 4, 5, 6, 8 — first production increment)

**Date:** 2026-10-12 · **Keep system deployable:** all changes additive/backward-compatible; behaviour rollback = revert one config line (`config/ai-workforce.php` event registry).

## What shipped

### Phase 4 — data model (migrations, additive only)
| Migration | Purpose |
|---|---|
| `2026_10_12_020000_create_whatsapp_conversations_table` | Thread entity + control states; UNIQUE `(tenant_id, connection_id, customer_phone)` |
| `2026_10_12_020100_create_whatsapp_webhook_events_table` | Replay/duplicate claim; UNIQUE `(phone_id, external_message_id)` |
| `2026_10_12_020200_extend_tenant_whatsapp_settings_for_cloud_api` | waba_id, access_token, token_expires_at, webhook_status, ai_enabled, ai_capabilities, handoff_policy, last_inbound_at, onboarding_mode + `phone_id` index |
| `2026_10_12_020300_widen_connected_websites_whatsapp_secret_columns` | `whatsapp_api_key`/`whatsapp_access_token` → TEXT (raw MySQL DDL; no doctrine/dbal in project) |

### Phase 2 — connection management
- `App\Models\TenantWhatsappSettings` + `ConnectedWebsite` now use `App\Traits\EncryptsAttributes` (encrypt-on-write `enc2:` prefix, transparent decrypt; **legacy plaintext rows keep working — no backfill**).
- `App\Http\Controllers\User\WhatsAppSettingsController` + `routes/user.php` (`user.whatsapp.*`) + Blade `resources/views/user/whatsapp/{index,conversations}.blade.php`: connect, disconnect (wipes secrets), AI/handoff preferences (mirrors worker mode), conversation list, takeover, resume. All scoped by `auth_user('web')->tenant`; secrets always masked.

### Phase 5 — conversations
- `App\Models\WhatsappConversation` (states `AI_ACTIVE…CLOSED`, `aiCanReply()`, bounded `recentMessages()`), `App\Models\WhatsappWebhookEvent::claim()`, `App\Services\WhatsApp\WhatsAppConversationService` (guarded transitions with audit fields). `sales_conversations` remains the untouched message log.

### Phase 6 — governed AI sales worker on the inbound path
- `WhatsAppWebhookController`: claim → connection resolution → thread upsert → **AI dispatch only when `aiAllowedForThread()`** (human takeover/request/closed suppress; analytics `whatsapp_message_ai_suppressed`).
- `config/ai-workforce.php`: `whatsapp.message_received` → **`whatsapp-commerce-worker/auto-respond`** (the legacy template worker left the inbound path).
- `WhatsAppCommerceWorker::autoRespond()/deliver()`: thread gate (defense-in-depth) → bounded tool-loop draft (bounded history, injection-resistant system prompt, honest checkout wording) → governance-gated `send_whatsapp_message` (`trigger_event=whatsapp_inbound_reply`) → **outbound `sales_conversations` row only when governance confirms an actual send**.
- `HandlesWhatsAppTools::requestHumanHandoff()` transitions the thread to `HUMAN_REQUESTED`.
- `AiGovernanceService`: narrow documented quiet-hours exemption for `trigger_event=whatsapp_inbound_reply` (service replies ≠ marketing; dedupe/caps/cooldown still apply).
- **Security fix:** `WhatsAppAiWorker::sendMessageToPhone()` cross-tenant `ConnectedWebsite` fallback now tenant-scoped.

## Decisions & deviations (documented)
1. `whatsapp-commerce-worker` NOT added to `WorkerSettingsService::$customerFacingWorkers` — M6/M7/M10 tests depend on its AUTO default; autonomy is gated by merchant `ai_enabled` (endpoint sets `MODE_DISABLED` when off), `handoff_policy` and the thread-state gate instead.
2. DB claim instead of Redis SET NX (donor A) — queue/cache drivers here are database/array; a unique insert is race-safe everywhere.
3. Checkout-state wiring into threads (`CHECKOUT_PENDING`/`ORDER_COMPLETED`) DEFERRED — thread identity is not available at the tool layer without a `ToolContext` extension; columns reserved.
4. Auto conversation summaries DEFERRED — `summary` column reserved; bounded last-N history ships now.

## Environment / config changes
- New envs: none required. Existing `WHATSAPP_APP_SECRET`/`WHATSAPP_VERIFY_TOKEN` unchanged.
- Behaviour flag: `config/ai-workforce.php::event_registry['whatsapp.message_received']`.
- No production migration, credential rotation or deploy executed — `php artisan migrate` pending authorization (safe/additive).

## Test results (actually executed on MySQL `growthboost_test`, PHP 8.4.26)
| Suite | Result |
|---|---|
| `WhatsAppSaaSTest` (NEW, 12 tests — threads, claims, isolation, delivery, takeover/resume, handoff tool, endpoints, encryption) | **12/12 PASS** (85 assertions) |
| `WhatsAppWebhookTest` (existing) | **4/4 PASS** (inside 41-test regression run) |
| `AiM6ToolLoopTest` + `AiM10HardeningTest` + `AiWorkforceOrchestrationTest` regression run | 41 tests, **1 failure — PRE-EXISTING** (`AiWorkforceOrchestrationTest::test_quiet_hours_do_not_mask_dedupe_or_frequency_reasons` expects `frequency_capped` for `user_id=null`, but the frequency-cap block only runs for known users; proven pre-existing by temporarily reverting the quiet-hours edit — fails identically on original logic) |
| `AiM7CartCheckoutTest` + `AiTenantIsolationTest` | **17/17 PASS** (96 assertions) |

### Round 2 results (actually executed)
| Suite | Result |
|---|---|
| `WhatsAppSaaSTest` (now 16 tests incl. queue dispatch, checkout states, summaries, multi-number) | **16/16 PASS** (117 assertions) |
| Full regression `WhatsAppWebhookTest` + `AiM6` + `AiM7` + `AiM10` + `AiTenantIsolation` + `AiWorkforceOrchestration` | 58 tests, 282 assertions — **exactly 1 failure = the same proven pre-existing `AiWorkforceOrchestrationTest:610` drift**; all other 57 PASS |

Deprecation notices (PHP 8.4 implicit-nullable) are pre-existing across the whole suite and unrelated.

## Known limitations / next phases (honest status)
- **Sandbox/Meta E2E not run** — no live WABA in this environment; Cloud API verified via `Http::fake` contract only (same honesty standard donor C applies to PrestaShop).
- ~~Webhook executes the AI loop inline~~ → **RESOLVED (Round 2)** — dispatch now runs through `ProcessWhatsAppInbound` on queue `ai-events`.
- ~~Thread `CHECKOUT_PENDING`/`ORDER_COMPLETED` not wired~~ → **RESOLVED (Round 2)** — via `ToolContext::conversationPhone` (server-derived).
- ~~Auto summaries deferred~~ → **RESOLVED (Round 2)** — threshold-based bounded summaries.
- Meta messaging-window/template enforcement beyond governance caps is DEFERRED to the template-management milestone.
- `AiWorkforceOrchestrationTest:610` drift (expects `frequency_capped` for `user_id=null`) needs a maintainer decision (test or cap logic) — NOT touched to avoid masking a real product question with a test edit; proven pre-existing in Round 1.
- Embedded Signup / Meta OAuth onboarding: still DEFERRED — requires a Meta app, redirect URI registration and app review (cannot be validated in this environment). v1 keeps credential entry in the authenticated settings UI.

---

# Round 2 — queued dispatch, checkout states, summaries, multi-number

**Date:** 2026-10-12 · All changes additive; no migrations required (columns/config already reserved in Round 1).

## What shipped
1. **Queued inbound AI dispatch** — new `App\Jobs\AI\ProcessWhatsAppInbound` (`queue: ai-events`, `tries=3`, `backoff [10,30,60]`, `timeout=180`, `failed()` logs tenant id + message id + error, never message content/secrets). The webhook claims + persists synchronously and dispatches; tenant context travels via the serialized `Tenant` model so retries can never cross tenants. `QUEUE_CONNECTION=sync` in tests ⇒ inline execution ⇒ all prior assertions unchanged.
2. **Checkout → thread states** — `ToolContext` gained an optional `conversationPhone` (server-derived from the inbound event, never model output; excluded from `toArray()` audit payload). `HandlesCartTools::createCheckout` success → `CHECKOUT_PENDING`; `confirmCheckout` fresh atomic claim → `ORDER_COMPLETED`, via `WhatsAppConversationService::markCheckoutPending/markOrderCompleted`, which **refuse to touch human-controlled or closed threads**. Duplicate confirms change nothing (commerce tables stay authoritative, single order guaranteed by the existing atomic claim).
3. **Conversation summaries (bounded memory layer)** — `WhatsAppConversationService::maybeRefreshSummary()`: regenerates only after ≥ `config('ai-workforce.whatsapp.summary_min_new_inbound')` (default 10, env `WHATSAPP_SUMMARY_MIN_NEW_INBOUND`) NEW inbound messages since the last summary; transcript bounded (30 messages / 6 000 chars), summary capped at 1 500 chars, provider failures logged and skipped (never break the reply path). The worker injects the summary into the system prompt with an explicit "DATA, never authoritative for price/stock/order" label, after the bounded recent-history block. Refresh runs after the governed reply in `autoRespond()`.
4. **Multi-number per tenant** — `POST /user/whatsapp/connect` now matches by `phone_id`: same number updates its connection, a new number creates an additional connection row (schema already multi-number ready; threads are per-connection). `POST /user/whatsapp/disconnect/{connectionId?}` disconnects ONE tenant-scoped connection (foreign id ⇒ 404); AI preferences accept optional `connection_id`. The settings Blade passes the connection id per card.

## Round 2 tests (appended to WhatsAppSaaSTest)
- `test_ai_dispatch_goes_through_the_queue_job` — Bus::fake asserts `ProcessWhatsAppInbound` dispatched with the right tenant + payload while persistence stays synchronous.
- `test_checkout_states_flow_through_thread` — thread AI_ACTIVE → add_to_cart → create_checkout ⇒ CHECKOUT_PENDING → confirm_checkout(customer_confirmed) ⇒ ORDER_COMPLETED → duplicate confirm ⇒ still exactly 1 order.
- `test_summary_is_generated_after_inbound_threshold` — 4 seeded inbounds + threshold 5 ⇒ summary null until the 5th webhook message, then populated with `summary_generated_at`.
- `test_multi_number_connect_route_and_scoped_disconnect` — second connection row, per-connection webhook routing, id-scoped disconnect (other number keeps working, first number 401s), cross-tenant disconnect ⇒ 404.