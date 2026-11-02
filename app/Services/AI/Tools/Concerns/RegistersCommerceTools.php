<?php

namespace App\Services\AI\Tools\Concerns;

use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolPermission;
use App\Services\AI\Tools\ToolResult;
use App\Services\AI\Tools\ToolRisk;
use Illuminate\Support\Facades\DB;

trait RegistersCommerceTools
{
    protected function registerCommerceTools(): void
    {
        $this->register('get_store', 'Get the tenant store summary: business name, connected commerce platform, store URL.', 'commerce',
            ['type' => 'object', 'properties' => []],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getStore($c));

        $this->register('get_store_url', 'Get the public URL of the tenant store.', 'commerce',
            ['type' => 'object', 'properties' => []],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getStoreUrl($c));

        $this->register('get_orders', 'List tenant orders (most recent first), optionally filtered by status or customer.', 'commerce',
            ['type' => 'object', 'properties' => [
                'status' => ['type' => 'string'],
                'user_id' => ['type' => 'integer'],
                'limit' => ['type' => 'integer'],
            ]],
            ToolPermission::READ_ORDER, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getOrders($c, $a));

        $this->register('get_order', 'Get one order with its line items.', 'commerce',
            ['type' => 'object', 'required' => ['order_id'], 'properties' => ['order_id' => ['type' => 'integer']]],
            ToolPermission::READ_ORDER, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getOrder($c, $a));

        $this->register('get_sales_summary', 'Aggregate sales: order count, revenue and average order value for a period.', 'commerce',
            ['type' => 'object', 'properties' => ['days' => ['type' => 'integer']]],
            ToolPermission::READ_ANALYTICS, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getSalesSummary($c, $a));
    }
}
