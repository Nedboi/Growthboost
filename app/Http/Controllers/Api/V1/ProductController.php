<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $tenantId = Auth::user()->tenant_id ?? app('tenant')->id;
        $perPage = $request->query('per_page', 15);
        
        $products = Product::forTenant($tenantId)
            ->when($request->search, fn($q) => $q->search($request->search))
            ->when($request->category, fn($q) => $q->byCategory($request->category))
            ->when($request->status, fn($q) => $q->where('status', $request->status))
            ->when($request->in_stock, fn($q) => $q->where('in_stock', true))
            ->orderBy($request->sort_by ?? 'created_at', $request->sort_dir ?? 'desc')
            ->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $products->resource,
            'meta' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $tenantId = Auth::user()->tenant_id ?? app('tenant')->id;
        
        $validated = $request->validate([
            'sku' => 'nullable|string|unique:products,sku',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'category' => 'nullable|string|max:100',
            'stock' => 'integer|min:0',
            'status' => 'in:active,inactive,draft,archived',
            'images' => 'nullable|array',
            'variants' => 'nullable|array',
            'tags' => 'nullable|array',
        ]);

        $product = Product::create(array_merge($validated, [
            'tenant_id' => $tenantId,
            'slug' => \Illuminate\Support\Str::slug($validated['name']),
            'regular_price' => $validated['price'],
            'in_stock' => ($validated['stock'] ?? 0) > 0,
        ]));

        return response()->json([
            'status' => 'success',
            'data' => $product,
        ], 201);
    }

    public function show(Request $request, int $product)
    {
        $tenantId = Auth::user()->tenant_id ?? app('tenant')->id;
        
        $product = Product::forTenant($tenantId)->findOrFail($product);

        $payload = $product->toArray();

        // Optional provenance: ?with_source=1 answers "which social post
        // created this product?" (platform + external media id included).
        if ($request->boolean('with_source')) {
            $payload['source'] = $product->socialSources()
                ->with('socialContent:id,tenant_id,platform,platform_post_id,caption,permalink,thumbnail_url,media_url,published_at')
                ->get()
                ->map(fn ($s) => [
                    'platform' => $s->platform,
                    'external_media_id' => $s->external_media_id,
                    'social_content_id' => $s->social_media_item_id,
                    'social_content' => $s->socialContent,
                ])->values()->all();
        }

        return response()->json([
            'status' => 'success',
            'data' => $payload,
        ]);
    }

    public function update(Request $request, int $product)
    {
        $tenantId = Auth::user()->tenant_id ?? app('tenant')->id;
        
        $product = Product::forTenant($tenantId)->findOrFail($product);
        
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'sometimes|string',
            'price' => 'sometimes|numeric|min:0',
            'sale_price' => 'sometimes|numeric|min:0',
            'category' => 'sometimes|string|max:100',
            'stock' => 'sometimes|integer|min:0',
            'status' => 'sometimes|string|in:active,inactive,draft,archived',
            'images' => 'sometimes|array',
            'sale_price' => 'sometimes|numeric|min:0',
        ]);

        $product->update(array_merge($validated, [
            'slug' => \Illuminate\Support\Str::slug($validated['name'] ?? $product->name),
            'last_intelligence_update' => now(),
        ]));

        return response()->json([
            'status' => 'success',
            'data' => $product->fresh(),
        ]);
    }

    public function destroy(Request $request, int $product)
    {
        $tenantId = Auth::user()->tenant_id ?? app('tenant')->id;
        
        $product = Product::forTenant($tenantId)->findOrFail($product);
        
        $product->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Product deleted',
        ]);
    }

    public function getIntelligence(Request $request, int $product)
    {
        $tenantId = Auth::user()->tenant_id ?? app('tenant')->id;
        
        $product = Product::forTenant($tenantId)->findOrFail($product);
        
        if (!$product->intelligence) {
            return response()->json([
                'status' => 'success',
                'intelligence' => null,
                'recommendations' => [],
            ]);
        }

        $intelligence = $product->intelligence;
        $recommendations = $this->buildRecommendations($intelligence);

        return response()->json([
            'status' => 'success',
            'product_id' => $product->id,
            'intelligence' => $intelligence,
            'recommendations' => $recommendations,
        ]);
    }

    public function recalculateIntelligence(Request $request, int $product)
    {
        $tenantId = Auth::user()->tenant_id ?? app('tenant')->id;
        
        $product = Product::forTenant($tenantId)->findOrFail($product);

        \App\AI\Workers\ProductIntelligenceWorker::dispatch([
            'product' => $product->toArray(),
            'action' => 'updated',
            'tenant_id' => $tenantId,
            'event_type' => 'product.intelligence_recalculated',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Intelligence analysis queued',
            'product_id' => $product->id,
        ]);
    }

    public function byCategory(Request $request, string $category)
    {
        $tenantId = Auth::user()->tenant_id ?? app('tenant')->id;
        
        $products = Product::forTenant($tenantId)
            ->byCategory($category)
            ->active()
            ->inStock()
            ->paginate(15);

        return response()->json([
            'status' => 'success',
            'data' => $products->resource,
            'category' => $category,
        ]);
    }

    public function lowStock(Request $request)
    {
        $tenantId = Auth::user()->tenant_id ?? app('tenant')->id;
        $threshold = $request->query('threshold', 10);
        
        $products = Product::forTenant($tenantId)
            ->where('stock', '<=', $threshold)
            ->where('stock', '>', 0)
            ->orderBy('stock')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $products,
            'threshold' => $threshold,
            'count' => $products->count(),
        ]);
    }

    protected function buildRecommendations(array $intelligence): array
    {
        $recommendations = [];
        
        if (!empty($intelligence['bundle_opportunities']['potential_bundles'] ?? [])) {
            $recommendations[] = [
                'type' => 'bundle',
                'title' => 'Bundle Opportunities',
                'priority' => 'high',
                'confidence' => $intelligence['bundle_opportunities']['expected_revenue_uplift'] ?? 0,
            ];
        }

        if (!empty($intelligence['cross_sell_opportunities']['recommended_products'] ?? [])) {
            $recommendations[] = [
                'type' => 'cross_sell',
                'title' => 'Cross-sell Opportunities',
                'priority' => 'high',
                'confidence' => 85,
            ];
        }

        if (!empty($intelligence['upsell_opportunities'])) {
            $recommendations[] = [
                'type' => 'upsell',
                'title' => 'Upsell Opportunities',
                'priority' => 'medium',
                'confidence' => 75,
            ];
        }

        return $recommendations;
    }
}