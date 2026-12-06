<?php

namespace App\Console\Commands;

use App\Models\Nazmart\NazmartStoreLink;
use App\Models\Tenant;
use App\Services\Nazmart\NazmartClientException;
use App\Services\Nazmart\NazmartIntegrationService;
use Illuminate\Console\Command;

class NazmartMappingAuditCommand extends Command
{
    protected $signature = 'nazmart:mapping-audit
        {--tenant= : Audit a specific tenant ID only}
        {--format=table : Output format (table|json)}';

    protected $description = 'Audit the RetailAI tenant <-> Nazmart store mapping';

    public function handle(): int
    {
        $format = $this->option('format') === 'json' ? 'json' : 'table';
        $service = app(NazmartIntegrationService::class);
        $configured = $service->isConfigured();

        // Best-effort set of Nazmart store IDs reachable through the
        // integration API, keyed by GrowthBoost user ID.
        $accessibleStoresByUser = $configured ? $this->discoverAccessibleStores($service) : [];

        $query = NazmartStoreLink::with(['tenant', 'user'])
            ->leftJoin('nazmart_identity_links', 'nazmart_identity_links.user_id', '=', 'nazmart_store_links.user_id')
            ->addSelect('nazmart_store_links.*', 'nazmart_identity_links.nazmart_user_id as nazmart_user_id');

        if ($tenantId = $this->option('tenant')) {
            $query->where('nazmart_store_links.tenant_id', $tenantId);
        }

        $links = $query->orderBy('nazmart_store_links.tenant_id')
            ->orderByDesc('nazmart_store_links.updated_at')
            ->get();

        $rows = [];
        $byTenant = $links->groupBy('tenant_id');

        $auditedTenantIds = $byTenant->keys()->all();

        // Tenants without any Nazmart store mapping.
        $tenantsWithoutStores = collect();
        if (empty($this->option('tenant'))) {
            $tenantsWithoutStores = Tenant::whereNotIn('id', $auditedTenantIds)->get(['id', 'company_name']);
        }

        foreach ($byTenant as $tenantId => $tenantLinks) {
            $tenant = $tenantLinks->first()->tenant;
            $businessName = $tenant->company_name ?? null;

            foreach ($tenantLinks as $link) {
                $storeId = $link->effectiveStoreId();
                $userId = $link->user_id;
                $accessible = 'not_configured';
                if ($configured) {
                    $accessible = $this->isStoreAccessible($link, $accessibleStoresByUser[$userId] ?? []) ? 'accessible' : 'not_accessible';
                }

                $rows[] = [
                    'tenant_id' => $tenantId,
                    'business_name' => $businessName,
                    'nazmart_user_id' => $link->nazmart_user_id ?? null,
                    'nazmart_tenant_id' => $link->nazmart_tenant_id ?? null,
                    'nazmart_store_id' => $storeId ?: null,
                    'storefront_url' => $link->storefront_url ?? null,
                    'status' => $link->status,
                    'accessible' => $accessible,
                ];
            }
        }

        if ($format === 'json') {
            $this->line(json_encode([
                'generated_at' => now()->toIso8601String(),
                'integration_configured' => $configured,
                'tenants_without_stores' => $tenantsWithoutStores->map(fn ($t) => [
                    'tenant_id' => $t->id,
                    'business_name' => $t->company_name,
                ])->all(),
                'mappings' => $rows,
            ], JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->info('Nazmart Tenant <-> Store Mapping Audit');
        $this->line('Integration configured: '.($configured ? 'yes' : 'no'));
        $this->line('');

        $headers = ['Tenant ID', 'Business Name', 'Nazmart User ID', 'Nazmart Tenant ID', 'Nazmart Store ID', 'Storefront URL', 'Status', 'API Accessible'];
        $this->table($headers, collect($rows)->map(fn ($r) => [
            $r['tenant_id'],
            $r['business_name'],
            $r['nazmart_user_id'] ?? '-',
            $r['nazmart_tenant_id'] ?? '-',
            $r['nazmart_store_id'] ?? '-',
            $r['storefront_url'] ?? '-',
            $r['status'],
            $r['accessible'],
        ])->all());

        $this->newLine();
        $this->alert('Summary');
        $this->line('Total tenant store links: '.count($rows));
        $this->line('Tenants without a Nazmart store: '.$tenantsWithoutStores->count());

        foreach ($tenantsWithoutStores as $tenant) {
            $this->line(sprintf('  - tenant_id=%s business_name=%s (no mapping)', $tenant->id, $tenant->company_name));
        }

        $incomplete = collect($rows)->filter(fn ($r) => $r['status'] !== NazmartStoreLink::STATUS_ACTIVE || blank($r['nazmart_tenant_id']));
        $this->line('Incomplete mappings (not active or missing Nazmart tenant ID): '.$incomplete->count());
        foreach ($incomplete as $r) {
            $this->line(sprintf('  - tenant_id=%s business_name=%s status=%s nazmart_tenant_id=%s', $r['tenant_id'], $r['business_name'], $r['status'], $r['nazmart_tenant_id'] ?? '-'));
        }

        $duplicateStoreIds = collect($rows)->filter(fn ($r) => filled($r['nazmart_store_id']))
            ->groupBy('nazmart_store_id')->filter(fn ($g) => $g->count() > 1);
        if ($duplicateStoreIds->isNotEmpty()) {
            $this->line('Duplicate Nazmart store IDs mapped to more than one tenant:');
            foreach ($duplicateStoreIds as $storeId => $group) {
                $this->line(sprintf('  - nazmart_store_id=%s tenants=%s', $storeId, $group->pluck('tenant_id')->implode(', ')));
            }
        } else {
            $this->line('No duplicate Nazmart store IDs across tenants.');
        }

        $multiStoreTenants = $byTenant->filter(fn ($g) => $g->count() > 1);
        $this->line('Tenants with multiple Nazmart storefronts (multi-branch): '.$multiStoreTenants->count());
        foreach ($multiStoreTenants as $tenantId => $group) {
            $this->line(sprintf('  - tenant_id=%s stores=%s', $tenantId, $group->pluck('nazmart_store_id')->implode(', ')));
        }

        return self::SUCCESS;
    }

    /**
     * Discover Nazmart stores reachable through the integration API, per user.
     *
     * @return array<int, list<string>>
     */
    protected function discoverAccessibleStores(NazmartIntegrationService $service): array
    {
        $byUser = [];
        $client = $service->client();

        NazmartStoreLink::distinct()->pluck('user_id')->each(function ($userId) use ($client, &$byUser): void {
            try {
                $stores = $client->listStores((int) $userId);
                $byUser[$userId] = array_filter(array_map(fn ($store) => (string) ($store['tenant_id'] ?? ''), (array) $stores));
            } catch (NazmartClientException $e) {
                $byUser[$userId] = [];
                \Illuminate\Support\Facades\Log::warning('[nazmart:mapping-audit] listStores failed', [
                    'user_id' => $userId,
                    'error_code' => $e->errorCode,
                ]);
            }
        });

        return $byUser;
    }

    protected function isStoreAccessible(NazmartStoreLink $link, array $accessibleStoreIds): bool
    {
        if (blank($link->nazmart_tenant_id)) {
            return false;
        }

        return in_array((string) $link->nazmart_tenant_id, $accessibleStoreIds, true);
    }
}
