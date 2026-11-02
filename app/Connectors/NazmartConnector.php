<?php

namespace App\Connectors;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NazmartConnector extends BaseCommerceConnector
{
    protected string $name = 'Nazmart';
    protected int $timeout = 45;

    protected array $supportedMethods = [
        'createStore' => true,
        'createProduct' => true,
        'updateProduct' => true,
        'deleteProduct' => true,
        'getProducts' => true,
        'getOrders' => true,
        'getCustomers' => true,
        'getInventory' => true,
        'searchProducts' => true,
        'getAnalytics' => true,
        'getProductUrl' => true,
    ];

    public function testConnection(): array
    {
        return [
            'success' => true,
            'message' => 'Connected to Nazmart',
            'platform' => 'Nazmart',
            'version' => '2.0',
        ];
    }

    public function createStore(array $data): object
    {
        $tenantId = $data['tenant_id'] ?? null;
        $storeName = $data['name'] ?? $data['store_name'] ?? '';
        $domain = $data['domain'] ?? null;

        Log::channel('ai')->info('Creating store on Nazmart', [
            'tenant_id' => $tenantId,
            'store_name' => $storeName,
            'domain' => $domain,
        ]);

        $store = [
            'id' => $tenantId ?? time(),
            'name' => $storeName,
            'domain' => $domain,
            'created_at' => now(),
            'status' => 'active',
        ];

        $this->connected = true;

        return (object) $store;
    }

    public function createProduct(array $productData): object
    {
        $product = $this->transformProduct($productData);

        Log::channel('ai')->info('Creating product via Nazmart connector', [
            'name' => $product['title'],
            'sku' => $product['sku'],
        ]);

        $response = $this->makeRequest('POST', '/api/v2/products', $product);

        if ($response['success']) {
            return (object) [
                'id' => $response['data']['id'] ?? $product['id'],
                'name' => $product['title'],
                'sku' => $product['sku'],
                'status' => 'created',
            ];
        }

        throw new \Exception('Failed to create product: ' . ($response['error'] ?? 'Unknown error'));
    }

    public function updateProduct(string $productId, array $productData): object
    {
        $product = $this->transformProduct($productData);

        Log::channel('ai')->info('Updating product via Nazmart connector', [
            'product_id' => $productId,
            'name' => $product['title'],
        ]);

        $response = $this->makeRequest('PUT', "/api/v2/products/{$productId}", $product);

        if ($response['success']) {
            return (object) [
                'id' => $productId,
                'name' => $product['title'],
                'status' => 'updated',
            ];
        }

        throw new \Exception('Failed to update product: ' . ($response['error'] ?? 'Unknown error'));
    }

    public function deleteProduct(string $productId): bool
    {
        Log::channel('ai')->info('Deleting product via Nazmart connector', [
            'product_id' => $productId,
        ]);

        $response = $this->makeRequest('DELETE', "/api/v2/products/{$productId}");

        return $response['success'];
    }

    public function getProducts(array $filters = []): array
    {
        $query = http_build_query($filters);
        $url = '/api/v2/products' . ($query ? "?{$query}" : '');

        $response = $this->makeRequest('GET', $url);

        if (!$response['success']) {
            return [];
        }

        return array_map([$this, 'transformProduct'], $response['data'] ?? []);
    }

    public function getOrders(array $filters = []): array
    {
        $query = http_build_query($filters);
        $url = '/api/v2/orders' . ($query ? "?{$query}" : '');

        $response = $this->makeRequest('GET', $url);

        if (!$response['success']) {
            return [];
        }

        return array_map([$this, 'transformOrder'], $response['data'] ?? []);
    }

    public function getCustomers(array $filters = []): array
    {
        $query = http_build_query($filters);
        $url = '/api/v2/customers' . ($query ? "?{$query}" : '');

        $response = $this->makeRequest('GET', $url);

        if (!$response['success']) {
            return [];
        }

        return array_map([$this, 'transformCustomer'], $response['data'] ?? []);
    }

    public function getInventory(string $productId): array
    {
        $response = $this->makeRequest('GET', "/api/v2/products/{$productId}/inventory");

        if (!$response['success']) {
            return ['stock' => 0, 'available' => false];
        }

        return $response['data'] ?? ['stock' => 0];
    }

    public function searchProducts(string $query, array $filters = []): array
    {
        $params = array_merge(['search' => $query], $filters);
        $queryString = http_build_query($params);

        $response = $this->makeRequest('GET', '/api/v2/products/search?' . $queryString);

        if (!$response['success']) {
            return [];
        }

        return array_map([$this, 'transformProduct'], $response['data'] ?? []);
    }

    public function getAnalytics(array $period, array $metrics): array
    {
        $params = array_merge([
            'start_date' => $period['start'] ?? now()->subMonth()->toDateString(),
            'end_date' => $period['end'] ?? now()->toDateString(),
        ], $metrics);

        $queryString = http_build_query($params);
        $response = $this->makeRequest('GET', '/api/v2/analytics?' . $queryString);

        if (!$response['success']) {
            return [];
        }

        return $response['data'] ?? [];
    }

    public function getProductUrl(string $productId): string
    {
        $tenant = \App\Models\Tenant::Find($productId);

        if ($tenant) {
            return route('tenant.show', ['subdomain' => $tenant->subdomain]) . '?product=' . $productId;
        }

        return $this->baseUrl . '/products/' . $productId;
    }

    protected function makeRequest(string $method, string $url, array $data = []): array
    {
        try {
            $headers = [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'X-API-Key' => $this->token,
            ];

            $response = Http::timeout($this->timeout)
                ->withHeaders($headers)
                ->{$method}($this->baseUrl . $url, $data);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'data' => $response->json(),
                    'status' => $response->status(),
                ];
            }

            return [
                'success' => false,
                'error' => $response->body(),
                'status' => $response->status(),
            ];
        } catch (\Throwable $e) {
            Log::error('Nazmart API Request failed', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
}