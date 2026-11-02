<?php

namespace App\Connectors;

use App\Contracts\WebsiteConnectorInterface;
use App\Models\ConnectedWebsite;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class GenericRestApiConnector implements WebsiteConnectorInterface
{
    protected ConnectedWebsite $website;

    protected array $config;

    protected ?string $baseUrl;

    protected ?string $apiKey;

    protected ?string $apiSecret;

    protected array $headers = [];

    public function __construct(ConnectedWebsite $website)
    {
        $this->website = $website;
        $this->config = $website->api_credentials ?? [];
        $this->baseUrl = $this->config['base_url'] ?? $website->website_url;
        $this->apiKey = $this->config['api_key'] ?? null;
        $this->apiSecret = $this->config['api_secret'] ?? null;

        $this->headers = $this->config['headers'] ?? [];
        if ($this->apiKey) {
            $this->headers['Authorization'] = "Bearer {$this->apiKey}";
        }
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

        $authEndpoint = $this->config['auth_endpoint'] ?? '/api/auth';

        try {
            $response = Http::withHeaders($this->headers)
                ->timeout(30)
                ->get($this->baseUrl.$authEndpoint);

            return $response->successful();
        } catch (\Exception $e) {
            return false;
        }
    }

    public function publishPost(array $data): array
    {
        $postEndpoint = $this->config['post_endpoint'] ?? '/api/posts';

        try {
            $response = Http::withHeaders($this->headers)
                ->timeout(30)
                ->post($this->baseUrl.$postEndpoint, $data);

            return [
                'status' => $response->successful() ? 'success' : 'error',
                'data' => $response->json(),
                'external_id' => $response->successful() ? ($response->json()['id'] ?? null) : null,
            ];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function publishProduct(array $data): array
    {
        $productEndpoint = $this->config['product_endpoint'] ?? '/api/products';

        try {
            $response = Http::withHeaders($this->headers)
                ->timeout(30)
                ->post($this->baseUrl.$productEndpoint, $data);

            return [
                'status' => $response->successful() ? 'success' : 'error',
                'data' => $response->json(),
                'external_id' => $response->successful() ? ($response->json()['id'] ?? null) : null,
            ];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function updatePost(string $id, array $data): bool
    {
        $postEndpoint = $this->config['post_endpoint'] ?? '/api/posts';
        $updateMethod = $this->config['update_method'] ?? 'PUT';

        try {
            $url = $this->config['update_endpoint_pattern'] ?? ($this->baseUrl.$postEndpoint.'/'.$id);

            $response = Http::withHeaders($this->headers)
                ->timeout(30)
                ->{$updateMethod}($url, $data);

            return $response->successful();
        } catch (\Exception $e) {
            return false;
        }
    }

    public function deletePost(string $id): bool
    {
        $postEndpoint = $this->config['post_endpoint'] ?? '/api/posts';

        try {
            $response = Http::withHeaders($this->headers)
                ->timeout(30)
                ->delete($this->baseUrl.$postEndpoint.'/'.$id);

            return $response->successful();
        } catch (\Exception $e) {
            return false;
        }
    }

    public function syncProducts(): Collection
    {
        $productEndpoint = $this->config['product_endpoint'] ?? '/api/products';

        try {
            $response = Http::withHeaders($this->headers)
                ->timeout(60)
                ->get($this->baseUrl.$productEndpoint);

            if ($response->successful()) {
                return collect($response->json($this->config['product_response_key'] ?? 'data', []));
            }

            return collect([]);
        } catch (\Exception $e) {
            return collect([]);
        }
    }

    public function syncCategories(): Collection
    {
        $categoryEndpoint = $this->config['category_endpoint'] ?? '/api/categories';

        try {
            $response = Http::withHeaders($this->headers)
                ->timeout(60)
                ->get($this->baseUrl.$categoryEndpoint);

            if ($response->successful()) {
                return collect($response->json($this->config['category_response_key'] ?? 'data', []));
            }

            return collect([]);
        } catch (\Exception $e) {
            return collect([]);
        }
    }

    public function syncMedia(): Collection
    {
        $mediaEndpoint = $this->config['media_endpoint'] ?? '/api/media';

        try {
            $response = Http::withHeaders($this->headers)
                ->timeout(60)
                ->get($this->baseUrl.$mediaEndpoint);

            if ($response->successful()) {
                return collect($response->json($this->config['media_response_key'] ?? 'data', []));
            }

            return collect([]);
        } catch (\Exception $e) {
            return collect([]);
        }
    }
}
