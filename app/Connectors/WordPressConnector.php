<?php

namespace App\Connectors;

use App\Contracts\WebsiteConnectorInterface;
use App\Models\ConnectedWebsite;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class WordPressConnector implements WebsiteConnectorInterface
{
    protected ConnectedWebsite $website;

    protected ?string $apiUrl;

    protected ?string $username;

    protected ?string $applicationPassword;

    protected ?string $token;

    public function __construct(ConnectedWebsite $website)
    {
        $this->website = $website;
        $credentials = $website->api_credentials ?? [];
        $this->apiUrl = rtrim($credentials['api_url'] ?? '', '/');
        $this->username = $credentials['username'] ?? null;
        $this->applicationPassword = $credentials['application_password'] ?? null;
        $this->token = $credentials['token'] ?? null;
    }

    protected function getAuthHeaders(): array
    {
        $headers = [];

        if ($this->token) {
            $headers['Authorization'] = "Bearer {$this->token}";
        } elseif ($this->username && $this->applicationPassword) {
            $credentials = base64_encode("{$this->username}:{$this->applicationPassword}");
            $headers['Authorization'] = "Basic {$credentials}";
        }

        return $headers;
    }

    public function connect(): bool
    {
        return $this->authenticate();
    }

    public function authenticate(): bool
    {
        if (empty($this->apiUrl)) {
            return false;
        }

        try {
            $response = Http::withHeaders($this->getAuthHeaders())
                ->get("{$this->apiUrl}/wp-json/wp/v2/users/me");

            if ($response->successful()) {
                $this->website->markAsConnected();
                return true;
            }

            $this->website->markAsError($response->body());
            return false;
        } catch (\Exception $e) {
            $this->website->markAsError($e->getMessage());
            return false;
        }
    }

    public function publishPost(array $data): array
    {
        try {
            $response = Http::withHeaders($this->getAuthHeaders())
                ->post("{$this->apiUrl}/wp-json/wp/v2/posts", [
                    'title' => $data['title'] ?? '',
                    'content' => $data['content'] ?? '',
                    'excerpt' => $data['excerpt'] ?? '',
                    'status' => $data['status'] ?? 'publish',
                    'categories' => $data['categories'] ?? [],
                    'tags' => $data['tags'] ?? [],
                    'featured_media' => $data['featured_media_id'] ?? null,
                ]);

            if ($response->successful()) {
                $result = $response->json();
                $this->website->update(['last_sync_at' => now()]);
                return [
                    'status' => 'success',
                    'data' => $result,
                    'external_id' => $result['id'] ?? null,
                ];
            }

            $this->website->markAsError($response->body());
            return ['status' => 'error', 'message' => $response->body()];
        } catch (\Exception $e) {
            $this->website->markAsError($e->getMessage());
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function publishProduct(array $data): array
    {
        try {
            $response = Http::withHeaders($this->getAuthHeaders())
                ->post("{$this->apiUrl}/wp-json/wp/v2/products", [
                    'title' => $data['title'] ?? '',
                    'content' => $data['description'] ?? '',
                    'excerpt' => $data['excerpt'] ?? '',
                    'status' => $data['status'] ?? 'publish',
                    'regular_price' => $data['price'] ?? '0',
                    'sku' => $data['sku'] ?? null,
                    'categories' => $data['categories'] ?? [],
                ]);

            if ($response->successful()) {
                $result = $response->json();
                $this->website->update(['last_sync_at' => now()]);
                return [
                    'status' => 'success',
                    'data' => $result,
                    'external_id' => $result['id'] ?? null,
                ];
            }

            $this->website->markAsError($response->body());
            return ['status' => 'error', 'message' => $response->body()];
        } catch (\Exception $e) {
            $this->website->markAsError($e->getMessage());
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function updatePost(string $id, array $data): bool
    {
        try {
            $response = Http::withHeaders($this->getAuthHeaders())
                ->post("{$this->apiUrl}/wp-json/wp/v2/posts/{$id}", $data);

            if ($response->successful()) {
                $this->website->update(['last_sync_at' => now()]);
                return true;
            }

            $this->website->markAsError($response->body());
            return false;
        } catch (\Exception $e) {
            $this->website->markAsError($e->getMessage());
            return false;
        }
    }

    public function deletePost(string $id): bool
    {
        try {
            $response = Http::withHeaders($this->getAuthHeaders())
                ->delete("{$this->apiUrl}/wp-json/wp/v2/posts/{$id}?force=true");

            if ($response->successful()) {
                return true;
            }

            return false;
        } catch (\Exception $e) {
            return false;
        }
    }

    public function syncProducts(): Collection
    {
        try {
            $response = Http::withHeaders($this->getAuthHeaders())
                ->get("{$this->apiUrl}/wp-json/wp/v2/products", [
                    'per_page' => 100,
                    'page' => 1,
                ]);

            if ($response->successful()) {
                $products = collect($response->json());
                $this->website->update(['last_sync_at' => now()]);
                return $products;
            }

            $this->website->markAsError($response->body());
            return collect([]);
        } catch (\Exception $e) {
            $this->website->markAsError($e->getMessage());
            return collect([]);
        }
    }

    public function syncCategories(): Collection
    {
        try {
            $response = Http::withHeaders($this->getAuthHeaders())
                ->get("{$this->apiUrl}/wp-json/wp/v2/categories", [
                    'per_page' => 100,
                ]);

            if ($response->successful()) {
                return collect($response->json());
            }

            return collect([]);
        } catch (\Exception $e) {
            return collect([]);
        }
    }

    public function syncMedia(): Collection
    {
        try {
            $response = Http::withHeaders($this->getAuthHeaders())
                ->get("{$this->apiUrl}/wp-json/wp/v2/media", [
                    'per_page' => 100,
                ]);

            if ($response->successful()) {
                return collect($response->json());
            }

            return collect([]);
        } catch (\Exception $e) {
            return collect([]);
        }
    }
}
