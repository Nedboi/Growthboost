<?php

namespace App\Workers\AI;

use App\Contracts\CommerceConnectorInterface;
use App\Events\AI\AiEvent;
use App\Models\AI\AiMemoryBank;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AI\Workforce\ProductRelationshipService;
use Illuminate\Support\Facades\Log;

class UpsellAiWorker extends AiWorker
{
    protected string $name = 'Upsell AI Worker';

    protected string $type = 'upsell-worker';

    protected ?CommerceConnectorInterface $connector = null;

    protected AiMemoryBank $memoryBank;

    protected ProductRelationshipService $relationships;

    public function __construct(?CommerceConnectorInterface $connector = null, ?ProductRelationshipService $relationships = null)
    {
        $this->connector = $connector;
        $this->relationships = $relationships ?? app(ProductRelationshipService::class);
        $this->memoryBank = new AiMemoryBank;
    }

    protected function execute(AiEvent $event): mixed
    {
        $action = $event->payload['action'] ?? 'upsell';

        return match ($action) {
            'upsell' => $this->generateUpsell($event),
            'bundle' => $this->createBundle($event),
            'warranty' => $this->suggestWarranty($event),
            'subscription' => $this->suggestSubscription($event),
            'premium' => $this->suggestPremium($event),
            default => $this->generateUpsell($event),
        };
    }

    /**
     * ENRICHED: upsells now come from tenant transaction data (same-category,
     * higher-priced, in-stock alternatives ranked by real popularity) instead
     * of generic connector scans. Every item carries reason/confidence/url.
     */
    protected function generateUpsell(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $productId = (int) ($event->payload['product_id'] ?? 0);
        $customerId = (int) ($event->payload['customer_id'] ?? 0);

        if ($productId <= 0) {
            return ['status' => 'error', 'message' => 'Product ID required'];
        }

        if (! \App\Models\Product::forTenant($tenant->id)->find($productId)) {
            return ['status' => 'error', 'message' => 'Product not found in tenant'];
        }

        $upsells = $this->relationships->upsellFor($tenant, $productId, 3);

        try {
            app(ServiceLevelEngine::class)->trackActivity($tenant, 'upsell_opportunities', $this->type, [
                'activity_id' => "product:{$productId}",
                'business_impact' => count($upsells),
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('SLE tracking failed for upsell', ['error' => $e->getMessage()]);
        }

        return [
            'status' => 'success',
            'product_id' => $productId,
            'tenant_id' => $tenant->id,
            'upsells' => $upsells,
            'confidence' => $this->calculateConfidence($upsells),
            'note' => empty($upsells) ? 'No higher-tier in-stock alternative found in this category.' : null,
        ];
    }

    /**
     * ENRICHED: bundles are built from REAL co-purchase relationships
     * (market-basket analysis), falling back to same-category items.
     */
    protected function createBundle(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $productId = (int) ($event->payload['product_id'] ?? 0);
        $bundleName = $event->payload['bundle_name'] ?? 'Special Bundle';
        $discount = (float) ($event->payload['discount_percent'] ?? 10);

        $productModel = \App\Models\Product::forTenant($tenant->id)->find($productId);
        if (! $productModel) {
            return ['status' => 'error', 'message' => 'Product not found in tenant'];
        }

        // Real co-purchases first; fall back to same-category bestsellers.
        $complementary = $this->relationships->frequentlyBoughtTogether($tenant, $productId, 3);

        if (empty($complementary)) {
            $complementary = \App\Models\Product::forTenant($tenant->id)
                ->active()
                ->inStock()
                ->where('id', '!=', $productId)
                ->when($productModel->category, fn ($q) => $q->where('category', $productModel->category))
                ->orderByDesc('total_sold')
                ->limit(2)
                ->get()
                ->map(fn (\App\Models\Product $p) => [
                    'product_id' => (int) $p->id,
                    'name' => $p->name,
                    'price' => (float) $p->price,
                    'url' => rtrim($tenant->domain ?: config('app.url'), '/').'/p/'.$p->slug,
                    'reason' => 'Pairs well from the same range.',
                    'confidence' => 0.4,
                ])->all();
        }

        $originalPrice = (float) $productModel->price + array_sum(array_column($complementary, 'price'));

        return [
            'status' => 'success',
            'tenant_id' => $tenant->id,
            'bundle' => [
                'name' => $bundleName,
                'anchor_product' => [
                    'product_id' => $productId,
                    'name' => $productModel->name,
                    'price' => (float) $productModel->price,
                ],
                'products' => $complementary,
                'original_price' => round($originalPrice, 2),
                'discounted_price' => round($originalPrice * (1 - $discount / 100), 2),
                'discount_percent' => $discount,
                'basis' => empty($complementary) ? 'none' : 'transaction_history',
            ],
        ];
    }

    protected function suggestWarranty(AiEvent $event): array
    {
        $productId = $event->payload['product_id'] ?? null;
        $product = $this->connectorProduct((int) $productId);

        if (! $product) {
            return ['status' => 'error', 'message' => 'Product not found'];
        }

        $warrantyOptions = [
            '1_year' => $product['price'] * 0.05,
            '2_year' => $product['price'] * 0.08,
            '3_year' => $product['price'] * 0.11,
            'lifetime' => $product['price'] * 0.15,
        ];

        return [
            'status' => 'success',
            'product_id' => $productId,
            'warranty_options' => $warrantyOptions,
            'recommended' => '2_year',
        ];
    }

    protected function suggestSubscription(AiEvent $event): array
    {
        $productId = $event->payload['product_id'] ?? null;
        $product = $this->connectorProduct((int) $productId);

        if (! $product) {
            return ['status' => 'error', 'message' => 'Product not found'];
        }

        $subscriptionOptions = [
            'monthly' => $product['price'] * 0.8,
            'quarterly' => $product['price'] * 0.75,
            'annual' => $product['price'] * 0.6,
        ];

        return [
            'status' => 'success',
            'product_id' => $productId,
            'subscription_options' => $subscriptionOptions,
            'recommended' => 'annual',
        ];
    }

    protected function suggestPremium(AiEvent $event): array
    {
        $productId = $event->payload['product_id'] ?? null;
        $product = $this->connectorProduct((int) $productId);

        if (! $product) {
            return ['status' => 'error', 'message' => 'Product not found'];
        }

        $premiumAlternatives = $this->findPremiumAlternatives($product);

        return [
            'status' => 'success',
            'product_id' => $productId,
            'premium_alternatives' => $premiumAlternatives,
        ];
    }

    protected function findUpsellProducts(array $product, ?string $customerId): array
    {
        // Retained for backward compatibility; primary path is now
        // ProductRelationshipService::upsellFor() via generateUpsell().
        $upsells = [];
        $products = $this->connectorProducts();

        $currentPrice = $product['price'] ?? 0;
        $priceThreshold = $currentPrice * 1.2;

        foreach ($products as $candidate) {
            if ($this->isUpsellCandidate($product, $candidate, $priceThreshold)) {
                $upsells[] = $candidate;
            }
        }

        return array_slice($upsells, 0, 5);
    }

    protected function findComplementaryProducts(array $product): array
    {
        $complementary = [];
        $products = $this->connectorProducts();

        foreach ($products as $candidate) {
            if ($this->areComplements($product, $candidate)) {
                $complementary[] = $candidate;
            }
        }

        return array_slice($complementary, 0, 3);
    }

    protected function findPremiumAlternatives(array $product): array
    {
        $premiums = [];
        $products = $this->connectorProducts();

        $currentCategory = $product['categories'][0] ?? null;

        foreach ($products as $candidate) {
            if ($this->isPremiumUpgrade($product, $candidate, $currentCategory)) {
                $premiums[] = $candidate;
            }
        }

        return array_slice($premiums, 0, 3);
    }

    protected function isUpsellCandidate(array $product, array $candidate, float $priceThreshold): bool
    {
        $candidatePrice = $candidate['price'] ?? 0;

        if ($candidatePrice <= $priceThreshold || $candidatePrice <= $product['price'] ?? 0) {
            return false;
        }

        if (! empty($product['categories']) && ! empty($candidate['categories'])) {
            foreach ($product['categories'] as $category) {
                if (in_array($category, $candidate['categories'] ?? [])) {
                    return true;
                }
            }
        }

        return false;
    }

    protected function areComplements(array $product, array $candidate): bool
    {
        if ($product['id'] === $candidate['id']) {
            return false;
        }

        if (! empty($product['categories']) && ! empty($candidate['categories'])) {
            foreach ($product['categories'] as $category) {
                if (in_array($category, $candidate['categories'] ?? [])) {
                    return false;
                }
            }
        }

        return $this->areRelatedProducts($product, $candidate);
    }

    protected function isPremiumUpgrade(array $product, array $candidate, ?string $category): bool
    {
        $candidatePrice = $candidate['price'] ?? 0;
        $productPrice = $product['price'] ?? 0;

        if ($candidatePrice <= $productPrice) {
            return false;
        }

        if ($category && isset($candidate['categories']) && in_array($category, $candidate['categories'])) {
            return true;
        }

        return false;
    }

    protected function areRelatedProducts(array $product1, array $product2): bool
    {
        $tags1 = $product1['tags'] ?? [];
        $tags2 = $product2['tags'] ?? [];

        foreach ($tags1 as $tag) {
            if (in_array($tag, $tags2)) {
                return true;
            }
        }

        return false;
    }

    protected function calculateConfidence(array $upsells): float
    {
        if (empty($upsells)) {
            return 0;
        }

        $score = 0;
        foreach ($upsells as $upsell) {
            $score += $upsell['ai_confidence'] ?? 0.5;
        }

        return $score / count($upsells);
    }

    protected function calculateOriginalPrice(array $product, array $complementary): float
    {
        $total = $product['price'] ?? 0;
        foreach ($complementary as $item) {
            $total += $item['price'] ?? 0;
        }

        return $total;
    }

    protected function calculateDiscountedPrice(array $product, array $complementary, float $discount): float
    {
        $original = $this->calculateOriginalPrice($product, $complementary);

        return $original * (1 - $discount / 100);
    }
}
