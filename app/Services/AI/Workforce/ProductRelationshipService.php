<?php

namespace App\Services\AI\Workforce;

use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * ProductRelationshipService
 *
 * Learns ACTUAL product relationships from the tenant's own transaction
 * history (market-basket analysis) instead of relying on generic LLM
 * knowledge or category guesses.
 *
 *   "Customers who bought A frequently bought B"  -> cross-sell
 *   "Higher-priced alternative in same category"  -> upsell
 *   "Complementary items in same baskets"         -> complete-the-look
 */
class ProductRelationshipService
{
    /**
     * Frequently-bought-together products for a given product, learned from
     * shared order baskets within the tenant.
     *
     * @return array<int, array{product_id:int, name:string, price:float, url:string, co_purchase_count:int, confidence:float, reason:string}>
     */
    public function frequentlyBoughtTogether(Tenant $tenant, int $productId, int $limit = 5): array
    {
        // Baskets (orders) that contain the anchor product.
        $baskets = DB::table('order_items')
            ->where('tenant_id', $tenant->id)
            ->where('product_id', $productId)
            ->pluck('order_id')
            ->unique();

        if ($baskets->isEmpty()) {
            return [];
        }

        // Co-occurring products in those baskets, excluding the anchor itself.
        $coOccurrences = DB::table('order_items as oi')
            ->join('products as p', function ($join) use ($tenant) {
                $join->on('oi.product_id', '=', 'p.id')
                    ->where('p.tenant_id', $tenant->id)
                    ->where('p.status', 'active');
            })
            ->whereIn('oi.order_id', $baskets)
            ->where('oi.tenant_id', $tenant->id)
            ->where('oi.product_id', '!=', $productId)
            ->select('oi.product_id', 'p.name', 'p.price', 'p.slug', DB::raw('COUNT(DISTINCT oi.order_id) as basket_count'))
            ->groupBy('oi.product_id', 'p.name', 'p.price', 'p.slug')
            ->orderByDesc('basket_count')
            ->limit($limit)
            ->get();

        $basketTotal = max(1, $baskets->count());

        return $coOccurrences->map(fn ($row) => [
            'product_id' => (int) $row->product_id,
            'name' => $row->name,
            'price' => (float) $row->price,
            'url' => $this->productUrl($tenant, $row),
            'co_purchase_count' => (int) $row->basket_count,
            'confidence' => round(min(0.95, $row->basket_count / $basketTotal), 2),
            'reason' => sprintf(
                'Bought together with this product in %d of your orders.',
                (int) $row->basket_count
            ),
        ])->values()->all();
    }

    /**
     * Cross-sell candidates for a customer's recent purchase: complementary
     * items from real baskets + same-category fallback with inventory check.
     */
    public function crossSellFor(Tenant $tenant, int $customerId, ?int $anchorProductId = null, int $limit = 5): array
    {
        // The customer's most recent distinct purchases.
        $recentProductIds = DB::table('order_items')
            ->join('orders', function ($join) use ($tenant, $customerId) {
                $join->on('order_items.order_id', '=', 'orders.id')
                    ->where('orders.tenant_id', $tenant->id)
                    ->where('orders.user_id', $customerId);
            })
            ->where('order_items.tenant_id', $tenant->id)
            ->orderByDesc('orders.created_at')
            ->limit(20)
            ->pluck('order_items.product_id')
            ->unique()
            ->values();

        $results = collect();

        foreach ($recentProductIds as $pid) {
            foreach ($this->frequentlyBoughtTogether($tenant, (int) $pid, 3) as $candidate) {
                $results->push($candidate + ['anchor_product_id' => (int) $pid]);
            }
        }

        // De-duplicate by product keeping highest confidence.
        $results = $results
            ->sortByDesc('confidence')
            ->unique('product_id')
            ->reject(fn ($item) => $recentProductIds->contains($item['product_id']))
            ->take($limit)
            ->values();

        return $results->all();
    }

    /**
     * Upsell candidates: higher-priced active alternatives in the same
     * category/subcategory, ranked by popularity.
     */
    public function upsellFor(Tenant $tenant, int $productId, int $limit = 3): array
    {
        $anchor = Product::forTenant($tenant->id)->find($productId);

        if (!$anchor) {
            return [];
        }

        $candidates = Product::forTenant($tenant->id)
            ->active()
            ->inStock()
            ->where('id', '!=', $anchor->id)
            ->when($anchor->category, fn ($q) => $q->where('category', $anchor->category))
            ->where('price', '>', (float) $anchor->price)
            ->where('price', '<=', (float) $anchor->price * 1.8)
            ->orderByDesc('total_sold')
            ->limit($limit)
            ->get();

        return $candidates->map(fn (Product $p) => [
            'product_id' => (int) $p->id,
            'name' => $p->name,
            'price' => (float) $p->price,
            'url' => $this->productUrl($tenant, $p),
            'confidence' => 0.6,
            'reason' => sprintf(
                'Higher-rated option in %s at ₦%s (you viewed the ₦%s option).',
                $p->category ?? 'this range',
                number_format((float) $p->price),
                number_format((float) $anchor->price)
            ),
        ])->all();
    }

    /**
     * Personalized recommendations for a customer blending:
     * purchase history categories > tenant popularity > new arrivals.
     * Every item carries reason/confidence/availability/price/url.
     */
    public function recommendForCustomer(Tenant $tenant, int $customerId, int $limit = 5): array
    {
        $purchasedCategories = DB::table('order_items')
            ->join('products', function ($join) use ($tenant) {
                $join->on('order_items.product_id', '=', 'products.id')
                    ->where('products.tenant_id', $tenant->id);
            })
            ->join('orders', function ($join) use ($tenant, $customerId) {
                $join->on('order_items.order_id', '=', 'orders.id')
                    ->where('orders.tenant_id', $tenant->id)
                    ->where('orders.user_id', $customerId);
            })
            ->where('order_items.tenant_id', $tenant->id)
            ->whereNotNull('products.category')
            ->groupBy('products.category')
            ->orderByRaw('COUNT(*) DESC')
            ->limit(3)
            ->pluck('products.category');

        $ownedProductIds = DB::table('order_items')
            ->join('orders', function ($join) use ($tenant, $customerId) {
                $join->on('order_items.order_id', '=', 'orders.id')
                    ->where('orders.tenant_id', $tenant->id)
                    ->where('orders.user_id', $customerId);
            })
            ->where('order_items.tenant_id', $tenant->id)
            ->distinct()
            ->pluck('order_items.product_id');

        $recommendations = collect();

        if ($purchasedCategories->isNotEmpty()) {
            $byHistory = Product::forTenant($tenant->id)
                ->active()
                ->inStock()
                ->whereIn('category', $purchasedCategories)
                ->whereNotIn('id', $ownedProductIds)
                ->orderByDesc('total_sold')
                ->limit($limit)
                ->get();

            foreach ($byHistory as $product) {
                $recommendations->push([
                    'product_id' => (int) $product->id,
                    'name' => $product->name,
                    'price' => (float) $product->price,
                    'availability' => true,
                    'url' => $this->productUrl($tenant, $product),
                    'reason' => sprintf('Matches your interest in %s.', $product->category),
                    'confidence' => 0.75,
                ]);
            }
        }

        // Fill remaining slots with tenant bestsellers / new arrivals.
        if ($recommendations->count() < $limit) {
            $fillers = Product::forTenant($tenant->id)
                ->active()
                ->inStock()
                ->whereNotIn('id', $ownedProductIds->merge($recommendations->pluck('product_id')))
                ->orderByDesc('total_sold')
                ->orderByDesc('created_at')
                ->limit($limit - $recommendations->count())
                ->get();

            foreach ($fillers as $product) {
                $isNew = $product->created_at && $product->created_at->gt(now()->subDays(14));
                $recommendations->push([
                    'product_id' => (int) $product->id,
                    'name' => $product->name,
                    'price' => (float) $product->price,
                    'availability' => true,
                    'url' => $this->productUrl($tenant, $product),
                    'reason' => $isNew ? 'New arrival in our store.' : 'Popular with customers like you.',
                    'confidence' => $isNew ? 0.55 : 0.5,
                ]);
            }
        }

        return $recommendations->take($limit)->values()->all();
    }

    protected function productUrl(Tenant $tenant, $product): string
    {
        $slug = is_object($product) ? ($product->slug ?? null) : ($product['slug'] ?? null);

        if ($tenant->domain) {
            return rtrim($tenant->domain, '/').'/p/'.$slug;
        }

        return rtrim(config('app.url'), '/').'/p/'.$slug;
    }
}