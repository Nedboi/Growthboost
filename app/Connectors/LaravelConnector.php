<?php

namespace App\Connectors;

class LaravelConnector extends BaseCommerceConnector
{
    protected string $name = 'Laravel';

    public function connect(string $credentials): bool
    {
        $data = json_decode($credentials, true);

        if (!$data) {
            return false;
        }

        $this->baseUrl = rtrim($data['api_url'] ?? $data['base_url'], '/');
        $this->token = $data['api_token'] ?? $data['token'];

        return $this->testConnection()['success'];
    }

    public function testConnection(): array
    {
        $response = $this->makeRequest('GET', '/api/products?limit=1');

        if ($response['success']) {
            $this->connected = true;

            return [
                'success' => true,
                'message' => 'Connected to Laravel Commerce',
                'platform' => 'Laravel',
                'version' => $response['data']['version'] ?? 'unknown',
            ];
        }

        return [
            'success' => false,
            'message' => 'Connection failed: ' . ($response['error'] ?? 'Unknown'),
        ];
    }

    public function createStore(array $data): object
    {
        $response = $this->makeRequest('POST', '/api/stores', $data);

        if ($response['success']) {
            return (object) $response['data'];
        }

        throw new \Exception('Failed to create store: ' . ($response['error'] ?? 'Unknown'));
    }

    public function createProduct(array $productData): object
    {
        $response = $this->makeRequest('POST', '/api/products', $productData);

        if ($response['success']) {
            return (object) [
                'id' => $response['data']['id'] ?? null,
                'name' => $productData['name'] ?? $productData['title'] ?? '',
                'status' => 'created',
            ];
        }

        throw new \Exception('Failed to create product: ' . ($response['error'] ?? 'Unknown'));
    }

    public function updateProduct(string $productId, array $productData): object
    {
        $response = $this->makeRequest('PUT', "/api/products/{$productId}", $productData);

        if ($response['success']) {
            return (object) [
                'id' => $productId,
                'status' => 'updated',
            ];
        }

        throw new \Exception('Failed to update product: ' . ($response['error'] ?? 'Unknown'));
    }

    public function deleteProduct(string $productId): bool
    {
        $response = $this->makeRequest('DELETE', "/api/products/{$productId}");
        return $response['success'];
    }

    public function getProducts(array $filters = []): array
    {
        $query = http_build_query($filters);
        $response = $this->makeRequest('GET', '/api/products?' . $query);

        return array_map([$this, 'transformProduct'], $response['data'] ?? []);
    }

    public function getOrders(array $filters = []): array
    {
        $query = http_build_query($filters);
        $response = $this->makeRequest('GET', '/api/orders?' . $query);

        return array_map([$this, 'transformOrder'], $response['data'] ?? []);
    }

    public function getCustomers(array $filters = []): array
    {
        $query = http_build_query($filters);
        $response = $this->makeRequest('GET', '/api/customers?' . $query);

        return array_map([$this, 'transformCustomer'], $response['data'] ?? []);
    }

    public function getInventory(string $productId): array
    {
        $response = $this->makeRequest('GET', "/api/products/{$productId}");

        if ($response['success']) {
            return [
                'stock' => $response['data']['stock'] ?? 0,
                'track_stock' => $response['data']['track_stock'] ?? false,
            ];
        }

        return ['stock' => 0];
    }

    public function searchProducts(string $query, array $filters = []): array
    {
        $filters['search'] = $query;
        return $this->getProducts($filters);
    }

    public function getAnalytics(array $period, array $metrics): array
    {
        $params = array_merge($period, ['metrics' => implode(',', $metrics)]);
        $query = http_build_query($params);

        return $this->makeRequest('GET', '/api/analytics?' . $query)['data'] ?? [];
    }

    public function getProductUrl(string $productId): string
    {
        return $this->baseUrl . "/products/{$productId}";
    }

    protected function makeRequest(string $method, string $url, array $data = []): array
    {
        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        if ($this->token) {
            $headers['Authorization'] = 'Bearer ' . $this->token;
        }

        $response = Http::timeout($this->timeout)
            ->withHeaders($headers)
            ->{$method}($this->baseUrl . $url, $data);

        if ($response->successful()) {
            return [
                'success' => true,
                'data' => $response->json(),
            ];
        }

        return [
            'success' => false,
            'error' => $response->body(),
        ];
    }

    protected function transformProduct(array $product): array
    {
        return [
            'id' => $product['id'],
            'title' => $product['name'] ?? $product['title'] ?? '',
            'sku' => $product['sku'] ?? null,
            'price' => $product['price'] ?? 0,
            'sale_price' => $product['sale_price'] ?? null,
            'currency' => $product['currency'] ?? 'USD',
            'description' => $product['description'] ?? '',
            'images' => $product['images'] ?? [],
            'categories' => $product['categories'] ?? [],
            'tags' => $product['tags'] ?? [],
            'status' => $product['status'] ?? 'active',
        ];
    }
}