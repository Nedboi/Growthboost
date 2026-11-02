<?php

namespace App\Connectors\Commerce;

use App\Models\ConnectedWebsite;

class WooCommerceConnector extends CommerceConnector
{
    protected string $consumerKey;
    protected string $consumerSecret;

    public function __construct(ConnectedWebsite $website)
    {
        parent::__construct($website);
        $this->consumerKey = $this->credentials['consumer_key'] ?? '';
        $this->consumerSecret = $this->credentials['consumer_secret'] ?? '';
    }

    protected function request(string $method, string $endpoint, array $data = []): array
    {
        $url = "{$this->baseUrl}/wp-json/wc/v3/{$endpoint}";
        
        $auth = base64_encode("{$this->consumerKey}:{$this->consumerSecret}");
        
        $headers = [
            'Authorization' => 'Basic ' . $auth,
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

        return array_map(fn($product) => $this->transformProduct($product), $response);
    }

    public function getProduct(string $id): ?array
    {
        $response = $this->request('get', "products/{$id}");
        
        if (isset($response['error'])) {
            return null;
        }

        return $this->transformProduct($response);
    }

    public function searchProducts(string $query, array $filters = []): array
    {
        $filters['search'] = $query;
        return $this->getProducts($filters);
    }

    public function getOrders(array $filters = []): array
    {
        $response = $this->request('get', 'orders', $filters);
        
        if (isset($response['error'])) {
            return [];
        }

        return array_map(fn($order) => $this->transformOrder($order), $response);
    }

    public function getOrder(string $id): ?array
    {
        $response = $this->request('get', "orders/{$id}");
        
        if (isset($response['error'])) {
            return null;
        }

        return $this->transformOrder($response);
    }

    public function getCustomer(string $id): ?array
    {
        $response = $this->request('get', "customers/{$id}");
        
        if (isset($response['error'])) {
            return null;
        }

        return $this->transformCustomer($response);
    }

    public function getCustomers(array $filters = []): array
    {
        $response = $this->request('get', 'customers', $filters);
        
        if (isset($response['error'])) {
            return [];
        }

        return array_map(fn($customer) => $this->transformCustomer($customer), $response);
    }

    public function getInventory(string $productId): ?array
    {
        $product = $this->getProduct($productId);
        return $product ? ['quantity' => $product['stock_quantity'], 'product' => $product] : null;
    }

    public function updateInventory(string $productId, int $quantity): bool
    {
        $response = $this->request('put', "products/{$productId}", [
            'manage_stock' => true,
            'stock_quantity' => $quantity,
        ]);

        return !isset($response['error']);
    }

    public function createCoupon(array $data): ?string
    {
        $response = $this->request('post', 'coupons', $data);
        
        if (isset($response['error'])) {
            return null;
        }

        return $response['id'] ?? null;
    }

    public function sendNotification(array $data): bool
    {
        return true;
    }

    public function getRecommendations(string $customerId, int $limit = 10): array
    {
        $customer = $this->getCustomer($customerId);
        if (!$customer) {
            return [];
        }

        $products = $this->getProducts(['per_page' => 50]);
        
        return $this->calculateRecommendations($customer, $products, $limit);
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
        $orders = $this->getOrders(['customer' => $customerId]);
        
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

    protected function calculateRecommendations(array $customer, array $products, int $limit): array
    {
        $recommendations = [];
        $categories = $customer['address']['categories'] ?? [];
        
        foreach ($products as $product) {
            if (in_array($product['categories'][0] ?? '', $categories) || empty($categories)) {
                $recommendations[] = $product;
            }
        }

        usort($recommendations, fn($a, $b) => $b['price'] <=> $a['price']);

        return array_slice($recommendations, 0, $limit);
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

        $product = $response ?? null;
        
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
        $productUrl = $productId ? "{$this->baseUrl}/products/{$productId}" : null;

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
            return ['success' => false, 'error' => $response['error']];
        }

        return ['success' => true, 'data' => $response ?? null];
    }
}