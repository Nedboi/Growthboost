<?php

namespace App\Connectors;

use App\Contracts\WebsiteConnectorInterface;
use App\Models\ConnectedWebsite;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class HexacomConnector implements WebsiteConnectorInterface
{
    protected ConnectedWebsite $website;

    protected ?string $baseUrl;

    protected ?string $username;

    protected ?string $password;

    protected ?string $storeId;

    protected ?string $token;

    public function __construct(ConnectedWebsite $website)
    {
        $this->website = $website;
        $credentials = $website->api_credentials ?? [];
        $this->baseUrl = $credentials['base_url'] ?? $website->website_url;
        $this->username = $credentials['username'] ?? null;
        $this->password = $credentials['password'] ?? null;
        $this->storeId = $credentials['store_id'] ?? null;
        $this->token = $credentials['token'] ?? null;
    }

    public function connect(): bool
    {
        return $this->authenticate();
    }

    public function authenticate(): bool
    {
        if (empty($this->baseUrl)) {
            return false;
        }

        // If token exists, try token-based auth
        if ($this->token) {
            return $this->validateToken();
        }

        // Otherwise try username/password auth
        if (empty($this->username) || empty($this->password)) {
            return false;
        }

        try {
            $response = Http::post("{$this->baseUrl}/api/login", [
                'username' => $this->username,
                'password' => $this->password,
            ]);

            if ($response->successful()) {
                $this->token = $response->json('token');

                return true;
            }

            return false;
        } catch (\Exception $e) {
            return false;
        }
    }

    protected function validateToken(): bool
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->token}",
            ])->get("{$this->baseUrl}/api/validate");

            return $response->successful();
        } catch (\Exception $e) {
            return false;
        }
    }

    public function publishPost(array $data): array
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->token}",
                'Content-Type' => 'application/json',
            ])->post("{$this->baseUrl}/api/blog/create", [
                'title' => $data['title'] ?? '',
                'content' => $data['content'] ?? '',
                'excerpt' => $data['excerpt'] ?? '',
                'store_id' => $this->storeId,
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
            // No invented defaults at the boundary: price/sku travel as-is
            // (possibly null) so the remote store — not the connector —
            // decides what is required. Nulls are dropped; empty strings
            // that would fabricate a SKU are never substituted.
            $payload = array_filter([
                'name' => $data['name'] ?? $data['title'] ?? null,
                'description' => $data['description'] ?? null,
                'price' => $data['price'] ?? null,
                'sku' => $data['sku'] ?? null,
                'category_id' => $data['category_id'] ?? $data['category'] ?? null,
                'category' => $data['category'] ?? null,
                'brand' => $data['brand'] ?? null,
                'currency' => $data['currency'] ?? null,
                'images' => $data['images'] ?? [],
                'video' => $data['video'] ?? null,
                'store_id' => $this->storeId,
            ], fn ($v) => $v !== null);

            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->token}",
                'Content-Type' => 'application/json',
            ])->post("{$this->baseUrl}/api/product/create", $payload);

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
                'Authorization' => "Bearer {$this->token}",
                'Content-Type' => 'application/json',
            ])->put("{$this->baseUrl}/api/blog/{$id}", $data);

            return $response->successful();
        } catch (\Exception $e) {
            return false;
        }
    }

    public function deletePost(string $id): bool
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->token}",
            ])->delete("{$this->baseUrl}/api/blog/{$id}");

            return $response->successful();
        } catch (\Exception $e) {
            return false;
        }
    }

    public function syncProducts(): Collection
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->token}",
            ])->get("{$this->baseUrl}/api/products", [
                'store_id' => $this->storeId,
            ]);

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
                'Authorization' => "Bearer {$this->token}",
            ])->get("{$this->baseUrl}/api/categories", [
                'store_id' => $this->storeId,
            ]);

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
                'Authorization' => "Bearer {$this->token}",
            ])->get("{$this->baseUrl}/api/media", [
                'store_id' => $this->storeId,
            ]);

            if ($response->successful()) {
                return collect($response->json('media', []));
            }

            return collect([]);
        } catch (\Exception $e) {
            return collect([]);
        }
    }
}
