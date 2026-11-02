<?php

namespace App\Connectors;

class OpenCartConnector extends BaseCommerceConnector
{
    protected string $name = 'OpenCart';
    protected string $username;
    protected string $password;

    public function connect(string $credentials): bool
    {
        $data = json_decode($credentials, true);

        if (!$data) {
            return false;
        }

        $this->baseUrl = rtrim($data['base_url'], '/');
        $this->username = $data['username'];
        $this->password = $data['password'];

        return $this->testConnection()['success'];
    }

    public function testConnection(): array
    {
        $response = $this->makeRequest('GET', 'extension/extension', [
            'sort' => 'extension',
            'order' => 'ASC',
            'filter' => [['field' => 'extension', 'operator' => 'LIKE', 'value' => 'store']],
        ]);

        if ($response['success']) {
            $this->connected = true;

            return [
                'success' => true,
                'message' => 'Connected to OpenCart',
                'platform' => 'OpenCart',
                'version' => $response['data']['version'] ?? 'unknown',
            ];
        }

        return [
            'success' => false,
            'message' => 'Connection failed: ' . ($response['error'] ?? 'Unknown'),
        ];
    }

    protected function makeRequest(string $method, string $endpoint, array $data = []): array
    {
        $url = $this->baseUrl . '/index.php?route=api/' . ltrim($endpoint, '/');

        $params = array_merge([
            'user' => $this->username,
            'key' => $this->password,
        ], $data);

        $response = Http::timeout($this->timeout)
            ->get($url, $params);

        if ($response->successful() && !str_contains($response->body(), 'error')) {
            return [
                'success' => true,
                'data' => $response->json() ?? $response->body(),
            ];
        }

        return [
            'success' => false,
            'error' => $response->body(),
        ];
    }

    public function createStore(array $data): object
    {
        return (object) [
            'id' => $data['tenant_id'] ?? 1,
            'name' => $data['store_name'] ?? $this->baseUrl,
            'url' => $this->baseUrl,
            'created_at' => now(),
        ];
    }

    public function createProduct(array $productData): object
    {
        $response = $this->makeRequest('POST', 'product/add', $productData);

        if ($response['success']) {
            return (object) [
                'id' => $response['data']['product_id'] ?? null,
                'name' => $productData['name'] ?? '',
                'status' => 'created',
            ];
        }

        throw new \Exception('Failed to create product: ' . ($response['error'] ?? 'Unknown'));
    }

    public function updateProduct(string $productId, array $productData): object
    {
        $response = $this->makeRequest('POST', 'product/edit', array_merge(['product_id' => $productId], $productData));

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
        $response = $this->makeRequest('POST', 'product/delete', ['product_id' => $productId]);
        return $response['success'];
    }

    public function getProducts(array $filters = []): array
    {
        $response = $this->makeRequest('GET', 'product/list', $filters);
        return $response['data'] ?? [];
    }

    public function getOrders(array $filters = []): array
    {
        $response = $this->makeRequest('GET', 'order/list', $filters);
        return $response['data'] ?? [];
    }

    public function getCustomers(array $filters = []): array
    {
        $response = $this->makeRequest('GET', 'customer/list', $filters);
        return $response['data'] ?? [];
    }

    public function getInventory(string $productId): array
    {
        $response = $this->makeRequest('GET', 'product/info', ['product_id' => $productId]);
        return $response['data'] ?? ['stock' => 0];
    }

    public function searchProducts(string $query, array $filters = []): array
    {
        $filters['search'] = $query;
        return $this->getProducts($filters);
    }

    public function getAnalytics(array $period, array $metrics): array
    {
        return [];
    }

    public function getProductUrl(string $productId): string
    {
        return $this->baseUrl . "/index.php?route=product/product&product_id={$productId}";
    }
}