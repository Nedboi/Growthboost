<?php

namespace App\Connectors;

class ShopifyConnector extends BaseCommerceConnector
{
    protected string $name = 'Shopify';
    protected string $shopName;
    protected string $apiToken;

    public function connect(string $credentials): bool
    {
        $data = json_decode($credentials, true);

        if (!$data) {
            return false;
        }

        $this->shopName = preg_replace('/\.(com|myshopify\.com)$/', '', $data['shop_name']);
        $this->apiToken = $data['api_token'];
        $this->baseUrl = "https://{$this->shopName}.myshopify.com";

        return $this->testConnection()['success'];
    }

    public function testConnection(): array
    {
        $response = $this->makeRequest('GET', 'admin/api/2024-01/shop.json');

        if ($response['success']) {
            $this->connected = true;

            return [
                'success' => true,
                'message' => 'Connected to Shopify',
                'platform' => 'Shopify',
                'version' => $response['data']['shop']['myshopify_domain'] ?? 'unknown',
            ];
        }

        return [
            'success' => false,
            'message' => 'Connection failed: ' . ($response['error'] ?? 'Unknown'),
        ];
    }

    protected function makeRequest(string $method, string $endpoint, array $data = []): array
    {
        $url = $this->baseUrl . '/admin/api/2024-01/' . ltrim($endpoint, '/');

        $headers = [
            'X-Shopify-Access-Token' => $this->apiToken,
            'Content-Type' => 'application/json',
        ];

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
        return (object) [
            'id' => $data['tenant_id'] ?? 1,
            'name' => $data['store_name'] ?? $this->shopName,
            'url' => $this->baseUrl,
            'created_at' => now(),
        ];
    }

    public function createProduct(array $productData): object
    {
        $response = $this->makeRequest('POST', 'products.json', [
            'product' => $productData,
        ]);

        if ($response['success']) {
            $productId = $response['data']['product']['id'];
            return (object) [
                'id' => $productId,
                'name' => $productData['title'],
                'status' => 'created',
            ];
        }

        throw new \Exception('Failed to create product: ' . ($response['error'] ?? 'Unknown'));
    }

    public function updateProduct(string $productId, array $productData): object
    {
        $response = $this->makeRequest('PUT', 'products/' . $productId . '.json', [
            'product' => $productData,
        ]);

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
        $response = $this->makeRequest('DELETE', 'products/' . $productId . '.json');
        return $response['success'];
    }

    public function getProducts(array $filters = []): array
    {
        $response = $this->makeRequest('GET', 'products.json?' . http_build_query($filters));
        $products = $response['data']['products'] ?? [];

        return array_map([$this, 'transformProduct'], $products);
    }

    public function getOrders(array $filters = []): array
    {
        $response = $this->makeRequest('GET', 'orders.json?' . http_build_query($filters));
        $orders = $response['data']['orders'] ?? [];

        return array_map([$this, 'transformOrder'], $orders);
    }

    public function getCustomers(array $filters = []): array
    {
        $response = $this->makeRequest('GET', 'customers.json?' . http_build_query($filters));
        $customers = $response['data']['customers'] ?? [];

        return array_map([$this, 'transformCustomer'], $customers);
    }

    public function getInventory(string $productId): array
    {
        $response = $this->makeRequest('GET', 'products/' . $productId . '/variants.json');
        $variants = $response['data']['variants'] ?? [];

        $totalStock = 0;
        foreach ($variants as $variant) {
            $totalStock += $variant['inventory_quantity'] ?? 0;
        }

        return [
            'stock' => $totalStock,
            'variants' => $variants,
        ];
    }

    public function searchProducts(string $query, array $filters = []): array
    {
        $filters['query'] = $query;
        $response = $this->makeRequest('GET', 'products.json?search=' . urlencode($query));
        return array_map([$this, 'transformProduct'], $response['data']['products'] ?? []);
    }

    public function getAnalytics(array $period, array $metrics): array
    {
        $params = [
            'start_date' => $period['start'] ?? now()->subMonth()->toDateString(),
            'end_date' => $period['end'] ?? now()->toDateString(),
        ];

        $result = [];

        foreach ($metrics as $metric) {
            switch ($metric) {
                case 'orders':
                    $response = $this->makeRequest('GET', 'orders.json?' . http_build_query($params));
                    $result[$metric] = $response['data']['orders'] ?? [];
                    break;
                case 'revenue':
                    $response = $this->makeRequest('GET', 'orders.json?status=any&financial_status=paid&' . http_build_query($params));
                    $result[$metric] = $response['data']['orders'] ?? [];
                    break;
                case 'customers':
                    $response = $this->makeRequest('GET', 'customers.json');
                    $result[$metric] = $response['data']['customers'] ?? [];
                    break;
            }
        }

        return $result;
    }

    public function getProductUrl(string $productId): string
    {
        return $this->baseUrl . '/products/' . $productId;
    }

    protected function transformProduct(array $product): array
    {
        return [
            'id' => $product['id'],
            'title' => $product['title'],
            'handle' => $product['handle'],
            'description' => $product['body_html'],
            'sku' => $product['variants'][0]['sku'] ?? null,
            'price' => $product['variants'][0]['price'] ?? 0,
            'images' => $product['images'] ?? [],
            'categories' => $product['product_type'] ? [$product['product_type']] : [],
            'tags' => $product['tags'] ? explode(',', $product['tags']) : [],
            'status' => $product['status'],
            'published_at' => $product['published_at'],
        ];
    }
}