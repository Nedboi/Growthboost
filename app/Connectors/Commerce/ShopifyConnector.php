<?php

namespace App\Connectors\Commerce;

use App\Models\ConnectedWebsite;

class ShopifyConnector extends CommerceConnector
{
    protected string $shopToken;
    protected string $shopDomain;

    public function __construct(ConnectedWebsite $website)
    {
        parent::__construct($website);
        $this->shopToken = $this->credentials['shop_token'] ?? '';
        $this->shopDomain = parse_url($this->baseUrl, PHP_URL_HOST) ?? '';
    }

    protected function request(string $method, string $endpoint, array $data = []): array
    {
        $url = "https://{$this->shopDomain}/admin/api/2024-01/{$endpoint}";
        
        $headers = [
            'X-Shopify-Access-Token' => $this->shopToken,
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
        $response = $this->request('get', 'products.json', $filters);
        
        if (isset($response['error'])) {
            return [];
        }

        return array_map(fn($product) => $this->transformProduct($product['product'] ?? $product), $response['products'] ?? []);
    }

    public function getProduct(string $id): ?array
    {
        $response = $this->request('get', "products/{$id}.json");
        
        if (isset($response['error'])) {
            return null;
        }

        return $this->transformProduct($response['product'] ?? null);
    }

    public function searchProducts(string $query, array $filters = []): array
    {
        return $this->getProducts(['query' => $query]);
    }

    public function getOrders(array $filters = []): array
    {
        $response = $this->request('get', 'orders.json', $filters);
        
        if (isset($response['error'])) {
            return [];
        }

        return array_map(fn($order) => $this->transformOrder($order['order'] ?? $order), $response['orders'] ?? []);
    }

    public function getOrder(string $id): ?array
    {
        $response = $this->request('get', "orders/{$id}.json");
        
        if (isset($response['error'])) {
            return null;
        }

        return $this->transformOrder($response['order'] ?? null);
    }

    public function getCustomer(string $id): ?array
    {
        $response = $this->request('get', "customers/{$id}.json");
        
        if (isset($response['error'])) {
            return null;
        }

        return $this->transformCustomer($response['customer'] ?? null);
    }

    public function getCustomers(array $filters = []): array
    {
        $response = $this->request('get', 'customers.json', $filters);
        
        if (isset($response['error'])) {
            return [];
        }

        return array_map(fn($customer) => $this->transformCustomer($customer['customer'] ?? $customer), $response['customers'] ?? []);
    }

    public function getInventory(string $productId): ?array
    {
        $response = $this->request('get', "products/{$productId}/variants.json");
        
        if (isset($response['error'])) {
            return null;
        }

        $variants = $response['variants'] ?? [];
        $totalStock = array_sum(array_column($variants, 'inventory_quantity'));

        return ['quantity' => $totalStock, 'variants' => $variants];
    }

    public function updateInventory(string $productId, int $quantity): bool
    {
        $response = $this->request('get', "products/{$productId}/variants.json");
        
        if (isset($response['error'])) {
            return false;
        }

        foreach ($response['variants'] ?? [] as $variant) {
            $this->request('put', "variants/{$variant['id']}.json", [
                'inventory_quantity' => $quantity,
                'inventory_policy' => 'deny',
            ]);
        }

        return true;
    }

    public function createCoupon(array $data): ?string
    {
        $response = $this->request('post', 'price_rules.json', [
            'price_rule' => [
                'title' => $data['name'],
                'target_type' => 'line_item',
                'target_selection' => 'all',
                'allocation_method' => 'across',
                'value_type' => 'percentage',
                'value' => -$data['discount_percent'],
                'customer_selection' => 'all',
                'starts_at' => $data['starts_at'] ?? now()->toIso8601String(),
                'ends_at' => $data['ends_at'] ?? null,
            ]
        ]);

        return $response['price_rule']['id'] ?? null;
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

        return $this->calculateRecommendations($customer, $this->getProducts(), $limit);
    }

    public function trackEvent(string $event, array $data): bool
    {
        return true;
    }

    public function searchCustomers(string $query): array
    {
        return $this->getCustomers(['query' => $query]);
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

    protected function calculateRecommendations(array $customer, array $products, int $limit): array
    {
        $recommendations = [];
        
        foreach ($products as $product) {
            $productPrice = $product['price'] ?? 0;
            $totalSpent = $customer['total_spent'] ?? 0;
            
            if ($productPrice <= $totalSpent * 0.5) {
                $recommendations[] = $product;
            }
        }

        return array_slice($recommendations, 0, $limit);
    }

    protected function transformProduct(array $product): array
    {
        return [
            'id' => $product['id'] ?? null,
            'name' => $product['title'] ?? '',
            'description' => $product['body_html'] ?? '',
            'price' => $product['variants'][0]['price'] ?? 0,
            'sku' => $product['variants'][0]['sku'] ?? null,
            'stock_quantity' => $product['variants'][0]['inventory_quantity'] ?? 0,
            'categories' => array_column($product['product_type'] ?? [], 'category'),
            'tags' => explode(',', $product['tags'] ?? ''),
            'images' => array_column($product['images'] ?? [], 'src'),
            'status' => $product['status'] ?? 'active',
            'created_at' => $product['created_at'] ?? now()->toIso8601String(),
            'updated_at' => $product['updated_at'] ?? now()->toIso8601String(),
        ];
    }

    public function createProduct(array $productData): array
    {
        $shopifyData = [
            'product' => [
                'title' => $productData['name'],
                'body_html' => $productData['description'] ?? '',
                'vendor' => $productData['brand'],
                'product_type' => $productData['category'],
                'tags' => is_array($productData['tags']) ? implode(',', $productData['tags']) : $productData['tags'],
                'variants' => [
                    [
                        'price' => $productData['price'] ?? 0,
                        'sku' => $productData['sku'],
                        'inventory_quantity' => $productData['stock'] ?? 0,
                        'title' => $productData['name'],
                    ],
                ],
                'images' => array_map(fn($url) => ['src' => $url], $productData['images'] ?? []),
            ],
        ];

        $response = $this->request('post', 'products.json', $shopifyData);
        
        if (isset($response['error'])) {
            return [
                'success' => false,
                'error' => $response['error'],
                'status' => $response['status'] ?? 500,
                'product_id' => null,
                'product_url' => null,
            ];
        }

        $product = $response['product'] ?? null;
        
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
        $response = $this->request('put', "products/{$productId}.json", [
            'product' => $productData,
        ]);

        if (isset($response['error'])) {
            return ['success' => false, 'error' => $response['error']];
        }

        return ['success' => true, 'data' => $response['product'] ?? null];
    }
}