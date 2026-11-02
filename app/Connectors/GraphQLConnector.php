<?php

namespace App\Connectors;

class GraphQLConnector extends BaseCommerceConnector
{
    protected string $name = 'GraphQL';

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

        return $this->testConnection()['success'];
    }

    public function testConnection(): array
    {
        $query = '{ __schema { queryType { name } } }';

        $response = $this->makeGraphqlRequest($query);

        if ($response['success']) {
            $this->connected = true;

            return [
                'success' => true,
                'message' => 'Connected to GraphQL API',
                'platform' => 'GraphQL',
                'schema' => $response['data'] ?? [],
            ];
        }

        return [
            'success' => false,
            'message' => 'Connection failed: ' . ($response['error'] ?? 'Unknown'),
        ];
    }

    protected function makeGraphqlRequest(string $query, array $variables = []): array
    {
        $payload = ['query' => $query];

        if (!empty($variables)) {
            $payload['variables'] = $variables;
        }

        $headers = ['Content-Type' => 'application/json'];

        if ($this->token) {
            $headers['Authorization'] = 'Bearer ' . $this->token;
        }

        $response = Http::timeout($this->timeout)
            ->withHeaders($headers)
            ->post($this->baseUrl . '/graphql', $payload);

        if ($response->successful()) {
            $data = $response->json();

            if (isset($data['errors'])) {
                return [
                    'success' => false,
                    'error' => $data['errors'][0]['message'] ?? 'GraphQL error',
                ];
            }

            return [
                'success' => true,
                'data' => $data['data'] ?? [],
            ];
        }

        return [
            'success' => false,
            'error' => $response->body(),
        ];
    }

    protected function makeRequest(string $method, string $endpoint, array $data = []): array
    {
        $query = $this->buildQuery($method, $endpoint, $data);

        return $this->makeGraphqlRequest($query);
    }

    protected function buildQuery(string $operation, string $endpoint, array $data): string
    {
        $fields = $this->getSelectFields($endpoint);

        if (!empty($data['filter'])) {
            $filter = $this->buildFilterString($data['filter']);
            return "{$operation}{$endpoint}(filter: {$filter}) { {$fields} }";
        }

        if (!empty($data['id'])) {
            return "{$operation}($endpoint(id: {$data['id']})) { {$fields} }";
        }

        if (!empty($data['limit'])) {
            return "{$operation}{$endpoint}(limit: {$data['limit']}) { {$fields} }";
        }

        return "{$operation}{$endpoint} { {$fields} }";
    }

    protected function getSelectFields(string $endpoint): string
    {
        $fields = [
            'products' => 'id name sku price salePrice currency description images categories tags status',
            'orders' => 'id orderNumber total status items createdAt',
            'customers' => 'id email name phone createdAt totalOrders totalSpent',
            'inventory' => 'sku stock status',
        ];

        $base = explode('/', $endpoint)[0];

        return $fields[$base] ?? 'id name';
    }

    protected function buildFilterString(array $filter): string
    {
        $parts = [];

        foreach ($filter as $key => $value) {
            if (is_array($value)) {
                $parts[] = "{$key}_in: [" . implode(',', array_map(fn($v) => "\"{$v}\"", $value)) . "]";
            } else {
                $parts[] = "{$key}: \"{$value}\"";
            }
        }

        return implode(', ', $parts);
    }

    public function createStore(array $data): object
    {
        $query = 'mutation createStore($data: StoreInput!) { createStore(input: $data) { id name url createdAt } }';
        $response = $this->makeGraphqlRequest($query, ['data' => $data]);

        if ($response['success']) {
            return (object) ($response['data']['createStore'] ?? []);
        }

        throw new \Exception('Failed to create store: ' . ($response['error'] ?? 'Unknown'));
    }

    public function createProduct(array $productData): object
    {
        $query = 'mutation createProduct($input: ProductInput!) { createProduct(input: $input) { id name sku status } }';
        $response = $this->makeGraphqlRequest($query, ['input' => $productData]);

        if ($response['success']) {
            return (object) ($response['data']['createProduct'] ?? []);
        }

        throw new \Exception('Failed to create product: ' . ($response['error'] ?? 'Unknown'));
    }

    public function updateProduct(string $productId, array $productData): object
    {
        $query = "mutation updateProduct(\$id: ID!, \$input: ProductInput!) { updateProduct(id: \$id, input: \$input) { id name status } }";
        $response = $this->makeGraphqlRequest($query, ['id' => $productId, 'input' => $productData]);

        if ($response['success']) {
            return (object) ($response['data']['updateProduct'] ?? []);
        }

        throw new \Exception('Failed to update product: ' . ($response['error'] ?? 'Unknown'));
    }

    public function deleteProduct(string $productId): bool
    {
        $query = "mutation deleteProduct(\$id: ID!) { deleteProduct(id: \$id) }";
        $response = $this->makeGraphqlRequest($query, ['id' => $productId]);

        return $response['success'];
    }

    public function getProducts(array $filters = []): array
    {
        $query = 'query getProducts($limit: Int, $search: String) { products(limit: $limit, search: $search) { id name sku price description } }';
        $response = $this->makeGraphqlRequest($query, $filters);

        $products = $response['data']['products'] ?? [];
        return is_array($products) ? $products : [];
    }

    public function getOrders(array $filters = []): array
    {
        $query = 'query getOrders($limit: Int, $status: String) { orders(limit: $limit, status: $status) { id orderNumber total status } }';
        $response = $this->makeGraphqlRequest($query, $filters);

        $orders = $response['data']['orders'] ?? [];
        return is_array($orders) ? $orders : [];
    }

    public function getCustomers(array $filters = []): array
    {
        $query = 'query getCustomers($limit: Int) { customers(limit: $limit) { id email name phone } }';
        $response = $this->makeGraphqlRequest($query, $filters);

        $customers = $response['data']['customers'] ?? [];
        return is_array($customers) ? $customers : [];
    }

    public function getInventory(string $productId): array
    {
        $query = "query getInventory(\$productId: ID!) { product(id: \$productId) { sku inventory { stock } } }";
        $response = $this->makeGraphqlRequest($query, ['productId' => $productId]);

        return $response['data']['product']['inventory'] ?? ['stock' => 0];
    }

    public function searchProducts(string $query, array $filters = []): array
    {
        $filters['search'] = $query;
        return $this->getProducts($filters);
    }

    public function getAnalytics(array $period, array $metrics): array
    {
        $query = 'query getAnalytics($startDate: String, $endDate: String, $metrics: [String!]) { analytics(startDate: $startDate, endDate: $endDate, metrics: $metrics) }';
        $response = $this->makeGraphqlRequest($query, array_merge($period, ['metrics' => $metrics]));

        return $response['data']['analytics'] ?? [];
    }

    public function getProductUrl(string $productId): string
    {
        return $this->baseUrl . "/products/{$productId}";
    }
}