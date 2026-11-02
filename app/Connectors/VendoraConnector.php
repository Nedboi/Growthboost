<?php

namespace App\Connectors;

use App\Contracts\WebsiteConnectorInterface;
use App\Models\ConnectedWebsite;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class VendoraConnector implements WebsiteConnectorInterface
{
    protected ConnectedWebsite $website;

    protected ?string $baseUrl;

    protected ?string $apiKey;

    protected ?string $storeId;

    public function __construct(ConnectedWebsite $website)
    {
        $this->website = $website;
        $credentials = $website->api_credentials ?? [];
        $this->baseUrl = $credentials['base_url'] ?? $website->website_url;
        $this->apiKey = $credentials['api_key'] ?? null;
        $this->storeId = $credentials['store_id'] ?? null;
    }

    public function connect(): bool
    {
        return $this->authenticate();
    }

    public function authenticate(): bool
    {
        if (empty($this->baseUrl) || empty($this->apiKey)) {
            return false;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->apiKey}",
                'X-Store-ID' => $this->storeId,
            ])->get("{$this->baseUrl}/api/v2/auth/validate");

            return $response->successful();
        } catch (\Exception $e) {
            return false;
        }
    }

    public function publishPost(array $data): array
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->apiKey}",
                'X-Store-ID' => $this->storeId,
                'Content-Type' => 'application/json',
            ])->post("{$this->baseUrl}/api/v2/content/posts", [
                'title' => $data['title'] ?? '',
                'body' => $data['content'] ?? '',
                'excerpt' => $data['excerpt'] ?? '',
                'status' => $data['status'] ?? 'published',
                'categories' => $data['categories'] ?? [],
                'tags' => $data['tags'] ?? [],
            ]);

            return [
                'status' => $response->successful() ? 'success' : 'error',
                'data' => $response->json(),
            ];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function publishProduct(array $data): array
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->apiKey}",
                'X-Store-ID' => $this->storeId,
                'Content-Type' => 'application/json',
            ])->post("{$this->baseUrl}/api/v2/catalog/products", [
                'name' => $data['title'] ?? '',
                'description' => $data['description'] ?? '',
                'sku' => $data['sku'] ?? '',
                'price' => $data['price'] ?? 0,
                'quantity' => $data['quantity'] ?? 0,
                'categories' => $data['categories'] ?? [],
                'images' => $data['images'] ?? [],
            ]);

            return [
                'status' => $response->successful() ? 'success' : 'error',
                'data' => $response->json(),
            ];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function updatePost(string $id, array $data): bool
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->apiKey}",
                'X-Store-ID' => $this->storeId,
                'Content-Type' => 'application/json',
            ])->put("{$this->baseUrl}/api/v2/content/posts/{$id}", $data);

            return $response->successful();
        } catch (\Exception $e) {
            return false;
        }
    }

    public function deletePost(string $id): bool
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->apiKey}",
                'X-Store-ID' => $this->storeId,
            ])->delete("{$this->baseUrl}/api/v2/content/posts/{$id}");

            return $response->successful();
        } catch (\Exception $e) {
            return false;
        }
    }

    public function syncProducts(): Collection
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->apiKey}",
                'X-Store-ID' => $this->storeId,
            ])->get("{$this->baseUrl}/api/v2/catalog/products");

            if ($response->successful()) {
                return collect($response->json('products', []));
            }

            return collect([]);
        } catch (\Exception $e) {
            return collect([]);
        }
    }

    public function syncCategories(): Collection
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->apiKey}",
                'X-Store-ID' => $this->storeId,
            ])->get("{$this->baseUrl}/api/v2/catalog/categories");

            if ($response->successful()) {
                return collect($response->json('categories', []));
            }

            return collect([]);
        } catch (\Exception $e) {
            return collect([]);
        }
    }

    public function syncMedia(): Collection
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->apiKey}",
                'X-Store-ID' => $this->storeId,
            ])->get("{$this->baseUrl}/api/v2/content/media");

            if ($response->successful()) {
                return collect($response->json('media', []));
            }

            return collect([]);
        } catch (\Exception $e) {
            return collect([]);
        }
    }
}
