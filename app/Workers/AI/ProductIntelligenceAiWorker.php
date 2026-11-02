<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use Throwable;

/**
 * PRODUCT INTELLIGENCE WORKER (Phase 6.1)
 *
 * Understands the tenant's products, analyzes performance, identifies
 * missing information / inventory opportunities and prepares content
 * optimization proposals. All data access goes through ToolRegistry tools
 * with product-intelligence permissions (READ_PRODUCT, READ_ANALYTICS,
 * WRITE_PRODUCT for draft creation only).
 */
class ProductIntelligenceAiWorker extends AiWorker
{
    protected string $name = 'Product Intelligence Worker';

    protected string $type = 'product-intelligence-worker';

    public function __construct(protected ToolRegistry $registry) {}

    protected function execute(AiEvent $event): mixed
    {
        $tenant = $event->tenant;
        $action = $event->payload['action'] ?? ($event->payload['task_type'] ?? 'intelligence_scan');

        return match ($action) {
            'content_optimize' => $this->optimizeContent($tenant, $event),
            'gap_analysis' => $this->gapAnalysis($tenant, $event),
            'verify_inventory' => $this->verifyInventory($tenant, $event),
            'prepare_draft' => $this->prepareDraft($tenant, $event),
            'intelligence_scan' => $this->intelligenceScan($tenant, $event),
            default => $this->intelligenceScan($tenant, $event),
        };
    }

    /**
     * Verify a product's authoritative stock level and variant matrix
     * through the registry (get_product + get_product_inventory +
     * get_product_variants). Never invents stock numbers.
     */
    protected function verifyInventory(\App\Models\Tenant $tenant, AiEvent $event): array
    {
        $productId = (int) ($event->payload['product_id'] ?? 0);

        if ($productId <= 0) {
            return ['status' => 'error', 'message' => 'product_id required'];
        }

        $ctx = new ToolContext($tenant, $this->type, null, $event->correlationId, null);

        $product = $this->registry->execute($ctx, 'get_product', ['product_id' => $productId]);

        if (! ($product['success'] ?? false)) {
            return ['status' => 'error', 'message' => 'Product not found in this store.'];
        }

        $inventory = $this->registry->execute($ctx, 'get_product_inventory', ['product_id' => $productId]);
        $variants = $this->registry->execute($ctx, 'get_product_variants', ['product_id' => $productId]);

        if (! ($inventory['success'] ?? false)) {
            return ['status' => 'error', 'message' => 'Inventory could not be retrieved.'];
        }

        return [
            'status' => 'success',
            'product_id' => $productId,
            'name' => $product['data']['name'] ?? null,
            'inventory' => $inventory['data'] ?? [],
            'variants' => $variants['data']['variants'] ?? [],
        ];
    }

    /**
     * Prepare a reviewable product draft through create_product_draft
     * (LOW_RISK_WRITE). Never published without merchant approval.
     */
    protected function prepareDraft(\App\Models\Tenant $tenant, AiEvent $event): array
    {
        $name = trim((string) ($event->payload['name'] ?? ''));

        if ($name === '') {
            return ['status' => 'error', 'message' => 'name is required'];
        }

        $ctx = new ToolContext($tenant, $this->type, null, $event->correlationId, null);

        $args = ['name' => $name];

        foreach (['description', 'category', 'brand', 'sku', 'currency', 'source'] as $key) {
            if (isset($event->payload[$key]) && $event->payload[$key] !== null) {
                $args[$key] = (string) $event->payload[$key];
            }
        }
        foreach (['price', 'stock'] as $key) {
            if (isset($event->payload[$key]) && $event->payload[$key] !== null) {
                $args[$key] = $event->payload[$key];
            }
        }
        if (isset($event->payload['images']) && is_array($event->payload['images'])) {
            $args['images'] = $event->payload['images'];
        }
        if (! empty($event->payload['social_content_id'])) {
            $args['social_content_id'] = (int) $event->payload['social_content_id'];
        }

        $result = $this->registry->execute($ctx, 'create_product_draft', $args);

        if (! ($result['success'] ?? false)) {
            return [
                'status' => 'error',
                'message' => $result['message'] ?? 'Could not create the product draft.',
                'error_code' => $result['error_code'] ?? null,
            ];
        }

        return [
            'status' => 'success',
            'draft_id' => $result['data']['draft_id'] ?? null,
            'draft_status' => $result['data']['status'] ?? null,
            'missing_fields' => $result['data']['missing_fields'] ?? [],
            'note' => 'Draft only. Merchant review required before publishing.',
        ];
    }

    /**
     * Analyze a product's content completeness and propose optimizations
     * (SEO proposal only — applying is merchant-approved via update_product_seo).
     */
    protected function optimizeContent(\App\Models\Tenant $tenant, AiEvent $event): array
    {
        $productId = (int) ($event->payload['product_id'] ?? 0);

        if ($productId <= 0) {
            return ['status' => 'error', 'message' => 'product_id required'];
        }

        $ctx = new ToolContext($tenant, $this->type, null, $event->correlationId, $event->payload['sle_event'] ?? null);

        $product = $this->registry->execute($ctx, 'get_product', ['product_id' => $productId]);

        if (! ($product['success'] ?? false)) {
            return ['status' => 'error', 'message' => 'Product not found in this store.'];
        }

        $p = $product['data'] ?? [];

        $missing = [];
        foreach (['name', 'description', 'category', 'brand'] as $field) {
            if (empty($p[$field])) {
                $missing[] = $field;
            }
        }

        // SEO proposal (never applied without merchant approval).
        $seo = $this->registry->execute($ctx, 'generate_seo_content', ['product_id' => $productId]);

        return [
            'status' => 'success',
            'product_id' => $productId,
            'missing_fields' => $missing,
            'seo_proposal' => $seo['data']['proposal'] ?? null,
            'note' => 'Proposals only. Merchant approval required to apply changes.',
        ];
    }

    /**
     * Find products with missing information across the catalog.
     */
    protected function gapAnalysis(\App\Models\Tenant $tenant, AiEvent $event): array
    {
        $ctx = new ToolContext($tenant, $this->type, null, $event->correlationId, null);

        $listed = $this->registry->execute($ctx, 'search_products', ['limit' => 50]);
        $lowStock = $this->registry->execute($ctx, 'get_low_stock_products', ['threshold' => 10]);

        $products = $listed['data']['products'] ?? [];
        $gaps = [];

        foreach ($products as $p) {
            $missing = [];
            if (empty($p['category'])) {
                $missing[] = 'category';
            }
            if (empty($p['brand'])) {
                $missing[] = 'brand';
            }

            if ($missing) {
                $gaps[] = ['product_id' => $p['product_id'], 'name' => $p['name'], 'missing' => $missing];
            }
        }

        return [
            'status' => 'success',
            'products_scanned' => count($products),
            'products_with_gaps' => count($gaps),
            'gaps' => array_slice($gaps, 0, 10),
            'low_stock_count' => $lowStock['data']['count'] ?? 0,
        ];
    }

    /**
     * Full scan: top product + sales + inventory snapshot for the assistant.
     */
    protected function intelligenceScan(\App\Models\Tenant $tenant, AiEvent $event): array
    {
        $ctx = new ToolContext($tenant, $this->type, null, $event->correlationId, null);

        $top = $this->registry->execute($ctx, 'get_top_products', ['days' => 30, 'limit' => 5]);
        $lowStock = $this->registry->execute($ctx, 'get_low_stock_products', ['threshold' => 10]);

        return [
            'status' => 'success',
            'top_products' => $top['data']['products'] ?? [],
            'low_stock' => $lowStock['data']['products'] ?? [],
        ];
    }
}
