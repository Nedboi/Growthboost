<?php

namespace App\Connectors;

class RestConnector extends BaseCommerceConnector
{
    protected string $name = 'REST';

    public function connect(string $credentials): bool
    {
        $data = json_decode($credentials, true);

        if (!$data) {
            return false;
        }

        $this->baseUrl = rtrim($data['base_url'], '/');

        if (!empty($data['token'])) {
            $this->token = $data['token'];
        }

        if (!empty($data['auth'])) {
            $this->username = $data['auth']['username'];
            $this->password = $data['auth']['password'];
        }

        return $this->testConnection()['success'];
    }

    public function testConnection(): array
    {
        $endpoint = $this->baseUrl . '/api/' . $this->apiVersion . '/status';

        $response = Http::timeout($this->timeout)->get($endpoint);

        if ($response->successful()) {
            $this->connected = true;

            return [
                'success' => true,
                'message' => 'Connected to REST API',
                'platform' => 'REST',
            ];
        }

        return [
            'success' => false,
            'message' => 'Connection failed',
        ];
    }

    protected function makeRequest(string $method, string $endpoint, array $data = []): array
    {
        $url = rtrim($this->baseUrl, '/') . '/' . ltrim($endpoint, '/');

        $headers = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];

        if ($this->token) {
            $headers['Authorization'] = 'Bearer ' . $this->token;
        } elseif ($this->username) {
            $headers['Authorization'] = 'Basic ' . base64_encode($this->username . ':' . $this->password);
        }

        $response = Http::timeout($this->timeout)
            ->withHeaders($headers)
            ->{$method}($url, $data);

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

    public function createStore(array $data): object
    {
        $response = $this->makeRequest('POST', 'stores', $data);

        if ($response['success']) {
            return (object) ($response['data'] ?? $data);
        }

        throw new \Exception('Failed to create store');
    }

    public function createProduct(array $productData): object
    {
        $response = $this->makeRequest('POST', 'products', $productData);

        if ($response['success']) {
            return (object) ($response['data'] ?? $productData);
        }

        throw new \Exception('Failed to create product');
    }

    public function updateProduct(string $productId, array $productData): object
    {
        $response = $this->makeRequest('PATCH', "products/{$productId}", $productData);

        if ($response['success']) {
            return (object) ($response['data'] ?? $productData);
        }

        throw new \Exception('Failed to update product');
    }

    public function deleteProduct(string $productId): bool
    {
        $response = $this->makeRequest('DELETE', "products/{$productId}");
        return $response['success'];
    }

    public function getProducts(array $filters = []): array
    {
        $query = http_build_query($filters);
        $response = $this->makeRequest('GET', 'products?' . $query);

        $data = $response['data'] ?? [];
        return is_array($data) ? $data : ($data['items'] ?? $data['data'] ?? []);
    }

    public function getOrders(array $filters = []): array
    {
        $query = http_build_query($filters);
        $response = $this->makeRequest('GET', 'orders?' . $query);

        $data = $response['data'] ?? [];
        return is_array($data) ? $data : ($data['items'] ?? $data['data'] ?? []);
    }

    public function getCustomers(array $filters = []): array
    {
        $query = http_build_query($filters);
        $response = $this->makeRequest('GET', 'customers?' . $query);

        $data = $response['data'] ?? [];
        return is_array($data) ? $data : ($data['items'] ?? $data['data'] ?? []);
    }

    public function getInventory(string $productId): array
    {
        $response = $this->makeRequest('GET', "products/{$productId}/inventory");
        return $response['data'] ?? ['stock' => 0];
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
        $response = $this->makeRequest('GET', 'analytics?' . $query);

        return $response['data'] ?? [];
    }

    public function getProductUrl(string $productId): string
    {
        return $this->baseUrl . "/products/{$productId}";
    }
}