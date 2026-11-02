<?php

namespace App\Services\AI\Tools\Concerns;

use App\Models\Product;
use App\Models\ProductDraft;
use App\Models\SocialContent;
use App\Models\Tenant;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolResult;

trait HandlesProductTools
{
    protected function getProduct(ToolContext $ctx, array $args): ToolResult
    {
        $product = Product::forTenant($ctx->tenant->id)->find((int) $args['product_id']);

        if (! $product) {
            return ToolResult::error('PRODUCT_NOT_FOUND', 'The requested product does not exist.');
        }

        return ToolResult::success($this->productPayload($ctx->tenant, $product), 'Product found.');
    }

    protected function getProductUrl(ToolContext $ctx, array $args): ToolResult
    {
        $product = Product::forTenant($ctx->tenant->id)->find((int) $args['product_id']);

        if (! $product) {
            return ToolResult::error('PRODUCT_NOT_FOUND', 'The requested product does not exist.');
        }

        return ToolResult::success([
            'product_url' => $this->productUrl($ctx->tenant, $product->slug, $product->id),
        ], 'Product URL resolved.');
    }

    protected function searchProducts(ToolContext $ctx, array $args): ToolResult
    {
        $query = Product::forTenant($ctx->tenant->id)->active();

        if (! empty($args['query'])) {
            $term = strip_tags((string) $args['query']);
            $query->where(fn ($q) => $q->where('name', 'like', "%{$term}%")
                ->orWhere('sku', 'like', "%{$term}%")
                ->orWhere('category', 'like', "%{$term}%")
                ->orWhere('description', 'like', "%{$term}%"));
        }

        if (! empty($args['category'])) {
            $query->where('category', $args['category']);
        }

        if (! empty($args['in_stock'])) {
            $query->inStock();
        }

        $limit = min(50, max(1, (int) ($args['limit'] ?? 10)));
        $products = $query->orderByDesc('total_sold')->limit($limit)->get();

        return ToolResult::success([
            'count' => $products->count(),
            'products' => $products->map(fn ($p) => $this->productPayload($ctx->tenant, $p))->all(),
        ], $products->isEmpty() ? 'No matching products found.' : 'Products found.');
    }

    protected function getInventory(ToolContext $ctx, array $args): ToolResult
    {
        $product = Product::forTenant($ctx->tenant->id)->find((int) $args['product_id']);

        if (! $product) {
            return ToolResult::error('PRODUCT_NOT_FOUND', 'The requested product does not exist.');
        }

        return ToolResult::success([
            'product_id' => $product->id,
            'quantity' => (int) $product->stock,
            'min_stock' => (int) $product->min_stock,
            'in_stock' => (bool) $product->in_stock,
            'is_low' => (int) $product->stock <= (int) $product->min_stock,
        ], 'Inventory retrieved.');
    }

    protected function getCategories(ToolContext $ctx): ToolResult
    {
        $categories = Product::forTenant($ctx->tenant->id)
            ->whereNotNull('category')
            ->distinct()
            ->pluck('category')
            ->values()
            ->all();

        return ToolResult::success(['categories' => $categories], 'Categories retrieved.');
    }

    protected function getVariants(ToolContext $ctx, array $args): ToolResult
    {
        $product = Product::forTenant($ctx->tenant->id)->find((int) $args['product_id']);

        if (! $product) {
            return ToolResult::error('PRODUCT_NOT_FOUND', 'The requested product does not exist.');
        }

        return ToolResult::success([
            'product_id' => $product->id,
            'variants' => $product->variants ?? [],
        ], 'Variants retrieved.');
    }

    protected function getLowStock(ToolContext $ctx, array $args): ToolResult
    {
        $threshold = max(0, (int) ($args['threshold'] ?? 10));

        $products = Product::forTenant($ctx->tenant->id)->active()
            ->lowStock($threshold)
            ->get(['id', 'name', 'stock', 'min_stock']);

        return ToolResult::success([
            'threshold' => $threshold,
            'count' => $products->count(),
            'products' => $products->map(fn ($p) => [
                'product_id' => $p->id,
                'name' => $p->name,
                'stock' => (int) $p->stock,
                'min_stock' => (int) $p->min_stock,
            ])->all(),
        ], 'Low-stock products retrieved.');
    }

    protected function createProductDraft(ToolContext $ctx, array $args): ToolResult
    {
        // If sourced from a social post, verify ownership of that post first.
        $socialContentId = isset($args['social_content_id']) ? (int) $args['social_content_id'] : null;

        if ($socialContentId) {
            $owned = SocialContent::forTenant($ctx->tenant->id)->whereKey($socialContentId)->exists();

            if (! $owned) {
                return ToolResult::error('SOCIAL_CONTENT_NOT_FOUND', 'The referenced social post does not exist.');
            }
        }

        $draft = ProductDraft::create([
            'tenant_id' => $ctx->tenant->id,
            'social_content_id' => $socialContentId,
            'name' => strip_tags((string) $args['name']),
            'description' => isset($args['description']) ? strip_tags((string) $args['description']) : null,
            'price' => isset($args['price']) ? (float) $args['price'] : null,
            'currency' => $args['currency'] ?? 'USD',
            'category' => $args['category'] ?? null,
            'brand' => $args['brand'] ?? null,
            'sku' => $args['sku'] ?? null,
            'stock' => (int) ($args['stock'] ?? 0),
            'images' => $args['images'] ?? [],
            'extraction_source' => $args['source'] ?? $ctx->workerType,
            'status' => ProductDraft::STATUS_DRAFT,
        ]);

        return ToolResult::success([
            'draft_id' => $draft->id,
            'status' => $draft->status,
            'missing_fields' => $draft->missing_fields,
        ], 'Product draft created. It requires merchant review before publishing.');
    }

    protected function updateProduct(ToolContext $ctx, array $args): ToolResult
    {
        $product = Product::forTenant($ctx->tenant->id)->find((int) $args['product_id']);

        if (! $product) {
            return ToolResult::error('PRODUCT_NOT_FOUND', 'The requested product does not exist.');
        }

        $allowed = ['name', 'description', 'price', 'stock', 'seo_title', 'seo_description'];
        $updates = [];

        foreach ($allowed as $field) {
            if (array_key_exists($field, $args) && $args[$field] !== null) {
                $updates[$field] = in_array($field, ['name', 'description', 'seo_title', 'seo_description'])
                    ? strip_tags((string) $args[$field])
                    : $args[$field];
            }
        }

        if (empty($updates)) {
            return ToolResult::error('NO_UPDATES', 'No recognized fields to update were provided.');
        }

        $product->update($updates);

        return ToolResult::success([
            'product_id' => $product->id,
            'updated_fields' => array_keys($updates),
        ], 'Product updated.');
    }

    protected function updateProductSeo(ToolContext $ctx, array $args): ToolResult
    {
        $product = Product::forTenant($ctx->tenant->id)->find((int) $args['product_id']);

        if (! $product) {
            return ToolResult::error('PRODUCT_NOT_FOUND', 'The requested product does not exist.');
        }

        $updates = [];

        if (! empty($args['seo_title'])) {
            $updates['seo_title'] = strip_tags((string) $args['seo_title']);
        }

        if (! empty($args['seo_description'])) {
            $updates['seo_description'] = strip_tags((string) $args['seo_description']);
        }

        if (! empty($args['keywords'])) {
            $seoContent = is_array($product->seo_content) ? $product->seo_content : [];
            $seoContent['keywords'] = array_values(array_map('strval', (array) $args['keywords']));
            $updates['seo_content'] = $seoContent;
        }

        if (empty($updates)) {
            return ToolResult::error('NO_UPDATES', 'No recognized SEO fields to update were provided.');
        }

        $product->update($updates);

        return ToolResult::success([
            'product_id' => $product->id,
            'updated_fields' => array_keys($updates),
        ], 'Product SEO updated.');
    }

    protected function productPayload(Tenant $tenant, Product $p): array
    {
        return [
            'product_id' => $p->id,
            'name' => $p->name,
            'price' => (float) $p->price,
            'sale_price' => $p->sale_price !== null ? (float) $p->sale_price : null,
            'currency' => $p->currency ?? 'USD',
            'stock' => (int) $p->stock,
            'in_stock' => (bool) $p->in_stock,
            'category' => $p->category,
            'brand' => $p->brand,
            'sku' => $p->sku,
            'product_url' => $this->productUrl($tenant, $p->slug, $p->id),
        ];
    }

    protected function productUrl(Tenant $tenant, ?string $slug, $productId = null): string
    {
        if ($tenant->domain) {
            return rtrim($tenant->domain, '/').'/p/'.($slug ?? $productId);
        }

        return rtrim(config('app.url'), '/').'/p/'.($slug ?? $productId);
    }
}

