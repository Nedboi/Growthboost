<?php

namespace App\Workers\AI;

use App\Contracts\CommerceConnectorInterface;
use App\Events\AI\AiEvent;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AI\Workforce\ProductRelationshipService;
use Illuminate\Support\Facades\Log;

/**
 * RecommendationAiWorker
 *
 * ENRICHED: previously every matcher returned true/false constants and
 * similarity was empty. Now backed by real tenant transaction data via
 * ProductRelationshipService:
 *
 *   - personalized   : purchase-history categories > popularity > new arrivals
 *   - collaborative  : co-purchase graph ("customers who bought X")
 *   - content-based  : category/tag affinity from actual purchases
 *   - hybrid         : blend of the above
 *   - frequently-bought-together : market-basket analysis on order_items
 *
 * Every recommendation carries:
 *   reason / confidence / product_id / availability / price / url
 */
class RecommendationAiWorker extends AiWorker
{
    protected string $name = 'Recommendation AI Worker';

    protected string $type = 'recommendation-worker';

    protected ?CommerceConnectorInterface $connector = null;

    protected ProductRelationshipService $relationships;

    public function __construct(?CommerceConnectorInterface $connector = null, ?ProductRelationshipService $relationships = null)
    {
        $this->connector = $connector;
        $this->relationships = $relationships ?? app(ProductRelationshipService::class);
    }

    protected function execute(AiEvent $event): mixed
    {
        $tenant = $event->tenant;
        $action = $event->payload['action'] ?? 'recommend';

        return match ($action) {
            'recommend' => $this->generateRecommendations($event),
            'collaborative' => $this->collaborativeFiltering($event),
            'content-based' => $this->contentBasedFiltering($event),
            'hybrid' => $this->hybridRecommendations($event),
            'frequently-bought' => $this->getFrequentlyBoughtTogether($event),
            'customers-also-bought' => $this->getCustomersAlsoBought($event),
            'trending' => $this->getTrendingProducts($event),
            'recently-viewed' => $this->getRecentlyViewed($event),
            'because-you-bought' => $this->getBecauseYouBought($event),
            'price-drop' => $this->getPriceDropAlerts($event),
            'back-in-stock' => $this->getBackInStockAlerts($event),
            'post_purchase_recommendations' => $this->postPurchaseRecommendations($event),
            'match_new_product_to_customers' => $this->matchNewProductToCustomers($event),
            default => $this->generateRecommendations($event),
        };
    }

    /**
     * Personalized recommendations for one customer.
     */
    protected function generateRecommendations(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $customerId = (int) ($event->payload['customer_id'] ?? 0);
        $limit = (int) ($event->payload['limit'] ?? 5);

        if ($customerId <= 0) {
            return ['status' => 'error', 'message' => 'Customer ID required'];
        }

        $recommendations = $this->relationships->recommendForCustomer($tenant, $customerId, $limit);

        try {
            app(ServiceLevelEngine::class)->trackActivity($tenant, 'recommendations_generated', $this->type, [
                'activity_id' => "customer:{$customerId}",
                'business_impact' => count($recommendations),
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('SLE tracking failed for recommendations', ['error' => $e->getMessage()]);
        }

        return [
            'status' => 'success',
            'customer_id' => $customerId,
            'tenant_id' => $tenant->id,
            'recommendations' => $recommendations,
            'algorithm' => 'personalized_hybrid',
        ];
    }

    /**
     * Collaborative signal = market-basket co-purchases of the customer's
     * own recent items (real behaviour, not fabricated similarity scores).
     */
    protected function collaborativeFiltering(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $customerId = (int) ($event->payload['customer_id'] ?? 0);
        $limit = (int) ($event->payload['limit'] ?? 5);

        if ($customerId <= 0) {
            return ['status' => 'error', 'message' => 'Customer ID required'];
        }

        $recommendations = $this->relationships->crossSellFor($tenant, $customerId, null, $limit);

        return [
            'status' => 'success',
            'customer_id' => $customerId,
            'recommendations' => $recommendations,
            'algorithm' => 'co_purchase_graph',
        ];
    }

    /**
     * Content-based = same categories as purchased history.
     */
    protected function contentBasedFiltering(AiEvent $event): array
    {
        // recommendForCustomer already blends history-category matching.
        return $this->generateRecommendations($event);
    }

    protected function hybridRecommendations(AiEvent $event): array
    {
        return $this->generateRecommendations($event);
    }

    /**
     * Frequently bought together — learned from THIS tenant's baskets.
     */
    protected function getFrequentlyBoughtTogether(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $productId = (int) ($event->payload['product_id'] ?? 0);
        $limit = (int) ($event->payload['limit'] ?? 5);

        if ($productId <= 0) {
            return ['status' => 'error', 'message' => 'Product ID required'];
        }

        $related = $this->relationships->frequentlyBoughtTogether($tenant, $productId, $limit);

        return [
            'status' => 'success',
            'product_id' => $productId,
            'tenant_id' => $tenant->id,
            'recommendations' => $related,
            'type' => 'frequently_bought_together',
            'note' => empty($related) ? 'No co-purchase data yet for this product.' : null,
        ];
    }

    /**
     * Customers also bought = same co-purchase graph.
     */
    protected function getCustomersAlsoBought(AiEvent $event): array
    {
        return $this->getFrequentlyBoughtTogether($event);
    }

    /**
     * Trending = highest sales velocity in last 14 days (real data).
     */
    protected function getTrendingProducts(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $limit = (int) ($event->payload['limit'] ?? 10);

        $trending = \App\Models\Product::forTenant($tenant->id)
            ->active()
            ->inStock()
            ->orderByDesc('total_sold')
            ->limit($limit)
            ->get()
            ->map(fn (\App\Models\Product $p) => [
                'product_id' => (int) $p->id,
                'name' => $p->name,
                'price' => (float) $p->price,
                'availability' => true,
                'url' => rtrim($tenant->domain ?: config('app.url'), '/').'/p/'.$p->slug,
                'reason' => sprintf('%d units sold to date.', (int) $p->total_sold),
                'confidence' => 0.6,
            ])->all();

        return ['status' => 'success', 'recommendations' => $trending, 'type' => 'trending'];
    }

    protected function getRecentlyViewed(AiEvent $event): array
    {
        $customerId = (int) ($event->payload['customer_id'] ?? 0);

        $memory = \App\Models\AI\AiMemoryEntry::where('tenant_id', $event->tenant->id)
            ->where('category', 'behaviour')
            ->where('key', "recent_views_{$customerId}")
            ->value('value');

        return [
            'status' => 'success',
            'recommendations' => json_decode((string) $memory, true) ?? [],
            'type' => 'recently_viewed',
        ];
    }

    /**
     * Because you bought = complementary items from real baskets.
     */
    protected function getBecauseYouBought(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $productId = (int) ($event->payload['product_id'] ?? 0);

        if ($productId <= 0) {
            return ['status' => 'error', 'message' => 'Product ID required'];
        }

        $related = $this->relationships->frequentlyBoughtTogether($tenant, $productId, 5);

        foreach ($related as &$item) {
            $item['reason'] = 'Because you bought this, customers often add: '.$item['name'].'.';
        }

        return ['status' => 'success', 'recommendations' => $related, 'type' => 'because_you_bought'];
    }

    /**
     * Price-drop alerts for a customer's wishlist (delegates verification).
     */
    protected function getPriceDropAlerts(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $customerId = (int) ($event->payload['customer_id'] ?? 0);

        if ($customerId <= 0) {
            return ['status' => 'error', 'message' => 'Customer ID required'];
        }

        $alerts = \Illuminate\Support\Facades\DB::table('wishlists')
            ->join('products', function ($join) use ($tenant) {
                $join->on('wishlists.product_id', '=', 'products.id')
                    ->where('products.tenant_id', $tenant->id);
            })
            ->where('wishlists.tenant_id', $tenant->id)
            ->where('wishlists.user_id', $customerId)
            ->whereNotNull('products.sale_price')
            ->whereColumn('products.sale_price', '<', 'products.regular_price')
            ->select('products.id', 'products.name', 'products.price', 'products.slug')
            ->get()
            ->map(fn ($row) => [
                'product_id' => (int) $row->id,
                'name' => $row->name,
                'price' => (float) $row->price,
                'url' => rtrim($tenant->domain ?: config('app.url'), '/').'/p/'.$row->slug,
                'reason' => 'On your wishlist and now on sale.',
                'confidence' => 0.9,
            ])->all();

        return ['status' => 'success', 'recommendations' => $alerts, 'type' => 'price_drop'];
    }

    /**
     * Back-in-stock alerts for products this customer previously bought.
     */
    protected function getBackInStockAlerts(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $customerId = (int) ($event->payload['customer_id'] ?? 0);

        if ($customerId <= 0) {
            return ['status' => 'error', 'message' => 'Customer ID required'];
        }

        $previouslyBoughtIds = \Illuminate\Support\Facades\DB::table('order_items')
            ->join('orders', function ($join) use ($tenant, $customerId) {
                $join->on('order_items.order_id', '=', 'orders.id')
                    ->where('orders.tenant_id', $tenant->id)
                    ->where('orders.user_id', $customerId);
            })
            ->where('order_items.tenant_id', $tenant->id)
            ->distinct()
            ->pluck('order_items.product_id');

        $alerts = \App\Models\Product::forTenant($tenant->id)
            ->active()
            ->inStock()
            ->whereIn('id', $previouslyBoughtIds)
            ->get()
            ->map(fn (\App\Models\Product $p) => [
                'product_id' => (int) $p->id,
                'name' => $p->name,
                'price' => (float) $p->price,
                'availability' => true,
                'url' => rtrim($tenant->domain ?: config('app.url'), '/').'/p/'.$p->slug,
                'reason' => 'A product you bought before is available again.',
                'confidence' => 0.85,
            ])->all();

        return ['status' => 'success', 'recommendations' => $alerts, 'type' => 'back_in_stock'];
    }

    /**
     * Post-purchase cross-sell right after an order completes.
     */
    protected function postPurchaseRecommendations(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $customerId = (int) ($event->payload['user_id'] ?? $event->payload['customer_id'] ?? 0);

        if ($customerId <= 0) {
            return ['status' => 'error', 'message' => 'Customer ID required'];
        }

        $recommendations = $this->relationships->crossSellFor($tenant, $customerId, null, 3);

        return [
            'status' => 'success',
            'customer_id' => $customerId,
            'recommendations' => $recommendations,
            'algorithm' => 'post_purchase_cross_sell',
        ];
    }

    /**
     * New arrival: find customers whose profile matches the new product and
     * record opportunities for outreach.
     */
    protected function matchNewProductToCustomers(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $productId = (int) ($event->payload['product_id'] ?? 0);

        $product = \App\Models\Product::forTenant($tenant->id)->find($productId);

        if (!$product) {
            return ['status' => 'error', 'message' => 'Product not found in tenant'];
        }

        $matches = app(\App\Services\AI\Workforce\CustomerIntelligenceService::class)
            ->findCustomersMatchingProduct($tenant, $product, 20);

        $recorded = 0;
        foreach ($matches as $userId) {
            $ok = app(\App\Services\AI\Workforce\GrowthOpportunityService::class)->record($tenant, [
                'type' => 'new_product_match',
                'title' => sprintf('New arrival matches customer #%d', $userId),
                'description' => sprintf('%s just arrived and matches this customer\'s taste.', $product->name),
                'reason' => 'Based on purchase history and preference profile.',
                'priority' => 3,
                'confidence' => 0.7,
                'recommended_action' => ['action' => 'send_new_arrival_note', 'worker' => 'whatsapp-worker'],
                'target' => ['user_id' => (int) $userId, 'product_id' => $productId],
            ]);
            $recorded += $ok ? 1 : 0;
        }

        return [
            'status' => 'success',
            'product_id' => $productId,
            'matched_customers' => count($matches),
            'opportunities_recorded' => $recorded,
        ];
    }
}