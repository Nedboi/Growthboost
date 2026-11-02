<?php

namespace App\Services\AI\Tools\Concerns;

use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolPermission;
use App\Services\AI\Tools\ToolRisk;

trait RegistersAnalyticsTools
{
    protected function registerAnalyticsTools(): void
    {
        $this->register('get_sales_analytics', 'Sales analytics for a period: revenue, orders, AOV, top products.', 'analytics',
            ['type' => 'object', 'properties' => ['days' => ['type' => 'integer']]],
            ToolPermission::READ_ANALYTICS, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getSalesSummary($c, $a));

        $this->register('get_product_analytics', 'Performance of one product: views, units sold 30d, stock, category.', 'analytics',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => ['product_id' => ['type' => 'integer']]],
            ToolPermission::READ_ANALYTICS, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getProductAnalytics($c, $a));

        $this->register('get_top_products', 'Best-selling products of the tenant for a period.', 'analytics',
            ['type' => 'object', 'properties' => ['days' => ['type' => 'integer'], 'limit' => ['type' => 'integer']]],
            ToolPermission::READ_ANALYTICS, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getTopProducts($c, $a));

        $this->register('get_customer_analytics', 'Customer base analytics: total customers, new in period, VIP count.', 'analytics',
            ['type' => 'object', 'properties' => ['days' => ['type' => 'integer']]],
            ToolPermission::READ_ANALYTICS, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getCustomerAnalytics($c, $a));
    }

    protected function registerSeoSmOTools(): void
    {
        $this->register('generate_seo_content', 'Generate an SEO proposal (title, meta description, keywords) for a product based on the MERCHANT\'S existing content. Returns a proposal only — never writes.', 'seo',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => ['product_id' => ['type' => 'integer']]],
            ToolPermission::WRITE_SEO, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->generateSeoContent($c, $a));

        $this->register('generate_hashtags', 'Generate platform hashtags from the merchant\'s existing product or content text.', 'seo',
            ['type' => 'object', 'required' => ['text'], 'properties' => ['text' => ['type' => 'string'], 'platform' => ['type' => 'string']]],
            ToolPermission::WRITE_SOCIAL_DRAFT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->generateHashtags($c, $a));

        /*
         | Milestone 9 — remaining SEO/SMO tools (roadmap group I).
         | All generation is derived from the MERCHANT'S OWN content (never
         | invented) and returns proposals/drafts only — nothing is written to
         | products, blogs or social accounts by these tools.
         */
        $this->register('generate_meta_description', 'Generate a meta description proposal (max 160 chars) for a product from its own description and keywords. Proposal only — never writes.', 'seo',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => ['product_id' => ['type' => 'integer']]],
            ToolPermission::WRITE_SEO, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->generateMetaDescription($c, $a));

        $this->register('generate_product_keywords', 'Extract SEO keywords from a product\'s own name and description. Proposal only — never writes.', 'seo',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => ['product_id' => ['type' => 'integer']]],
            ToolPermission::WRITE_SEO, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->generateProductKeywords($c, $a));

        $this->register('generate_product_alt_text', 'Generate accessible image alt text for a product, derived from the product\'s own name/category (and an optional image URL). Proposal only — never writes.', 'seo',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => [
                'product_id' => ['type' => 'integer'],
                'image_url' => ['type' => 'string', 'maxLength' => 2000],
            ]],
            ToolPermission::WRITE_SEO, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->generateProductAltText($c, $a));

        $this->register('optimize_social_content', 'Optimize merchant social content for a platform: caption trimmed to the platform character budget, cleaned of HTML, with generated hashtags. Proposal only — never publishes.', 'seo',
            ['type' => 'object', 'required' => ['text'], 'properties' => [
                'text' => ['type' => 'string'],
                'platform' => ['type' => 'string', 'enum' => ['instagram', 'facebook', 'tiktok', 'general']],
            ]],
            ToolPermission::WRITE_SOCIAL_DRAFT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->optimizeSocialContent($c, $a));

        $this->register('generate_blog_draft', 'Generate a blog DRAFT (title, slug, body, meta fields) on a topic, optionally grounded in a product of this store. Uses the AI provider. Returns the draft as content only — nothing is written to any blog system.', 'seo',
            ['type' => 'object', 'required' => ['topic'], 'properties' => [
                'topic' => ['type' => 'string', 'maxLength' => 200],
                'keywords' => ['type' => 'string', 'maxLength' => 500],
                'product_id' => ['type' => 'integer'],
            ]],
            ToolPermission::WRITE_SEO, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->generateBlogDraft($c, $a));
    }
}
