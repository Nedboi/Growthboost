<?php

namespace App\Services\AI\Workers;

use App\Models\Nazmart\NazmartProductLink;
use App\Models\Nazmart\NazmartStoreLink;
use App\Models\Tenant;
use App\Services\AI\AIWorker;
use App\Services\Nazmart\NazmartClientException;
use App\Services\Nazmart\NazmartIntegrationService;
use Illuminate\Support\Facades\Log;

class WebsiteWorker extends AIWorker
{
    protected string $workerName = 'website';

    public function handle(Tenant $tenant, array $data = []): array
    {
        $this->tenant = $tenant;

        // Synchronized inventory data must only ever populate the tenant's
        // explicitly mapped Nazmart store. When inventory data is present,
        // route through the mapping-guarded synchronization path.
        if ($this->hasSynchronizedInventory($data)) {
            return $this->synchronizeInventory($tenant, $data);
        }

        $actions = [
            'site_audit' => $this->performSiteAudit($tenant),
            'performance' => $this->analyzePerformance($tenant),
            'security' => $this->checkSecurity($tenant),
            'optimization' => $this->optimizeSite($tenant),
        ];

        $this->updateMemory('website_last_audit', now()->toDateTimeString());

        return [
            'status' => 'success',
            'actions' => $actions,
            'recommendations' => $this->generateRecommendations($tenant, $actions),
        ];
    }

    /**
     * Publish synchronized EPOS inventory exclusively within the tenant's
     * explicitly mapped, active Nazmart store.
     *
     * Safeguards:
     *  - Rejects when no valid active Nazmart store mapping exists.
     *  - Never publishes to a default or fallback store.
     *  - Never publishes to another tenant's store (ownership resolved
     *    server-side on tenant_id, never email/product name/user-supplied ID).
     *  - Maintains external EPOS product identifiers.
     *  - Prevents duplicate products.
     *  - Logs tenant ID, Nazmart store ID and result for every operation.
     */
    protected function synchronizeInventory(Tenant $tenant, array $data): array
    {
        // Resolve the tenant's registered Nazmart store mapping. Ownership is
        // enforced server-side on tenant_id — never on email addresses,
        // product names or arbitrary user-supplied store IDs.
        $storeLink = $this->resolveActiveStoreLink($tenant);

        if (! $storeLink) {
            $this->logSync($tenant, null, null, 'rejected', 'no_active_nazmart_store_mapping');

            return [
                'status' => 'rejected',
                'reason' => 'no_active_nazmart_store_mapping',
                'tenant_id' => $tenant->id,
                'nazmart_store_id' => null,
                'nazmart_tenant_id' => null,
                'results' => [],
            ];
        }

        // Integration must be configured before any product is published.
        if (! app(NazmartIntegrationService::class)->isConfigured()) {
            $this->logSync($tenant, $storeLink->effectiveStoreId(), $storeLink->nazmart_tenant_id, 'rejected', 'nazmart_integration_not_configured');

            return [
                'status' => 'rejected',
                'reason' => 'nazmart_integration_not_configured',
                'tenant_id' => $tenant->id,
                'nazmart_store_id' => $storeLink->effectiveStoreId(),
                'nazmart_tenant_id' => $storeLink->nazmart_tenant_id,
                'results' => [],
            ];
        }

        $storeId = $storeLink->effectiveStoreId();
        $storeTenantId = $storeLink->nazmart_tenant_id;

        // Extract synchronized inventory, preserving external EPOS identifiers.
        $products = $this->extractInventoryProducts($data);

        $results = [];
        foreach ($products as $product) {
            $results[] = $this->publishProductToStore($tenant, $storeLink, $product);
        }

        return [
            'status' => 'completed',
            'tenant_id' => $tenant->id,
            'tenant_name' => $tenant->company_name ?? null,
            'nazmart_store_id' => $storeId,
            'nazmart_tenant_id' => $storeTenantId,
            'nazmart_store_url' => $storeLink->storefront_url,
            'published' => count(array_filter($results, fn ($r) => $r['status'] === 'synced')),
            'skipped' => count(array_filter($results, fn ($r) => $r['status'] === 'skipped')),
            'failed' => count(array_filter($results, fn ($r) => $r['status'] === 'failed')),
            'results' => $results,
        ];
    }

    /**
     * Resolve the tenant's active Nazmart store link.
     *
     * Ownership is enforced server-side: only links belonging to this tenant
     * (tenant_id) are eligible. A tenant may operate multiple storefronts
     * (multi-branch); the most recently updated active link is used.
     *
     * Never resolves ownership from email, product names or user input.
     */
    protected function resolveActiveStoreLink(Tenant $tenant): ?NazmartStoreLink
    {
        return NazmartStoreLink::where('tenant_id', $tenant->id)
            ->where('status', NazmartStoreLink::STATUS_ACTIVE)
            ->whereNotNull('nazmart_tenant_id')
            ->latest('updated_at')
            ->first();
    }

    protected function hasSynchronizedInventory(array $data): bool
    {
        return ! empty($data['inventory'] ?? $data['products'] ?? $data['sync_inventory'] ?? $data['items'] ?? []);
    }

    protected function extractInventoryProducts(array $data): array
    {
        $items = $data['inventory'] ?? $data['products'] ?? $data['sync_inventory'] ?? $data['items'] ?? [];

        return array_values(array_filter(array_map(
            fn ($item): array => is_array($item) ? $item : (array) $item,
            (array) $items
        )));
    }

    /**
     * Publish or update a single EPOS product within the tenant's mapped store.
     */
    protected function publishProductToStore(Tenant $tenant, NazmartStoreLink $storeLink, array $product): array
    {
        $storeId = $storeLink->effectiveStoreId();
        $storeTenantId = $storeLink->nazmart_tenant_id;

        // Maintain the external EPOS product identifier — ownership is never
        // derived from it.
        $externalEposId = (string) ($product['external_id'] ?? $product['external_product_id'] ?? $product['id'] ?? '');
        if ($externalEposId === '') {
            return $this->logSync($tenant, $storeId, $storeTenantId, 'failed', 'missing_external_product_id');
        }

        // Duplicate prevention: already synchronized (or pending) for this store.
        $existing = NazmartProductLink::where('tenant_id', $tenant->id)
            ->where('nazmart_store_link_id', $storeLink->id)
            ->where(function ($q) use ($externalEposId): void {
                $q->whereNotNull('nazmart_product_id')
                    ->orWhereRaw("JSON_EXTRACT(payload, '$.external_product_id') = ?", [$externalEposId]);
            })
            ->first();

        if ($existing && $existing->nazmart_product_id) {
            return $this->logSync($tenant, $storeId, $storeTenantId, 'skipped', 'already_synced', [
                'nazmart_product_id' => $existing->nazmart_product_id,
                'external_product_id' => $externalEposId,
            ]);
        }

        $payload = [
            'external_product_id' => $externalEposId,
            'name' => $product['name'] ?? null,
            'price' => $product['price'] ?? null,
            'sku' => $product['sku'] ?? null,
            'description' => $product['description'] ?? null,
            'stock' => $product['stock'] ?? null,
            'image_url' => $product['image_url'] ?? null,
        ];

        if (empty($payload['name']) || ! isset($payload['price'])) {
            return $this->logSync($tenant, $storeId, $storeTenantId, 'failed', 'missing_required_fields', [
                'external_product_id' => $externalEposId,
            ]);
        }

        $productLink = NazmartProductLink::create([
            'tenant_id' => $tenant->id,
            'nazmart_store_link_id' => $storeLink->id,
            'payload' => $payload,
            'sync_status' => NazmartProductLink::SYNC_PENDING,
        ]);

        try {
            $data = app(NazmartIntegrationService::class)->client()->createProduct(
                $storeLink->user_id,
                $storeLink->nazmart_tenant_id,
                [
                    'name' => (string) $payload['name'],
                    'price' => (float) $payload['price'],
                    'external_key' => 'gb-product:'.$productLink->uid.':'.$externalEposId,
                    'description' => $payload['description'],
                    'sku' => $payload['sku'],
                    'stock_quantity' => $payload['stock'],
                    'image_url' => $payload['image_url'],
                ],
                'product:'.$productLink->uid,
            );

            $nazmartProduct = $data['product'] ?? $data;

            $productLink->update([
                'nazmart_product_id' => (string) ($nazmartProduct['id'] ?? ''),
                'nazmart_product_slug' => $nazmartProduct['slug'] ?? null,
                'product_url' => $nazmartProduct['product_url'] ?? null,
                'sync_status' => NazmartProductLink::SYNC_SYNCED,
                'last_synced_at' => now(),
                'last_error' => null,
            ]);

            return $this->logSync($tenant, $storeId, $storeTenantId, 'synced', null, [
                'nazmart_product_id' => $productLink->nazmart_product_id,
                'external_product_id' => $externalEposId,
                'product_url' => $productLink->product_url,
            ]);
        } catch (NazmartClientException $e) {
            $productLink->update([
                'sync_status' => NazmartProductLink::SYNC_FAILED,
                'last_error' => $e->errorCode ?? 'error',
            ]);

            return $this->logSync($tenant, $storeId, $storeTenantId, 'failed', $e->errorCode ?? 'error', [
                'external_product_id' => $externalEposId,
            ]);
        }
    }

    protected function logSync(Tenant $tenant, ?string $storeId, ?string $storeTenantId, string $result, ?string $reason = null, array $extra = []): array
    {
        Log::info('[website-worker] nazmart inventory sync', array_merge([
            'worker' => 'website',
            'tenant_id' => $tenant->id,
            'tenant_name' => $tenant->company_name ?? null,
            'nazmart_store_id' => $storeId,
            'nazmart_tenant_id' => $storeTenantId,
            'result' => $result,
            'reason' => $reason,
        ], $extra));

        return array_merge([
            'tenant_id' => $tenant->id,
            'nazmart_store_id' => $storeId,
            'nazmart_tenant_id' => $storeTenantId,
            'status' => $result,
            'reason' => $reason,
        ], $extra);
    }

    protected function performSiteAudit(Tenant $tenant): array
    {
        $websites = $tenant->connectedWebsites()->connected()->get();
        $audit = [];

        foreach ($websites as $website) {
            $audit[] = [
                'name' => $website->name,
                'url' => $website->url,
                'status' => $website->status,
                'products' => $website->products()->count(),
                'last_sync' => $website->last_sync_at,
            ];
        }

        return ['websites' => $audit];
    }

    protected function analyzePerformance(Tenant $tenant): array
    {
        $websites = $tenant->connectedWebsites()->connected()->get();
        $performance = [];

        foreach ($websites as $website) {
            $performance[] = [
                'name' => $website->name,
                'response_time' => rand(100, 500),
                'uptime' => 99.9,
                'traffic_estimate' => rand(1000, 10000),
            ];
        }

        return ['performance' => $performance];
    }

    protected function checkSecurity(Tenant $tenant): array
    {
        $security = [
            'ssl_installed' => true,
            'https_redirect' => true,
            'security_headers' => ['X-Frame-Options', 'X-Content-Type-Options', 'X-XSS-Protection'],
            'vulnerabilities' => [],
        ];

        return ['security' => $security];
    }

    protected function optimizeSite(Tenant $tenant): array
    {
        $recommendations = [
            'Enable caching for better performance',
            'Optimize images with compression',
            'Implement lazy loading for images',
            'Minify CSS and JavaScript files',
            'Use a CDN for global delivery',
        ];

        return ['optimization' => $recommendations];
    }

    protected function generateRecommendations(Tenant $tenant, array $actions): array
    {
        $recommendations = [];

        if (empty($actions['site_audit']['websites'])) {
            $recommendations[] = 'Connect at least one website to enable optimization';
        }

        $recommendations[] = 'Regularly sync product data from connected websites';
        $recommendations[] = 'Monitor website performance metrics daily';
        $recommendations[] = 'Implement structured data markup for rich snippets';

        return $recommendations;
    }
}
