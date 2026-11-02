# DATA_OWNERSHIP — GrowthBoost AI Platform

**Maintained. Updated 2026-10-09 (Milestone 1).** Rule: every tenant-owned record has `tenant_id` + index; ownership enforced in app + FK constraints where present. No new tables in M1.

## 1. AI execution records (GrowthBoost-owned, tenant-scoped)

| Table | Owner | Sync direction | Notes |
|---|---|---|---|
| `ai_tool_executions` | tenant | write-only log | hash + allow-listed refs only, no secrets; indexes on `(tenant,status)`, `(tenant,tool)`, `(tenant,created_at)`; migration `2026_09_24` |
| `ai_execution_logs` (+ uid backfill) | tenant | write-only log | per-run log via `AiWorker` |
| `ai_worker_runs`, `ai_job_executions` | tenant | write-only | async run tracking |
| `ai_usage` | tenant | quota ledger | read by `AiEngineService` quota checks |
| `ai_opportunities`, `ai_recommendations`, `ai_customer_insights`, `customer_profiles`, `ai_memory_bank`, `proactive_messages`, `worker_settings` | tenant | internal | memory/insights never cross tenants |

## 2. Social content (tenant-owned mirrors of platform data)

| Table | Owner | Direction | Notes |
|---|---|---|---|
| `social_accounts` | tenant | OAuth-bound | tokens in `TokenVault`, not here |
| `social_contents` | tenant | platform → GrowthBoost (sync) | dedupe unique `(tenant,platform,platform_post_id)`; `sync_status`; `post_type` enum (+carousel M `2026_10_09`) |
| `social_product_imports` | tenant | lifecycle tracker | unique `(tenant, social_content)`; queue/lifecycle only |
| `product_social_sources` | tenant | written once at publish | unique `(tenant,social_media_item_id)`; provenance only — creation stays in publish worker |
| `social_sync_runs` | tenant | run log | cursor/dedupe auditing |

Flow: account → sync (upsert, never duplicate) → merchant selects → extraction → `product_drafts` (tenant-owned, review) → publish worker → `products` (+ `product_social_sources` row + connector IDs). No auto-publish without merchant opt-in.

## 3. Commerce (tenant-owned; external systems authoritative for their side)

Local `products`, `orders`, `order_items`, `carts`, `cart_items`, `wishlists` are tenant-scoped (`forTenant`). Cross-system IDs (`product_social_sources`, connector remote IDs) record what the destination confirmed — a product in one system is never assumed to exist in another. Nazmart/6amMart rows stay authoritative in their systems; GrowthBoost stores only mapping + sync status (contract verification pending B9/B10; no direct cross-DB writes).

## 4. What NOT to store

No DB table per tool (registry is code-defined). No secrets, full prompts, message bodies, or sensitive payloads in logs — hashes + refs only.
