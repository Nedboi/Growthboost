<?php

namespace App\Services\Commerce;

use App\Contracts\CommerceConnectorInterface;
use App\Models\ConnectedWebsite;
use App\Models\Tenant;
use Illuminate\Support\Collection;

class CommerceProvider
{
    protected ?int $tenantId = null;

    protected array $cache = [];

    public function __construct(
        protected readonly CommerceConnectorInterface $connector
    ) {}

    public static function forTenant(Tenant $tenant): self
    {
        $website = ConnectedWebsite::where('tenant_id', $tenant->id)
            ->where('status', 'connected')
            ->first();

        if ($website) {
            $connector = app(\App\Connectors\WebsiteConnectorFactory::class)->create($website);
            $provider = new self($connector);
        } else {
            $provider = new self(new \App\Connectors\WooCommerceConnector);
        }

        $provider->tenantId = $tenant->id;

        return $provider;
    }

    public function withTenant(int $tenantId): self
    {
        $this->tenantId = $tenantId;

        return $this;
    }

    public function withCredentials(array $credentials): self
    {
        $this->connector->connect(json_encode($credentials));

        return $this;
    }

    public function setConnector(CommerceConnectorInterface $connector): self
    {
        $this->connector = $connector;

        return $this;
    }

    public function getProducts(array $filters = []): Collection
    {
        $cacheKey = 'products_'.md5(serialize($filters));

        if (isset($this->cache[$cacheKey])) {
            return collect($this->cache[$cacheKey]);
        }

        if ($this->tenantId) {
            $filters['tenant_id'] = $this->tenantId;
        }

        $products = $this->connector->getProducts($filters);
        $this->cache[$cacheKey] = $products;

        return collect($products);
    }

    public function getProduct(int $productId): ?array
    {
        $cacheKey = "product_{$productId}";

        if (isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }

        $products = $this->getProducts(['search' => $productId]);
        $product = $products->first(fn ($p) => isset($p['id']) && $p['id'] == $productId);

        $this->cache[$cacheKey] = $product;

        return $product;
    }

    public function getOrders(array $filters = []): Collection
    {
        $cacheKey = 'orders_'.md5(serialize($filters));

        if (isset($this->cache[$cacheKey])) {
            return collect($this->cache[$cacheKey]);
        }

        if ($this->tenantId) {
            $filters['tenant_id'] = $this->tenantId;
        }

        $orders = $this->connector->getOrders($filters);
        $this->cache[$cacheKey] = $orders;

        return collect($orders);
    }

    public function getOrder(int $orderId): ?array
    {
        return $this->getOrders(['id' => $orderId])->first();
    }

    public function getCustomers(array $filters = []): Collection
    {
        $cacheKey = 'customers_'.md5(serialize($filters));

        if (isset($this->cache[$cacheKey])) {
            return collect($this->cache[$cacheKey]);
        }

        if ($this->tenantId) {
            $filters['tenant_id'] = $this->tenantId;
        }

        $customers = $this->connector->getCustomers($filters);
        $this->cache[$cacheKey] = $customers;

        return collect($customers);
    }

    public function getCustomer(int $customerId): ?array
    {
        $cacheKey = "customer_{$customerId}";

        if (isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }

        $customers = $this->getCustomers(['search' => $customerId]);
        $customer = $customers->first(fn ($c) => isset($c['id']) && $c['id'] == $customerId);

        $this->cache[$cacheKey] = $customer;

        return $customer;
    }

    public function getInventory(string $productId): array
    {
        $cacheKey = "inventory_{$productId}";

        if (isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }

        $inventory = $this->connector->getInventory($productId);
        $this->cache[$cacheKey] = $inventory;

        return $inventory;
    }

    public function searchProducts(string $query, array $filters = []): Collection
    {
        return $this->connector->searchProducts($query, $filters);
    }

    public function getAnalytics(array $period, array $metrics): array
    {
        return $this->connector->getAnalytics($period, $metrics);
    }

    public function getProductUrl(int $productId): string
    {
        return $this->connector->getProductUrl($productId);
    }

    public function createProduct(array $productData): object
    {
        if ($this->tenantId) {
            $productData['tenant_id'] = $this->tenantId;
        }

        return $this->connector->createProduct($productData);
    }

    public function updateProduct(string $productId, array $productData): object
    {
        return $this->connector->updateProduct($productId, $productData);
    }

    public function deleteProduct(string $productId): bool
    {
        return $this->connector->deleteProduct($productId);
    }

    public function testConnection(): array
    {
        return $this->connector->testConnection();
    }

    public function isConnected(): bool
    {
        return $this->connector->isConnected();
    }

    public function getTenantId(): ?int
    {
        return $this->tenantId;
    }

    public function clearCache(): void
    {
        $this->cache = [];
    }

    public function getOrdersCount(int $tenantId): int
    {
        return $this->getOrders(['tenant_id' => $tenantId])->count();
    }

    public function getTotalRevenue(int $tenantId, string $period = 'month'): float
    {
        $orders = $this->getOrders(['tenant_id' => $tenantId, 'period' => $period]);

        return $orders->sum('total_amount');
    }

    public function getTopProducts(int $tenantId, int $limit = 10, string $sort = 'sales'): Collection
    {
        return $this->getProducts(['tenant_id' => $tenantId])
            ->take($limit);
    }

    public function getTopCustomers(int $tenantId, int $limit = 10): Collection
    {
        return $this->getCustomers(['tenant_id' => $tenantId])
            ->take($limit);
    }
}
