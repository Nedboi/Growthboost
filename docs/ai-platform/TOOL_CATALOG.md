# TOOL_CATALOG — GrowthBoost AI Tool Registry

**Maintained document.** Source of truth: `app/Services/AI/Tools/Concerns/Registers*.php`. Every tool goes through `ToolRegistry::execute()` (permission → schema validation → approval policy → tenant-scoped handler → `ToolResult` → `ai_tool_executions` audit row).

Count: **63 registered tools** (as of 2026-10-11, Milestone 9 — added `generate_meta_description`, `generate_product_keywords`, `generate_product_alt_text`, `optimize_social_content`, `generate_blog_draft`). Permission required / risk class shown exactly as registered.

---

## A. Business & tenant context

| Tool | Status |
|---|---|
| `get_business_context` | ✅ READ_PRODUCT / READ (M4 — `BusinessProfile` + `TenantBrandProfile` + `TenantContactSettings`, field-whitelisted) |
| `get_store` | ✅ READ_PRODUCT / READ |
| `get_store_url` | ✅ READ_PRODUCT / READ |
| `get_connected_channels` | ✅ READ_PRODUCT / READ (M4 — `ConnectedWebsite` column-whitelisted; credentials NEVER serialized) |
| `get_business_policies` | ✅ READ_PRODUCT / READ (M4 — honest `configured=false` empty contract; no policy content model exists) |
| `get_business_faqs` | ✅ READ_PRODUCT / READ (M4 — honest `configured=false` empty contract; no FAQ content model exists) |

## B. Products & inventory

| Tool | Permission / Risk |
|---|---|
| `search_products` | READ_PRODUCT / READ |
| `get_product` | READ_PRODUCT / READ |
| `create_product_draft` | WRITE_PRODUCT / LOW_RISK_WRITE (never published without approval) |
| `update_product_draft` | ⛔ PLANNED (draft table `product_drafts` exists; only `create_product_draft` registered) |
| `get_product_url` | READ_PRODUCT / READ |
| `get_product_inventory` | READ_PRODUCT / READ |
| `get_product_variants` | READ_PRODUCT / READ |
| `get_product_categories` | READ_PRODUCT / READ |
| `get_low_stock_products` | READ_PRODUCT / READ |
| `publish_product` | ⛔ PLANNED (would be PUBLISH risk) |
| `update_product` | WRITE_PRODUCT / **HIGH_RISK_WRITE** (approval unless worker mode AUTO) |
| `update_product_seo` | WRITE_SEO / **HIGH_RISK_WRITE** |

## C. Social media & imported content

| Tool | Permission / Risk |
|---|---|
| `get_connected_social_accounts` | READ_SOCIAL / READ |
| `get_social_posts` | READ_SOCIAL / READ |
| `get_social_post` | READ_SOCIAL / READ |
| `get_imported_social_content` | ✅ READ_SOCIAL / READ (M4 — wraps `SocialContent`, tenant-scoped, captions capped at 500 chars) |
| `sync_social_account` | ✅ READ_SOCIAL / LOW_RISK_WRITE (M4 — queues EXISTING `social-import-worker` event; async, ownership + connection + provider-registry validated) |
| `sync_social_media` | ✅ READ_SOCIAL / LOW_RISK_WRITE (M4 — all tenant connected accounts, same queue path) |
| `get_social_analytics` | READ_ANALYTICS / READ |
| `optimize_social_caption` | ⛔ PLANNED (Milestone 9 — heuristic service exists) |
| `generate_social_hashtags` | registered as **`generate_hashtags`** — WRITE_SOCIAL_DRAFT / READ |
| `create_social_post_draft` | WRITE_SOCIAL_DRAFT / LOW_RISK_WRITE |
| `publish_social_post` | PUBLISH_SOCIAL / **PUBLISH** (approval unless AUTO; goes through existing SMO pipeline) |

## D. Social content → product

| Tool | Status |
|---|---|
| `extract_product_information` | ⛔ PLANNED (Milestone 7 — `SocialProductExtractionWorker` logic exists) |
| `create_product_from_social_draft` | ⛔ PLANNED (preceded by existing `create_product_draft` + `social_content_id`) |
| `get_product_social_sources` | ⛔ PLANNED (`product_social_sources` table exists) |
| `publish_product_to_commerce_channel` | ⛔ PLANNED (Milestone 8 — blocked on connector reconciliation) |

## E. Commerce & orders

| Tool | Permission / Risk |
|---|---|
| `get_sales_summary` | READ_ANALYTICS / READ |
| `get_store_analytics` | ⛔ PLANNED — overlapping `get_sales_analytics` (analytics category) exists; will be an alias or deferred to avoid duplication |
| `get_orders` | READ_ORDER / READ |
| `get_order` | READ_ORDER / READ |
| `get_order_status` | ⛔ PLANNED (Milestone 6) |
| `get_inventory_summary` | ⛔ PLANNED (Milestone 6 — `get_low_stock_products` partially covers) |
| `get_checkout_summary` | MANAGE_CART / READ *(M7 — cart totals w/ live prices, or prepared-checkout snapshot by `checkout_id`)* |
| `get_cart` | MANAGE_CART / READ *(M7)* |
| `add_to_cart` | MANAGE_CART / LOW_RISK_WRITE *(M7 — optional `idempotency_key`; retries never double-add)* |
| `update_cart` | MANAGE_CART / LOW_RISK_WRITE *(M7)* |
| `remove_from_cart` | MANAGE_CART / LOW_RISK_WRITE *(M7)* |
| `create_checkout` | MANAGE_CART / LOW_RISK_WRITE *(M7 — writes PENDING `awaiting_confirmation` snapshot only; commits nothing; idempotency_key + one-pending-per-cart reuse)* |
| `confirm_checkout` | MANAGE_CART / HIGH_RISK_WRITE *(M7 — **requires explicit `customer_confirmed=true`**; live stock re-verification; atomic status claim makes duplicate orders impossible; approval gate honours worker mode)* |

## F. Customer intelligence

| Tool | Permission / Risk |
|---|---|
| `search_customers` | READ_CUSTOMER / READ |
| `get_customer` | READ_CUSTOMER / READ |
| `get_customer_orders` | READ_ORDER / READ |
| `get_customer_purchase_history` | ⛔ PLANNED (`get_customer_orders` + `ProductRelationshipService` cover data; tool alias pending) |
| `get_customer_preferences` | READ_CUSTOMER / READ |
| `get_customer_segments` | ⛔ PLANNED (`AiCustomerSegment` model exists) |

## G. Recommendations — ✅ all registered (backed by real `ProductRelationshipService` logic)

| Tool | Permission / Risk |
|---|---|
| `get_product_recommendations` | registered as **`get_customer_recommendations`** (per-user) — READ_PRODUCT / READ |
| `get_related_products` | READ_PRODUCT / READ |
| `get_upsell_products` | READ_PRODUCT / READ |
| `get_cross_sell_products` | READ_PRODUCT / READ |
| `create_recommendation_opportunity` | READ_ANALYTICS / LOW_RISK_WRITE |

## H. WhatsApp commerce

| Tool | Permission / Risk |
|---|---|
| `get_whatsapp_conversation` / `get_conversation_context` / `get_conversation_messages` | ⛔ PLANNED — current equivalents: `get_whatsapp_customer`, `get_whatsapp_messages` (READ_CUSTOMER / READ) |
| `search_products_for_customer` | ✅ READ_PRODUCT / READ (M6 — ACTIVE+in-stock only, customer-safe projection: no min_stock/cost/stock fields) |
| `get_live_product_details` | ✅ READ_PRODUCT / READ (M6 — tenant-scoped, description capped 500 chars) |
| `get_live_product_inventory` | ✅ READ_PRODUCT / READ (M6 — availability bucket only: in_stock/low_stock/out_of_stock; internal threshold hidden) |
| `get_cart` / `add_to_cart` / `update_cart` / `remove_from_cart` | ⛔ PLANNED (Milestone 7 — `carts`/`cart_items` tables exist) |
| `get_checkout_summary` / `create_checkout` / `confirm_checkout` | ⛔ PLANNED (Milestone 7 — explicit customer confirmation + idempotency required) |
| `send_whatsapp_message` | SEND_WHATSAPP / **EXTERNAL_COMMUNICATION** (governance-gated) |
| `request_human_handoff` | ✅ READ_CUSTOMER / LOW_RISK_WRITE (M6 — records handoff in `sales_conversations`; sends nothing) |

## I. SEO & SMO

| Tool | Permission / Risk |
|---|---|
| `optimize_product_seo` | registered as **`update_product_seo`** (WRITE_SEO / HIGH_RISK_WRITE) + proposal-only **`generate_seo_content`** (WRITE_SEO / READ) |
| `generate_meta_description` | WRITE_SEO / READ *(M9 — deterministic from the product's own description via `SeoOptimizationService`; proposal only)* |
| `generate_product_keywords` | WRITE_SEO / READ *(M9 — `extractKeywords` on product name/description; proposal only)* |
| `generate_product_alt_text` | WRITE_SEO / READ *(M9 — derived from name/category only, never invents visual details; proposal only)* |
| `optimize_social_content` | WRITE_SOCIAL_DRAFT / READ *(M9 — platform character budget + HTML strip + hashtags from merchant text; never publishes)* |
| `generate_blog_draft` | WRITE_SEO / READ *(M9 — LLM via `AiProviderManager`; returns draft content ONLY — never writes to the admin-owned `blogs` table; provider failures normalize to `AI_PROVIDER_UNAVAILABLE`)* |

## J. Marketplace search — ⛔ ALL BLOCKED (B9/B10 in `INTEGRATION_GAPS.md`)

`search_marketplace_products`, `filter_marketplace_products`, `compare_seller_offers`, `verify_seller_inventory`, `get_seller_details`, `get_seller_product_url` — architecture reserved; no verified Nazmart merchant API; 6amMart project not present in workspace.

---

## Risk class semantics (enforced by `ToolRegistry::requiresApproval`)

| Risk | Behavior |
|---|---|
| `READ` | automatic |
| `LOW_RISK_WRITE` | automatic (internal drafts/records only) |
| `HIGH_RISK_WRITE` | approval required unless tenant worker mode = AUTO |
| `PUBLISH` | approval required unless tenant worker mode = AUTO |
| `EXTERNAL_COMMUNICATION` | governed by `AiGovernanceService` (consent, quiet hours, caps, dedupe) + worker mode — **review item A6**: registry-level approval currently returns `false` for this class; governance is the compensating control |

## Maintenance rules

1. Adding a tool = one `register()` call in the correct `Registers*` trait + handler in matching `Handles*` trait + tests. Never register dynamically from DB or AI output.
2. Update this catalog in the same commit as the registration.
3. Unknown tool names are rejected by the registry — no other registration path exists.
