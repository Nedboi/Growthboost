<?php

namespace App\Connectors;

class WooCommerceConnector extends BaseCommerceConnector
{
    protected string $name = 'WooCommerce';
    protected string $consumerKey;
    protected string $consumerSecret;
    protected string $wpSite;

    public function connect(string $credentials): bool
    {
        $data = json_decode($credentials, true);

        if (!$data) {
            return false;
        }

        $this->wpSite = rtrim($data['wp_site'], '/');
        $this->consumerKey = $data['consumer_key'];
        $this->consumerSecret = $data['consumer_secret'];

        return $this->testConnection()['success'];
    }

    public function testConnection(): array
    {
        $response = Http::get($this->wpSite . '/wp-json/wc/v3/settings', [
            'consumer_key' => $this->consumerKey,
            'consumer_secret' => $this->consumerSecret,
        ]);

        if ($response->successful()) {
            $this->connected = true;

            return [
                'success' => true,
                'message' => 'Connected to WooCommerce',
                'platform' => 'WooCommerce',
                'version' => $response->json('woocommerce_version') ?? 'unknown',
            ];
        }

        return [
            'success' => false,
            'message' => 'Connection failed: ' . $response->body(),
        ];
    }

    protected function makeRequest(string $method, string $endpoint, array $data = []): array
    {
        $url = $this->wpSite . '/wp-json/wc/v3/' . ltrim($endpoint, '/');

        $response = Http::timeout($this->timeout)
            ->withBasicAuth($this->consumerKey, $this->consumerSecret)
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
        return (object) [
            'id' => $data['tenant_id'] ?? 1,
            'name' => $data['store_name'] ?? $this->wpSite,
            'url' => $this->wpSite,
            'created_at' => now(),
        ];
    }

    public function createProduct(array $productData): object
    {
        $response = $this->makeRequest('POST', 'products', $productData);

        if ($response['success']) {
            $productId = $response['data']['id'];
            return (object) [
                'id' => $productId,
                'name' => $productData['name'],
                'status' => 'created',
            ];
        }

        throw new \Exception('Failed to create product: ' . ($response['error'] ?? 'Unknown'));
    }

    public function updateProduct(string $productId, array $productData): object
    {
        $response = $this->makeRequest('PUT', 'products/' . $productId, $productData);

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
        $response = $this->makeRequest('DELETE', 'products/' . $productId);
        return $response['success'];
    }

    public function getProducts(array $filters = []): array
    {
        $response = $this->makeRequest('GET', 'products?' . http_build_query($filters));
        return array_map([$this, 'transformProduct'], $response['data'] ?? []);
    }

    public function getOrders(array $filters = []): array
    {
        $response = $this->makeRequest('GET', 'orders?' . http_build_query($filters));
        return array_map([$this, 'transformOrder'], $response['data'] ?? []);
    }

    public function getCustomers(array $filters = []): array
    {
        $response = $this->makeRequest('GET', 'customers?' . http_build_query($filters));
        return array_map([$this, 'transformCustomer'], $response['data'] ?? []);
    }

    public function getInventory(string $productId): array
    {
        $response = $this->makeRequest('GET', 'products/' . $productId);
        return [
            'stock' => $response['data']['manage_stock'] ? ($response['data']['stock_quantity'] ?? 0) : -1,
            'manage_stock' => $response['data']['manage_stock'] ?? false,
        ];
    }

    public function searchProducts(string $query, array $filters = []): array
    {
        $filters['search'] = $query;
        $response = $this->makeRequest('GET', 'products?' . http_build_query($filters));
        return array_map([$this, 'transformProduct'], $response['data'] ?? []);
    }

    public function getAnalytics(array $period, array $metrics): array
    {
        $params = [
            'start_date' => $period['start'] ?? now()->subMonth()->toDateString(),
            'end_date' => $period['end'] ?? now()->toDateString(),
        ];

        $endpoints = [
            'orders_count' => 'reports/orders',
            'revenue' => 'reports/revenue',
            'customers' => 'reports/customers',
        ];

        $result = [];
        foreach ($metrics as $metric) {
            if (isset($endpoints[$metric])) {
                $response = $this->makeRequest('GET', $endpoints[$metric] . '?' . http_build_query($params));
                $result[$metric] = $response['data'] ?? [];
            }
        }

        return $result;
    }

    public function getProductUrl(string $productId): string
    {
        return $this->wpSite . '/product/?p=' . $productId;
    }
}