<?php

namespace App\Services\AI\Tools\Concerns;

use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolPermission;
use App\Services\AI\Tools\ToolResult;
use App\Services\AI\Tools\ToolRisk;

trait RegistersProductTools
{
    protected function registerProductTools(): void
    {
        $this->register('get_product', 'Fetch one product with price, stock, category and canonical store URL.', 'product',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => ['product_id' => ['type' => 'integer']]],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getProduct($c, $a));

        $this->register('search_products', 'Search tenant products by keyword across name, SKU, category, description.', 'product',
            ['type' => 'object', 'properties' => [
                'query' => ['type' => 'string'],
                'category' => ['type' => 'string'],
                'in_stock' => ['type' => 'boolean'],
                'limit' => ['type' => 'integer'],
            ]],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->searchProducts($c, $a));

        $this->register('get_product_url', 'Get the canonical public store URL of a product.', 'product',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => ['product_id' => ['type' => 'integer']]],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getProductUrl($c, $a));

        $this->register('get_product_inventory', 'Get stock level, minimum threshold and availability of a product.', 'product',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => ['product_id' => ['type' => 'integer']]],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getInventory($c, $a));

        $this->register('get_product_categories', 'List all distinct product categories of this tenant.', 'product',
            ['type' => 'object', 'properties' => []],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getCategories($c));

        $this->register('get_product_variants', 'Get the variant matrix (sizes, colors, options) of a product.', 'product',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => ['product_id' => ['type' => 'integer']]],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getVariants($c, $a));

        $this->register('get_low_stock_products', 'List active products at or below a stock threshold.', 'product',
            ['type' => 'object', 'properties' => ['threshold' => ['type' => 'integer']]],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getLowStock($c, $a));

        $this->register('create_product_draft', 'Create a reviewable product draft inside GrowthBoost. NOT published until merchant approval.', 'product',
            ['type' => 'object', 'required' => ['name'], 'properties' => [
                'name' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'price' => ['type' => 'number'],
                'currency' => ['type' => 'string'],
                'category' => ['type' => 'string'],
                'brand' => ['type' => 'string'],
                'sku' => ['type' => 'string'],
                'stock' => ['type' => 'integer'],
                'images' => ['type' => 'array'],
                'social_content_id' => ['type' => 'integer'],
                'source' => ['type' => 'string'],
            ]],
            ToolPermission::WRITE_PRODUCT, ToolRisk::LOW_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->createProductDraft($c, $a));

        $this->register('update_product', 'Update an existing tenant product (title, description, price, stock, SEO fields).', 'product',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => [
                'product_id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'price' => ['type' => 'number'],
                'stock' => ['type' => 'integer'],
                'seo_title' => ['type' => 'string'],
                'seo_description' => ['type' => 'string'],
            ]],
            ToolPermission::WRITE_PRODUCT, ToolRisk::HIGH_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->updateProduct($c, $a));

        $this->register('update_product_seo', 'Write optimized SEO title, description and keywords onto a tenant product.', 'seo',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => [
                'product_id' => ['type' => 'integer'],
                'seo_title' => ['type' => 'string'],
                'seo_description' => ['type' => 'string'],
                'keywords' => ['type' => 'array'],
            ]],
            ToolPermission::WRITE_SEO, ToolRisk::HIGH_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->updateProductSeo($c, $a));
    }
}
