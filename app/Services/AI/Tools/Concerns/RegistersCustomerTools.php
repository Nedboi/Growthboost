<?php

namespace App\Services\AI\Tools\Concerns;

use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolPermission;
use App\Services\AI\Tools\ToolResult;
use App\Services\AI\Tools\ToolRisk;
use Illuminate\Support\Facades\DB;

trait RegistersCustomerTools
{
    protected function registerCustomerTools(): void
    {
        $this->register('search_customers', 'Search tenant customers by name, email or phone.', 'customer',
            ['type' => 'object', 'required' => ['query'], 'properties' => ['query' => ['type' => 'string'], 'limit' => ['type' => 'integer']]],
            ToolPermission::READ_CUSTOMER, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->searchCustomers($c, $a));

        $this->register('get_customer', 'Get a tenant customer profile by id.', 'customer',
            ['type' => 'object', 'required' => ['user_id'], 'properties' => ['user_id' => ['type' => 'integer']]],
            ToolPermission::READ_CUSTOMER, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getCustomer($c, $a));

        $this->register('get_customer_orders', 'List the orders of one tenant customer.', 'customer',
            ['type' => 'object', 'required' => ['user_id'], 'properties' => ['user_id' => ['type' => 'integer'], 'limit' => ['type' => 'integer']]],
            ToolPermission::READ_ORDER, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getCustomerOrders($c, $a));

        $this->register('get_customer_preferences', 'Get the AI Customer-360 preference profile (sizes, colors, categories) with confidence values.', 'customer',
            ['type' => 'object', 'required' => ['user_id'], 'properties' => ['user_id' => ['type' => 'integer']]],
            ToolPermission::READ_CUSTOMER, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getCustomerPreferences($c, $a));

        $this->register('update_customer_insights', 'Rebuild the AI Customer-360 profile for one customer from their order history.', 'customer',
            ['type' => 'object', 'required' => ['user_id'], 'properties' => ['user_id' => ['type' => 'integer']]],
            ToolPermission::READ_CUSTOMER, ToolRisk::LOW_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->updateCustomerInsights($c, $a));
    }

    protected function registerRecommendationTools(): void
    {
        $this->register('get_cross_sell_products', 'Cross-sell candidates for a product, learned from the tenant\'s own co-purchase baskets.', 'recommendation',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => ['product_id' => ['type' => 'integer'], 'limit' => ['type' => 'integer']]],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->crossSell($c, $a));

        $this->register('get_upsell_products', 'Higher-priced alternatives in the same category for a product.', 'recommendation',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => ['product_id' => ['type' => 'integer'], 'limit' => ['type' => 'integer']]],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->upsell($c, $a));

        $this->register('get_related_products', 'Frequently-bought-together products for a product.', 'recommendation',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => ['product_id' => ['type' => 'integer'], 'limit' => ['type' => 'integer']]],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->related($c, $a));

        $this->register('get_customer_recommendations', 'Personalized product recommendations for one customer from real purchase history.', 'recommendation',
            ['type' => 'object', 'required' => ['user_id'], 'properties' => ['user_id' => ['type' => 'integer'], 'limit' => ['type' => 'integer']]],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->customerRecommendations($c, $a));

        $this->register('create_recommendation_opportunity', 'Record a recommendation opportunity for the merchant review queue.', 'recommendation',
            ['type' => 'object', 'required' => ['title'], 'properties' => [
                'title' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'reason' => ['type' => 'string'],
                'confidence' => ['type' => 'number'],
                'user_id' => ['type' => 'integer'],
                'product_id' => ['type' => 'integer'],
            ]],
            ToolPermission::READ_ANALYTICS, ToolRisk::LOW_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->createRecommendationOpportunity($c, $a));
    }
}
