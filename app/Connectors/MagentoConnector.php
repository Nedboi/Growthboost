<?php

namespace App\Connectors;

class MagentoConnector extends BaseCommerceConnector
{
    protected string $name = 'Magento';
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

        $tokenResponse = $this->getAuthToken();
        if (!$tokenResponse['success']) {
            return false;
        }

        $this->token = $tokenResponse['token'];

        return $this->testConnection()['success'];
    }

    protected function getAuthToken(): array
    {
        $response = Http::timeout($this->timeout)
            ->post($this->baseUrl . '/rest/V1/integration/admin/token', [
                'username' => $this->username,
                'password' => $this->password,
            ]);

        if ($response->successful()) {
            return [
                'success' => true,
                'token' => $response->json(),
            ];
        }

        return [
            'success' => false,
            'error' => $response->body(),
        ];
    }

    public function testConnection(): array
    {
        $response = $this->makeRequest('GET', 'V1/store/config');

        if ($response['success']) {
            $this->connected = true;

            return [
                'success' => true,
                'message' => 'Connected to Magento',
                'platform' => 'Magento',
                'version' => $response['data']['config']['cart']['checkout']['url'] ?? 'unknown',
            ];
        }

        return [
            'success' => false,
            'message' => 'Connection failed: ' . ($response['error'] ?? 'Unknown'),
        ];
    }

    protected function makeRequest(string $method, string $endpoint, array $data = []): array
    {
        $url = $this->baseUrl . '/rest/V1/' . ltrim($endpoint, '/V1/');

        $headers = [
            'Authorization' => 'Bearer ' . $this->token,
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
            'name' => $data['store_name'] ?? $this->baseUrl,
            'url' => $this->baseUrl,
            'created_at' => now(),
        ];
    }

    public function createProduct(array $productData): object
    {
        $response = $this->makeRequest('POST', 'V1/products', $productData);

        if ($response['success']) {
            return (object) [
                'id' => $response['data']['sku'] ?? null,
                'name' => $productData['product']['name'] ?? '',
                'status' => 'created',
            ];
        }

        throw new \Exception('Failed to create product: ' . ($response['error'] ?? 'Unknown'));
    }

    public function updateProduct(string $productId, array $productData): object
    {
        $response = $this->makeRequest('PUT', "V1/products/{$productId}", $productData);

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
        $response = $this->makeRequest('DELETE', "V1/products/{$productId}");
        return $response['success'];
    }

    public function getProducts(array $filters = []): array
    {
        $searchCriteria = [
            'searchCriteria' => [
                'currentPage' => 1,
                'pageSize' => 100,
            ]
        ];

        if (!empty($filters['search'])) {
            $searchCriteria['searchCriteria']['filter_groups'][] = [
                'filters' => [
                    ['field' => 'name', 'value' => $filters['search'], 'condition_type' => 'like']
                ]
            ];
        }

        $response = $this->makeRequest('GET', 'V1/products?' . http_build_query($searchCriteria));
        $items = $response['data']['items'] ?? [];

        return array_map([$this, 'transformProduct'], $items);
    }

    public function getOrders(array $filters = []): array
    {
        $searchCriteria = ['searchCriteria' => ['currentPage' => 1, 'pageSize' => 50]];

        if (!empty($filters['status'])) {
            $searchCriteria['searchCriteria']['filter_groups'][] = [
                'filters' => [
                    ['field' => 'status', 'value' => $filters['status'], 'condition_type' => 'eq']
                ]
            ];
        }

        $response = $this->makeRequest('GET', 'V1/orders?' . http_build_query($searchCriteria));
        $items = $response['data']['items'] ?? [];

        return array_map([$this, 'transformOrder'], $items);
    }

    public function getCustomers(array $filters = []): array
    {
        $response = $this->makeRequest('GET', 'V1/customers');
        $customers = $response['data'] ?? [];

        return array_map([$this, 'transformCustomer'], $customers);
    }

    public function getInventory(string $productId): array
    {
        $response = $this->makeRequest('GET', "V1/products/{$productId}/stockitems");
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
        return $this->baseUrl . "/catalog/product/view/id/{$productId}";
    }

    protected function transformProduct(array $product): array
    {
        return [
            'id' => $product['sku'],
            'title' => $product['name'],
            'sku' => $product['sku'],
            'price' => $product['price'] ?? 0,
            'description' => $product['custom_attributes'][0]['value'] ?? '',
            'images' => array_column($product['media_gallery_entries'] ?? [], 'file'),
            'categories' => $product['category_links'] ?? [],
            'status' => $product['status'] ?? 1,
        ];
    }

    protected function transformOrder(array $order): array
    {
        return [
            'id' => $order['entity_id'],
            'order_number' => $order['increment_id'],
            'total' => $order['grand_total'],
            'status' => $order['status'],
            'items' => $order['items'] ?? [],
            'created_at' => $order['created_at'],
        ];
    }
}