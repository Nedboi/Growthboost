<?php

namespace App\Connectors;

use App\Contracts\CommerceConnectorInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

abstract class BaseCommerceConnector implements CommerceConnectorInterface
{
    protected string $name;
    protected string $baseUrl;
    protected ?string $token = null;
    protected bool $connected = false;
    protected int $timeout = 30;
    protected string $apiVersion = 'v1';

    protected array $supportedMethods = [
        'createStore',
        'createProduct',
        'updateProduct',
        'deleteProduct',
        'getProducts',
        'getOrders',
        'getCustomers',
        'getInventory',
        'searchProducts',
        'getAnalytics',
        'getProductUrl',
    ];

    public function connect(string $credentials): bool
    {
        try {
            $data = json_decode($credentials, true);

            if (!$data) {
                Log::error('Invalid credentials format for ' . $this->name);
                return false;
            }

            $this->baseUrl = rtrim($data['base_url'], '/');
            $this->token = $data['token'] ?? $data['api_key'] ?? null;

            return $this->testConnection()['success'];
        } catch (\Throwable $e) {
            Log::error('Connection failed for ' . $this->name, [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function isConnected(): bool
    {
        return $this->connected;
    }

    public function disconnect(): bool
    {
        $this->connected = false;
        $this->token = null;
        return true;
    }

    public function testConnection(): array
    {
        try {
            $response = $this->makeRequest('GET', '/api/' . $this->apiVersion . '/status');

            if ($response['success']) {
                $this->connected = true;

                return [
                    'success' => true,
                    'message' => 'Connected successfully',
                    'platform' => $this->name,
                    'version' => $response['data']['version'] ?? 'unknown',
                ];
            }

            return [
                'success' => false,
                'message' => 'Connection failed: ' . $response['error'],
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Connection error: ' . $e->getMessage(),
            ];
        }
    }

    protected function makeRequest(string $method, string $url, array $data = []): array
    {
        try {
            $headers = [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ];

            if ($this->token) {
                $headers['Authorization'] = 'Bearer ' . $this->token;
            }

            $response = Http::timeout($this->timeout)
                ->withHeaders($headers)
                ->{$method}( $this->baseUrl . $url, $data);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'data' => $response->json(),
                    'status' => $response->status(),
                ];
            }

            return [
                'success' => false,
                'error' => $response->body(),
                'status' => $response->status(),
            ];
        } catch (\Throwable $e) {
            Log::error('HTTP Request failed', [
                'method' => $method,
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    protected function transformProduct(array $product): array
    {
        return [
            'id' => $product['id'] ?? $product['_id'] ?? null,
            'title' => $product['title'] ?? $product['name'] ?? $product['productTitle'] ?? '',
            'description' => $product['description'] ?? '',
            'sku' => $product['sku'] ?? $product['SKU'] ?? null,
            'price' => $product['price'] ?? 0,
            'regular_price' => $product['regular_price'] ?? $product['price'] ?? 0,
            'sale_price' => $product['sale_price'] ?? $product['salePrice'] ?? null,
            'currency' => $product['currency'] ?? 'USD',
            'inventory' => $product['inventory'] ?? $product['stock_quantity'] ?? 0,
            'images' => $product['images'] ?? [],
            'variants' => $product['variants'] ?? [],
            'categories' => $product['categories'] ?? [],
            'tags' => $product['tags'] ?? [],
            'status' => $product['status'] ?? 'active',
            'published_at' => $product['published_at'] ?? $product['publishedAt'] ?? now(),
        ];
    }

    protected function transformOrder(array $order): array
    {
        return [
            'id' => $order['id'] ?? $order['_id'] ?? null,
            'order_number' => $order['order_number'] ?? $order['orderId'] ?? '',
            'customer_id' => $order['customer_id'] ?? $order['customerId'] ?? null,
            'customer_name' => $order['customer_name'] ?? $order['customerName'] ?? '',
            'total' => $order['total'] ?? $order['total_amount'] ?? 0,
            'currency' => $order['currency'] ?? 'USD',
            'items' => $order['items'] ?? $order['line_items'] ?? [],
            'status' => $order['status'] ?? 'pending',
            'created_at' => $order['created_at'] ?? $order['createdAt'] ?? now(),
            'updated_at' => $order['updated_at'] ?? $order['updatedAt'] ?? now(),
        ];
    }

    protected function transformCustomer(array $customer): array
    {
        return [
            'id' => $customer['id'] ?? $customer['_id'] ?? null,
            'email' => $customer['email'] ?? null,
            'name' => $customer['name'] ?? $customer['first_name'] ?? '',
            'first_name' => $customer['first_name'] ?? '',
            'last_name' => $customer['last_name'] ?? '',
            'phone' => $customer['phone'] ?? null,
            'created_at' => $customer['created_at'] ?? $customer['createdAt'] ?? now(),
            'total_orders' => $customer['total_orders'] ?? 0,
            'total_spent' => $customer['total_spent'] ?? 0,
        ];
    }

    protected function handleResponse(array $response): array
    {
        if (isset($response['data'])) {
            return $response['data'];
        }

        return $response['data'] ?? $response['error'] ?? 'Unknown error';
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getName(): string
    {
        return $this->name;
    }
}