<?php

namespace App\Services\AI\Tools\Concerns;

use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolPermission;
use App\Services\AI\Tools\ToolRisk;

/**
 * Milestone 4 — business & tenant context tools (gap B4).
 *
 * Read-only tools exposing tenant business/brand/contact data through the
 * registry gate. Handlers whitelist output fields explicitly — credential
 * columns (api_credentials, whatsapp tokens) are never serialized.
 */
trait RegistersBusinessTools
{
    protected function registerBusinessTools(): void
    {
        $this->register('get_business_context', 'Business profile, brand voice and public contact details for this store (name, description, industry, audience, goals, tagline). Use before writing content so copy matches the brand.', 'commerce',
            ['type' => 'object', 'properties' => []],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getBusinessContext($c));

        $this->register('get_connected_channels', 'List connected commerce/store channels (name, connector type, URL, status). Social media accounts are covered by get_connected_social_accounts.', 'commerce',
            ['type' => 'object', 'properties' => []],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getConnectedChannels($c));

        $this->register('get_business_policies', 'Store policies (shipping, refund, return, privacy). Returns configured=false with an empty list when the merchant has not added policy content — never invent policy text.', 'commerce',
            ['type' => 'object', 'properties' => []],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getBusinessPolicies($c));

        $this->register('get_business_faqs', 'Frequently asked questions configured for this store. Returns configured=false with an empty list when none exist — never invent FAQ answers.', 'commerce',
            ['type' => 'object', 'properties' => []],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getBusinessFaqs($c));
    }
}