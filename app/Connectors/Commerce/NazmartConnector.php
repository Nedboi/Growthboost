<?php

namespace App\Connectors\Commerce;

use App\Models\ConnectedWebsite;

class NazmartConnector extends CommerceConnector
{
    protected string $apiKey;
    protected string $merchantId;

    public function __construct(ConnectedWebsite $website)
    {
        parent::__construct($website);
        $this->apiKey = $this->credentials['api_key'] ?? '';
        $this->merchantId = $this->credentials['merchant_id'] ?? '';
    }

    protected function request(string $method, string $endpoint, array $data = []): array
    {
        $url = "{$this->baseUrl}/api/v1/{$endpoint}";
        
        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Merchant-Id' => $this->merchantId,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        $response = \Illuminate\Support\Facades\Http::withHeaders($headers)
            ->timeout(30)
            ->{$method}($url, $data);

        if ($response->failed()) {
            return ['error' => $response->body(), 'status' => $response->status()];
        }

        return $response->json() ?? [];
    }

    public function getProducts(array $filters = []): array
    {
        $response = $this->request('get', 'products', $filters);
        
        if (isset($response['error'])) {
            return [];
        }

        return array_map(fn($product) => $this->transformProduct($product), $response['data'] ?? []);
    }

    public function getProduct(string $id): ?array
    {
        $response = $this->request('get', "products/{$id}");
        
        if (isset($response['error'])) {
            return null;
        }

        return $this->transformProduct($response['data'] ?? null);
    }

    public function searchProducts(string $query, array $filters = []): array
    {
        return $this->getProducts(['search' => $query]);
    }

    public function getOrders(array $filters = []): array
    {
        $response = $this->request('get', 'orders', $filters);
        
        if (isset($response['error'])) {
            return [];
        }

        return array_map(fn($order) => $this->transformOrder($order), $response['data'] ?? []);
    }

    public function getOrder(string $id): ?array
    {
        $response = $this->request('get', "orders/{$id}");
        
        if (isset($response['error'])) {
            return null;
        }

        return $this->transformOrder($response['data'] ?? null);
    }

    public function getCustomer(string $id): ?array
    {
        $response = $this->request('get', "customers/{$id}");
        
        if (isset($response['error'])) {
            return null;
        }

        return $this->transformCustomer($response['data'] ?? null);
    }

    public function getCustomers(array $filters = []): array
    {
        $response = $this->request('get', 'customers', $filters);
        
        if (isset($response['error'])) {
            return [];
        }

        return array_map(fn($customer) => $this->transformCustomer($customer), $response['data'] ?? []);
    }

    public function getInventory(string $productId): ?array
    {
        $response = $this->request('get', "products/{$productId}/inventory");
        
        if (isset($response['error'])) {
            return null;
        }

        return $response['data'] ?? null;
    }

    public function updateInventory(string $productId, int $quantity): bool
    {
        $response = $this->request('put', "products/{$productId}/inventory", [
            'quantity' => $quantity,
        ]);

        return !isset($response['error']);
    }

    public function createCoupon(array $data): ?string
    {
        $response = $this->request('post', 'coupons', $data);
        
        if (isset($response['error'])) {
            return null;
        }

        return $response['data']['code'] ?? null;
    }

    public function sendNotification(array $data): bool
    {
        $response = $this->request('post', 'notifications', $data);
        
        return !isset($response['error']);
    }

    public function getRecommendations(string $customerId, int $limit = 10): array
    {
        $response = $this->request('get', "customers/{$customerId}/recommendations", ['limit' => $limit]);
        
        if (isset($response['error'])) {
            return [];
        }

        return $response['data'] ?? [];
    }

    public function trackEvent(string $event, array $data): bool
    {
        return true;
    }

    public function searchCustomers(string $query): array
    {
        return $this->getCustomers(['search' => $query]);
    }

    public function getCustomerPurchaseHistory(string $customerId): array
    {
        $orders = $this->getOrders(['customer_id' => $customerId]);
        
        return array_map(fn($order) => [
            'order_id' => $order['id'],
            'date' => $order['created_at'],
            'total' => $order['total'],
            'items' => $order['items'],
        ], $orders);
    }

    public function getCustomerBehavior(string $customerId): array
    {
        $purchaseHistory = $this->getCustomerPurchaseHistory($customerId);
        $totalSpent = array_sum(array_column($purchaseHistory, 'total'));
        $totalOrders = count($purchaseHistory);
        
        return [
            'customer_id' => $customerId,
            'total_orders' => $totalOrders,
            'total_spent' => $totalSpent,
            'avg_order_value' => $totalOrders > 0 ? $totalSpent / $totalOrders : 0,
            'first_purchase_date' => $purchaseHistory[0]['date'] ?? null,
            'last_purchase_date' => end($purchaseHistory)['date'] ?? null,
        ];
    }

    public function createProduct(array $productData): array
    {
        $response = $this->request('post', 'products', $productData);
        
        if (isset($response['error'])) {
            return [
                'success' => false,
                'error' => $response['error'],
                'status' => $response['status'] ?? 500,
                'product_id' => null,
                'product_url' => null,
            ];
        }

        $product = $response['data'] ?? null;
        
        if (!$product) {
            return [
                'success' => false,
                'error' => 'No product data returned',
                'status' => 400,
                'product_id' => null,
                'product_url' => null,
            ];
        }

        $productId = $product['id'] ?? null;
        $productUrl = $product['url'] ?? null;

        if (!$productUrl && $productId) {
            $productUrl = "{$this->baseUrl}/products/{$productId}";
        }

        return [
            'success' => true,
            'product_id' => $productId,
            'product_url' => $productUrl,
            'data' => $product,
        ];
    }

    public function updateProduct(string $productId, array $productData): array
    {
        $response = $this->request('put', "products/{$productId}", $productData);
        
        if (isset($response['error'])) {
            return [
                'success' => false,
                'error' => $response['error'],
            ];
        }

        return [
            'success' => true,
            'data' => $response['data'] ?? null,
        ];
    }

    public function getProductUrl(string $productId): string
    {
        return "{$this->baseUrl}/products/{$productId}";
    }

    public function connect(string $credentials): bool
    {
        return $this->isConnected();
    }

    public function isConnected(): bool
    {
        return !empty($this->apiKey) && !empty($this->merchantId);
    }

    public function disconnect(): bool
    {
        return true;
    }

    public function testConnection(): array
    {
        $response = $this->request('get', 'products?limit=1');
        
        if (isset($response['error'])) {
            return [
                'success' => false,
                'message' => $response['error'],
            ];
        }

        return [
            'success' => true,
            'message' => 'Connection successful',
        ];
    }
}