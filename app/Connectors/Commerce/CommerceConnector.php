<?php

namespace App\Connectors\Commerce;

use App\Contracts\AI\CommerceConnectorInterface;
use App\Models\ConnectedWebsite;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

abstract class CommerceConnector implements CommerceConnectorInterface
{
    protected ConnectedWebsite $website;
    protected string $baseUrl;
    protected array $credentials;
    protected string $apiKey;
    protected string $apiVersion = 'v1';

    public function __construct(ConnectedWebsite $website)
    {
        $this->website = $website;
        $this->baseUrl = rtrim($website->website_url, '/');
        $this->credentials = $website->api_credentials ?? [];
        $this->apiKey = $this->credentials['api_key'] ?? '';
    }

    protected function request(string $method, string $endpoint, array $data = []): array
    {
        $url = "{$this->baseUrl}/api/{$this->apiVersion}{$endpoint}";
        
        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        $response = Http::withHeaders($headers)
            ->timeout(30)
            ->{$method}($url, $data);

        if ($response->failed()) {
            Log::channel('ai')->error('Commerce API Error', [
                'connector' => static::class,
                'url' => $url,
                'status' => $response->status(),
                'error' => $response->body(),
            ]);
            
            return ['error' => $response->body(), 'status' => $response->status()];
        }

        return $response->json() ?? [];
    }

    protected function transformProduct(array $product): array
    {
        return [
            'id' => $product['id'] ?? $product['sku'] ?? null,
            'name' => $product['name'] ?? $product['title'] ?? '',
            'description' => $product['description'] ?? '',
            'price' => $product['price'] ?? $product['regular_price'] ?? 0,
            'sale_price' => $product['sale_price'] ?? null,
            'sku' => $product['sku'] ?? null,
            'stock_quantity' => $product['stock_quantity'] ?? $product['inventory_quantity'] ?? 0,
            'categories' => $product['categories'] ?? [],
            'tags' => $product['tags'] ?? [],
            'images' => $product['images'] ?? [],
            'status' => $product['status'] ?? 'active',
            'created_at' => $product['created_at'] ?? now()->toIso8601String(),
            'updated_at' => $product['updated_at'] ?? now()->toIso8601String(),
        ];
    }

    protected function transformOrder(array $order): array
    {
        return [
            'id' => $order['id'] ?? null,
            'order_number' => $order['order_number'] ?? $order['number'] ?? null,
            'customer_id' => $order['customer_id'] ?? $order['billing']['customer_id'] ?? null,
            'status' => $order['status'] ?? $order['financial_status'] ?? 'pending',
            'total' => $order['total'] ?? $order['total_amount'] ?? 0,
            'currency' => $order['currency'] ?? 'USD',
            'items' => $order['items'] ?? $order['line_items'] ?? [],
            'created_at' => $order['created_at'] ?? now()->toIso8601String(),
            'updated_at' => $order['updated_at'] ?? now()->toIso8601String(),
        ];
    }

    protected function transformCustomer(array $customer): array
    {
        return [
            'id' => $customer['id'] ?? null,
            'name' => $customer['name'] ?? "{$customer['first_name']} {$customer['last_name']}",
            'email' => $customer['email'] ?? '',
            'phone' => $customer['phone'] ?? $customer['mobile'] ?? '',
            'first_name' => $customer['first_name'] ?? '',
            'last_name' => $customer['last_name'] ?? '',
            'address' => $customer['address'] ?? $customer['default_address'] ?? [],
            'total_orders' => $customer['total_orders'] ?? $customer['orders_count'] ?? 0,
            'total_spent' => $customer['total_spent'] ?? $customer['total_amount'] ?? 0,
            'created_at' => $customer['created_at'] ?? now()->toIso8601String(),
            'updated_at' => $customer['updated_at'] ?? now()->toIso8601String(),
        ];
    }

    /**
     * Human-readable platform identifier for this connector
     * (e.g. "nazmart", "woo-commerce", "shopify").
     */
    public function getPlatformName(): string
    {
        $short = strtolower(class_basename(static::class));

        return str_replace('connector', '', $short) ?: $short;
    }

    public function createProduct(array $productData): array
    {
        $response = $this->request('post', 'products', $productData);
        
        if (isset($response['error'])) {
            return [
                'success' => false,
                'error' => $response['error'],
                'status' => $response['status'] ?? 500,
            ];
        }

        $product = $response['data'] ?? null;
        
        return $product 
            ? [
                'success' => true,
                'product_id' => $product['id'] ?? null,
                'product_url' => $this->getProductUrl($product['id'] ?? null),
                'data' => $product,
            ]
            : ['success' => false, 'error' => 'No product data returned'];
    }

    public function updateProduct(string $productId, array $productData): array
    {
        $response = $this->request('put', "products/{$productId}", $productData);
        
        if (isset($response['error'])) {
            return ['success' => false, 'error' => $response['error']];
        }

        return ['success' => true, 'data' => $response['data'] ?? null];
    }

    public function getProductUrl(string $productId): string
    {
        return "{$this->baseUrl}/products/{$productId}";
    }

    public function connect(string $credentials): bool
    {
        return !empty($this->apiKey);
    }

    public function isConnected(): bool
    {
        return !empty($this->apiKey);
    }

    public function disconnect(): bool
    {
        return true;
    }

    public function testConnection(): array
    {
        return $this->request('get', 'products?limit=1');
    }

    public function searchProducts(string $query, array $filters = []): array
    {
        return $this->getProducts(array_merge(['search' => $query], $filters));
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

    public function getCustomers(array $filters = []): array
    {
        $response = $this->request('get', 'customers', $filters);
        
        if (isset($response['error'])) {
            return [];
        }

        return array_map(fn($customer) => $this->transformCustomer($customer), $response['data'] ?? []);
    }

    public function getCustomer(string $id): ?array
    {
        $response = $this->request('get', "customers/{$id}");
        
        if (isset($response['error'])) {
            return null;
        }

        return $this->transformCustomer($response['data'] ?? null);
    }

    public function getInventory(string $productId): ?array
    {
        $response = $this->request('get', "products/{$productId}/inventory");
        
        if (isset($response['error'])) {
            return null;
        }

        return $response['data'] ?? null;
    }

    public function getAnalytics(array $period, array $metrics): array
    {
        return [];
    }
}