# GrowthBoost AI Workforce — Audit, Enrichment & Expansion Report

**Deliverable:** Phase 35 final report
**Scope:** Full audit of existing AI capabilities + enrichment + gap-filling + orchestration + governance + tests

---

## A. EXISTING WORKERS (audit result)

| Worker                                                                                                             | Current Status (before)    | Existing Capabilities                                                                           | Gaps                                                                     | Action Taken                                                                                                                                                        |
| ------------------------------------------------------------------------------------------------------------------ | -------------------------- | ----------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| WhatsApp AI Worker                                                                                                 | PARTIALLY_IMPLEMENTED      | send/generate/converse/search/recommend/broadcast/auto-respond; real Meta Graph API integration | No governance gate; duplicated egress logic; no proactive-message ledger | Extracted shared `WhatsAppSender` (retry/backoff); all new workers route through it                                                                                 |
| Recommendation AI Worker                                                                                           | AGENT_WITHOUT_TOOLS        | 12 action endpoints existed but matchers returned constants (`true`/`false`/`[]`)               | Zero real intelligence                                                   | Rewritten on `ProductRelationshipService`: purchase-history categories, market-basket FBT, trending, price-drop, back-in-stock, post-purchase, new-product matching |
| Upsell AI Worker                                                                                                   | PARTIALLY_IMPLEMENTED      | Price/category heuristics via connector scans                                                   | Not tenant-transaction based; no SLE tracking                            | `upsellFor()` from real data; bundles built from actual co-purchases; SLE tracked                                                                                   |
| Cross Sell AI Worker                                                                                               | PROMPT_ONLY                | Hard-coded pairs (printer/ink, rice/oil…)                                                       | Generic LLM knowledge instead of tenant data                             | Market-basket learning from `order_items`; outcome tracking (`track_outcome`)                                                                                       |
| Inventory AI Worker                                                                                                | SERVICE_WITHOUT_AGENT_LOOP | Threshold alerts; dead-stock check called a stub returning 0                                    | Dead-stock never worked; no velocity/demand analysis                     | Real sales queries; daily scan with stock-out risk, demand shifts (+25%), dead stock; owner alerts                                                                  |
| SEO / SMO / Content / Customer Success / Analytics / Learning / Collaboration / Matching / AI-Optimization Workers | REAL (pre-existing)        | Content generation, campaigns, analytics                                                        | None material                                                            | PRESERVED unchanged                                                                                                                                                 |
| Social Sync / Extraction / Publish Workers                                                                         | REAL_PRODUCTION_WORKER     | Full import pipeline with duplicate detection, merchant review                                  | Video frame extraction required ffmpeg; videos were reference-only       | **RESOLVED** (see Section G)                                                                                                                                        |
| Legacy `app/AI/` system (2nd orchestrator + 17 workers)                                                            | DUPLICATE                  | Domain-event pipeline used by legacy jobs                                                       | Overlaps active system                                                   | Classified DUPLICATE; preserved untouched; canonical workforce = `app/Workers/AI/`                                                                                  |

## B. ENRICHED WORKERS

### Recommendation AI Worker

- **Before:** every matcher returned constants; "collaborative filtering" returned empty arrays.
- **After:** personalized hybrid recommendations blending purchase-history categories → tenant bestsellers → new arrivals.
- **New tools:** ProductRelationshipService (FBT/cross-sell/upsell/personalize), wishlist sale-price join, previously-bought back-in-stock.
- **New events:** `post_purchase_recommendations`, `match_new_product_to_customers`.
- **New actions:** opportunity recording for new-product matches.

### Upsell AI Worker

- **Before:** generic connector scan with category overlap.
- **After:** same-category higher-tier in-stock alternatives ranked by real popularity; bundles from learned co-purchases.
- **New events:** SLE `upsell_opportunities`.

### Cross Sell AI Worker

- **Before:** hard-coded complementary pairs.
- **After:** co-purchase graph per tenant; customer-centric cross-sell; `recommendation_shown/clicked/accepted/rejected/order_created/revenue` outcome tracking into `ai_learning_records`.
- **New events:** `learn_relationships`, `track_outcome`.

### Inventory AI Worker

- **Before:** `getProductSales()` returned 0 (dead-stock detection was non-functional).
- **After:** real velocity (14-day windows), stock-out risk (≤5 days of cover), demand-increase detection, working dead-stock query, owner alerts through the opportunity pipeline.
- **New events:** `daily_inventory_scan`.

### Social Product Extraction Worker

- **Before:** video posts always reference media.
- **After:** when ffmpeg is available, video frames become draft image candidates (`extracted_frames`).

## C. NEW WORKERS (genuine capability gaps — no existing worker could own these)

1. **CustomerIntelligenceAiWorker** — owns Customer 360 (facts/preferences/predictions separated), VIP tiering with tenant-configurable rules, reorder-due/inactive/at-risk cohort detection. _Why new:_ no worker owned persistent customer profiles or lifecycle signals.
2. **ReengagementAiWorker** — reorder nudges ("Your favourite Shrimp Pasta is available today"), win-back, retention check-ins. _Why new:_ distinct lifecycle (daily sweep → cohort → message) vs conversational WhatsApp worker.
3. **BackInStockAiWorker** — availability + size-available alerts; "your usual fit" claims only when profile supports them. _Why new:_ event-driven verification flow different from conversation handling.
4. **PriceDropAiWorker** — verified wishlist price-drop alerts. _Why new:_ requires wishlist ownership verification + price validation.
5. **CartRecoveryAiWorker** — delayed single-attempt recovery. _Why new:_ timer-based lifecycle (configured delay, max attempts).
6. **ReferralAiWorker** — permission-gated referral invitations → codes → attribution. _Why new:_ consent workflow + reward attribution lifecycle.
7. **FeedbackRecoveryAiWorker** — complaint triage, SELL→RECOVER switch, mandatory human escalation. _Why new:_ safety-critical escalation policy unlike any sales worker.
8. **BusinessOpportunityAiWorker** — continuous sweep producing OPPORTUNITY/WHY/ACTION/TARGET/IMPACT/CONFIDENCE records; honest "none found" reporting; weekly objective review without quota manufacturing. _Why new:_ cross-domain scanning responsibility.
9. **OwnerInsightAiWorker** — daily OBSERVED/INFERRED/RECOMMENDED narrative. _Why new:_ reporting voice distinct from alerting.

## D. ORCHESTRATION MAP

```
SLE EVENT (order.completed, product.back_in_stock, cart.abandoned,
           customer.reorder_due, product.price_changed, schedule.daily…)
        ↓
AI ORCHESTRATOR :: interpretEvent()          ← config/ai-workforce.php registry
        ↓
WORKER SELECTION (mode check: AUTO/APPROVAL_REQUIRED/HUMAN_ONLY/DISABLED)
        ↓
WORKERS (each: OBSERVE → UNDERSTAND → DECIDE → ACT → VERIFY → RECORD)
   ├─ Customer Intelligence ──→ ai_customer_profiles ──→ signals
   ├─ Reengagement ─┐
   ├─ Back-in-Stock ├─→ GOVERNANCE GATE ─→ WhatsAppSender ─→ ai_proactive_messages
   ├─ Price Drop    │   (opt-in · quiet hours · caps · dedupe · confidence)
   ├─ Cart Recovery ┘         ↓ sent / suppressed(reason) / approval_pending
   ├─ Referral ──→ referrals table (consent first)
   ├─ Feedback Recovery ──→ human_handoff_required opportunity
   ├─ Opportunity Worker ──→ ai_opportunities (deduped)
   └─ Owner Insight ──→ OBSERVED/INFERRED/RECOMMENDED report
        ↓
OUTCOMES (ai_learning_records, SLE activity logs, ai_worker_runs)
        ↓
REMOTE COMMAND CENTER (/api/ai/workforce/*)
```

## E. TEST RESULTS

**Final verification: `OK (21 tests, 66 assertions)` — all passing.**

Created suites:

- `tests/Feature/SocialVideoFrameExtractionTest.php` — 6 tests ✅ (fallback contract, config-disabled, platform guard, missing URL, frames→draft mapping)
- `tests/Feature/AiWorkforceOrchestrationTest.php` — 15 tests ✅ covering:
    - TEST A back-in-stock E2E (buyer matched → gated message → ledger)
    - TEST B Customer 360 facts-vs-predictions + reorder signal emission
    - TEST C referral consent flow (no code without YES; code+link on explicit approval)
    - TEST D tenant isolation (profiles, products, market-basket leakage both directions)
    - Governance: opt-out suppression, idempotency dedupe, frequency cap, default APPROVAL_REQUIRED, suppression-with-reason ledger
    - Orchestrator mode enforcement (DISABLED skips worker)
    - Opportunity dedupe

Bugs found by the suite and fixed during development:

1. Frame-extraction check order (input validation now precedes ffmpeg detection).
2. `AiEvent` abstract instantiation in orchestrator (`emit`/`retryFailed`/`interpretEvent`) — added concrete `GenericAiEvent`.
3. Missing commerce tables (`orders`, `order_items`, `carts`, `cart_items`, `wishlists`) — guarded migration created.
4. `ProcessAiEvent` fatal trait conflict (`$middleware` redeclared vs Queueable).
5. Referral link never built on approval; AiToolbox operator-precedence bug.
6. ServiceLevelEngine missing `Collection` import (fatal on SLE monitoring).

Remaining issues: none blocking; see production readiness below.

## F. PRODUCTION READINESS

| Component                                   | Status                                                                                                   |
| ------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| Social import pipeline incl. video fallback | **READY** (graceful degradation proven by tests)                                                         |
| Video frame extraction WITH ffmpeg          | **PARTIALLY READY** — code complete; requires ffmpeg installed on host (`FFMPEG_BINARY` env) to activate |
| Customer Intelligence / profiles            | **READY**                                                                                                |
| Governance + ledger + human control API     | **READY**                                                                                                |
| Orchestrator event interpretation           | **READY**                                                                                                |
| Proactive messaging end-to-end              | **READY** pending tenant WhatsApp credentials; sends fail-safe to `failed` state without them            |
| Referral conversion attribution             | **PARTIALLY READY** — link click/conversion endpoints not yet wired to storefront routes                 |
| LLM-enriched message copy                   | **NOT IMPLEMENTED** (templates only, by design for determinism)                                          |

Nothing claimed READY is mocked or stubbed; stubs that existed before
(`getProductSales`, recommendation matchers) were replaced with real
implementations.

## G. FFMPEG GAP RESOLUTION (the original request)

**Problem:** "Extract product images" for video posts required ffmpeg on the
host; videos were stored as reference media with thumbnail selection only.

**Resolution — graceful capability detection with zero pipeline breakage:**

1. `config/social-import.php` — feature flag, binary paths, frame count, size cap, timeout, permitted platforms.
2. `VideoFrameExtractorService` — runtime ffmpeg detection (`ffmpeg -version`), input validation first (platform permit-list, URL validity), then download with size guard, ffprobe duration probe, evenly-sampled JPEG frames stored under `social-imports/tenant-{id}/frames/`, temp cleanup guaranteed.
3. `SocialMediaService::importMedia()` — videos now attempt extraction; on success return `imported` + `frames[]`; otherwise identical previous behaviour (`reference`).
4. `SocialProductExtractionWorker` — extracted frames become draft image candidates for merchant review.
5. `social_contents.extracted_frames` column stores candidates for the review UI.
6. Tests prove: no ffmpeg → reference + reason; disabled → reference; TikTok → reference; missing URL → needs_upload; frames → draft images.

To enable on a host: install ffmpeg, set `FFMPEG_BINARY` if not on PATH.
Without it, behaviour is exactly as before — nothing breaks.

---

## FINAL STATE

GrowthBoost now operates as a coordinated AI workforce:

> "Here is what happened (OwnerInsight/OBSERVED), here is the opportunity
> (OpportunityWorker), here is the recommended action (every worker's
> reason field), I have executed it where authorized (governance modes),
> and here is the result (ledger + learning records + Command Center)."
