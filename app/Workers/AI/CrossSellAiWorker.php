<?php

namespace App\Workers\AI;

use App\Contracts\CommerceConnectorInterface;
use App\Events\AI\AiEvent;
use App\Models\AI\AiMemoryBank;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AI\Workforce\ProductRelationshipService;
use Illuminate\Support\Facades\Log;

class CrossSellAiWorker extends AiWorker
{
    protected string $name = 'Cross Sell AI Worker';

    protected string $type = 'cross-sell-worker';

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
        $action = $event->payload['action'] ?? 'crosssell';

        return match ($action) {
            'crosssell' => $this->generateCrossSells($event),
            'learn_relationships' => $this->generateCrossSells($event),
            'track_outcome' => $this->trackOutcome($event),
            'category' => $this->getByCategory($event),
            'complement' => $this->getComplementary($event),
            'accessory' => $this->getAccessories($event),
            default => $this->generateCrossSells($event),
        };
    }

    /**
     * ENRICHED: cross-sells are learned from THIS tenant's order baskets
     * (market-basket analysis) instead of hard-coded product pairs.
     * Tracks recommendation_shown for outcome measurement.
     */
    protected function generateCrossSells(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $productId = (int) ($event->payload['product_id'] ?? 0);
        $customerId = (int) ($event->payload['customer_id'] ?? 0);

        if ($productId <= 0 && $customerId <= 0) {
            return ['status' => 'error', 'message' => 'Product ID or Customer ID required'];
        }

        // Customer-centric: what complements what they actually buy.
        if ($customerId > 0) {
            $crossSells = $this->relationships->crossSellFor($tenant, $customerId, $productId ?: null, 5);
        } else {
            // Verify the product belongs to this tenant.
            if (! \App\Models\Product::forTenant($tenant->id)->find($productId)) {
                return ['status' => 'error', 'message' => 'Product not found in tenant'];
            }

            $crossSells = $this->relationships->frequentlyBoughtTogether($tenant, $productId, 5);
        }

        try {
            app(ServiceLevelEngine::class)->trackActivity($tenant, 'cross_sell_opportunities', $this->type, [
                'activity_id' => "product:{$productId}:customer:{$customerId}",
                'business_impact' => count($crossSells),
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('SLE tracking failed for cross-sell', ['error' => $e->getMessage()]);
        }

        return [
            'status' => 'success',
            'product_id' => $productId ?: null,
            'customer_id' => $customerId ?: null,
            'tenant_id' => $tenant->id,
            'cross_sells' => $crossSells,
            'confidence' => $this->calculateConfidence($crossSells),
            'basis' => 'tenant_transaction_history',
            'note' => empty($crossSells) ? 'No co-purchase data yet; relationships will be learned as orders accumulate.' : null,
        ];
    }

    /**
     * Outcome tracking hook (Phase 9): record shown/clicked/accepted/rejected.
     */
    protected function trackOutcome(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $outcome = (string) ($event->payload['outcome'] ?? 'shown');
        $productId = (int) ($event->payload['product_id'] ?? 0);
        $customerId = (int) ($event->payload['customer_id'] ?? 0);

        \Illuminate\Support\Facades\DB::table('ai_learning_records')->insert([
            'uid' => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id' => $tenant->id,
            'event_type' => "recommendation_{$outcome}",
            'event_data' => json_encode([
                'worker' => $this->type,
                'product_id' => $productId,
                'customer_id' => $customerId,
                'revenue' => (float) ($event->payload['revenue'] ?? 0),
            ]),
            'action_type' => $outcome,
            'outcome_score_before' => '0',
            'outcome_score_after' => (string) ($event->payload['revenue'] ?? 0),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['status' => 'success', 'tracked' => $outcome];
    }

    protected function getByCategory(AiEvent $event): array
    {
        $productId = $event->payload['product_id'] ?? null;
        $category = $event->payload['category'] ?? null;
        $limit = $event->payload['limit'] ?? 5;

        if (! $productId && ! $category) {
            return ['status' => 'error', 'message' => 'Product ID or category required'];
        }

        $products = $this->connectorProducts();
        $filtered = [];

        foreach ($products as $product) {
            if ($category) {
                if (in_array($category, $product['categories'] ?? [])) {
                    $filtered[] = $product;
                }
            } else {
                $currentProduct = $this->connectorProduct((int) $productId);
                if ($currentProduct && ! empty($currentProduct['categories'])) {
                    foreach ($currentProduct['categories'] as $cat) {
                        if (in_array($cat, $product['categories'] ?? [])) {
                            $filtered[] = $product;
                            break;
                        }
                    }
                }
            }
        }

        return [
            'status' => 'success',
            'cross_sells' => array_slice($filtered, 0, $limit),
            'type' => 'category_based',
        ];
    }

    protected function getComplementary(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $productId = (int) ($event->payload['product_id'] ?? 0);
        $limit = (int) ($event->payload['limit'] ?? 5);

        if ($productId <= 0) {
            return ['status' => 'error', 'message' => 'Product ID required'];
        }

        if (! \App\Models\Product::forTenant($tenant->id)->find($productId)) {
            return ['status' => 'error', 'message' => 'Product not found in tenant'];
        }

        // Real baskets first.
        $complementary = $this->relationships->frequentlyBoughtTogether($tenant, $productId, $limit);

        return [
            'status' => 'success',
            'tenant_id' => $tenant->id,
            'cross_sells' => $complementary,
            'type' => 'complementary_transaction_based',
        ];
    }

    protected function getAccessories(AiEvent $event): array
    {
        $productId = $event->payload['product_id'] ?? null;
        $limit = $event->payload['limit'] ?? 5;

        if (! $productId) {
            return ['status' => 'error', 'message' => 'Product ID required'];
        }

        $product = $this->connectorProduct((int) $productId);
        if (! $product) {
            return ['status' => 'error', 'message' => 'Product not found'];
        }

        $accessories = $this->findAccessories($product);

        return [
            'status' => 'success',
            'cross_sells' => array_slice($accessories, 0, $limit),
            'type' => 'accessories',
        ];
    }

    protected function findCrossSellProducts(array $product, ?string $customerId): array
    {
        $crossSells = [];
        $products = $this->connectorProducts();

        foreach ($products as $candidate) {
            if ($this->isCrossSellCandidate($product, $candidate)) {
                $crossSells[] = $candidate;
            }
        }

        return array_slice($crossSells, 0, 5);
    }

    protected function findComplementaryItems(array $product): array
    {
        $complementary = [];
        $products = $this->connectorProducts();

        foreach ($products as $candidate) {
            if ($this->areComplementaryItems($product, $candidate)) {
                $complementary[] = $candidate;
            }
        }

        return $complementary;
    }

    protected function findAccessories(array $product): array
    {
        $accessories = [];
        $products = $this->connectorProducts();

        foreach ($products as $candidate) {
            if ($this->isAccessoryFor($product, $candidate)) {
                $accessories[] = $candidate;
            }
        }

        return $accessories;
    }

    protected function isCrossSellCandidate(array $product, array $candidate): bool
    {
        if ($product['id'] === $candidate['id']) {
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

    protected function areComplementaryItems(array $product1, array $product2): bool
    {
        if ($product1['id'] === $product2['id']) {
            return false;
        }

        $tags1 = $product1['tags'] ?? [];
        $tags2 = $product2['tags'] ?? [];

        $complementaryPairs = [
            ['printer', 'ink'],
            ['rice', 'oil'],
            ['phone', 'case'],
            ['laptop', 'bag'],
            ['shoes', 'socks'],
            ['coffee', 'mug'],
            ['camera', 'memory_card'],
            ['tablet', 'stylus'],
        ];

        foreach ($complementaryPairs as $pair) {
            if ((in_array($pair[0], $tags1) && in_array($pair[1], $tags2)) ||
                (in_array($pair[1], $tags1) && in_array($pair[0], $tags2))) {
                return true;
            }
        }

        return false;
    }

    protected function isAccessoryFor(array $product, array $candidate): bool
    {
        $accessoryKeywords = ['case', 'cover', 'bag', 'protector', 'charger', 'cable', 'adapter', 'stand', 'holder'];

        $candidateTags = $candidate['tags'] ?? [];
        $candidateName = strtolower($candidate['name'] ?? '');

        foreach ($accessoryKeywords as $keyword) {
            if (str_contains($candidateName, $keyword)) {
                return true;
            }
        }

        return false;
    }

    protected function calculateConfidence(array $crossSells): float
    {
        if (empty($crossSells)) {
            return 0;
        }

        $score = 0;
        foreach ($crossSells as $crossSell) {
            $score += $crossSell['ai_confidence'] ?? 0.5;
        }

        return $score / count($crossSells);
    }
}
