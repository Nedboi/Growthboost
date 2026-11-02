<?php

namespace App\Services\AI\Tools\Concerns;

use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolPermission;
use App\Services\AI\Tools\ToolRisk;

trait RegistersSocialTools
{
    protected function registerSocialTools(): void
    {
        $this->register('get_connected_social_accounts', 'List the tenant\'s connected social accounts (platform, handle, status).', 'social',
            ['type' => 'object', 'properties' => []],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getSocialAccounts($c));

        $this->register('get_social_posts', 'List synced social posts (Instagram/Facebook/TikTok) for this tenant, optionally per platform.', 'social',
            ['type' => 'object', 'properties' => ['platform' => ['type' => 'string'], 'limit' => ['type' => 'integer']]],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getSocialPosts($c, $a));

        $this->register('get_social_post', 'Get one synced social post with caption, media and engagement metadata.', 'social',
            ['type' => 'object', 'required' => ['social_content_id'], 'properties' => ['social_content_id' => ['type' => 'integer']]],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getSocialPost($c, $a));

        $this->register('get_social_analytics', 'Social engagement summary: impressions, likes, shares, comments, engagement rate.', 'social',
            ['type' => 'object', 'properties' => ['days' => ['type' => 'integer']]],
            ToolPermission::READ_ANALYTICS, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getSocialAnalytics($c, $a));

        $this->register('create_social_post_draft', 'Create a platform social post draft from optimized content. Stored as scheduled, NOT published.', 'social',
            ['type' => 'object', 'required' => ['content', 'platform'], 'properties' => [
                'content' => ['type' => 'string'],
                'platform' => ['type' => 'string'],
                'media_url' => ['type' => 'string'],
                'product_id' => ['type' => 'integer'],
            ]],
            ToolPermission::WRITE_SOCIAL_DRAFT, ToolRisk::LOW_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->createSocialPostDraft($c, $a));

        $this->register('publish_social_post', 'Publish content to a connected social account (the tenant\'s own account, via the existing SMO pipeline).', 'social',
            ['type' => 'object', 'required' => ['content', 'platform'], 'properties' => [
                'content' => ['type' => 'string'],
                'platform' => ['type' => 'string'],
                'post_id' => ['type' => 'integer'],
            ]],
            ToolPermission::PUBLISH_SOCIAL, ToolRisk::PUBLISH,
            fn (ToolContext $c, array $a) => $this->publishSocialPost($c, $a));

        // Milestone 4 — social read/sync wrapping (gap B6 read half).
        $this->register('get_imported_social_content', 'List imported social content (caption, media, conversion status) eligible for product extraction. Captions are length-capped; tenant-scoped.', 'social',
            ['type' => 'object', 'properties' => [
                'platform' => ['type' => 'string'],
                'status' => ['type' => 'string', 'enum' => ['pending', 'synced', 'failed', 'converted']],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
            ]],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getImportedSocialContent($c, $a));

        $this->register('sync_social_account', 'Trigger an authorized content sync for ONE connected social account (official platform API, executed by the existing sync worker). Asynchronous — returns queued status; results appear in get_imported_social_content.', 'social',
            ['type' => 'object', 'required' => ['account_id'], 'properties' => [
                'account_id' => ['type' => 'integer'],
                'platform' => ['type' => 'string'],
            ]],
            ToolPermission::READ_SOCIAL, ToolRisk::LOW_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->syncSocialAccount($c, $a));

        $this->register('sync_social_media', 'Trigger a sync for EVERY connected social account of this tenant through the existing sync worker. Asynchronous — returns the queued account list.', 'social',
            ['type' => 'object', 'properties' => []],
            ToolPermission::READ_SOCIAL, ToolRisk::LOW_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->syncSocialMedia($c));
    }

    protected function registerWhatsAppTools(): void
    {
        $this->register('get_whatsapp_customer', 'Resolve a WhatsApp customer by phone number inside this tenant.', 'whatsapp',
            ['type' => 'object', 'required' => ['phone'], 'properties' => ['phone' => ['type' => 'string']]],
            ToolPermission::READ_CUSTOMER, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getWhatsAppCustomer($c, $a));

        $this->register('get_whatsapp_messages', 'Get the WhatsApp conversation history with one customer of this tenant.', 'whatsapp',
            ['type' => 'object', 'required' => ['phone'], 'properties' => ['phone' => ['type' => 'string'], 'limit' => ['type' => 'integer']]],
            ToolPermission::READ_CUSTOMER, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getWhatsAppMessages($c, $a));

        $this->register('send_whatsapp_message', 'Send a WhatsApp message to a tenant customer. Passes through the governance gate (opt-in, quiet hours, frequency caps, dedupe).', 'whatsapp',
            ['type' => 'object', 'required' => ['phone', 'message'], 'properties' => [
                'phone' => ['type' => 'string'],
                'message' => ['type' => 'string'],
                'user_id' => ['type' => 'integer'],
                'trigger_event' => ['type' => 'string'],
                'confidence' => ['type' => 'number'],
            ]],
            ToolPermission::SEND_WHATSAPP, ToolRisk::EXTERNAL_COMMUNICATION,
            fn (ToolContext $c, array $a) => $this->sendWhatsApp($c, $a));

        /*
         | Milestone 6 — read-only WhatsApp commerce tools + human handoff.
         | Customer-facing views of tenant inventory: never expose internal
         | fields (cost, supplier, min_stock) and never mutate anything.
         */
        $this->register('search_products_for_customer', 'Search ACTIVE, purchasable products for a WhatsApp customer by keyword. Returns customer-safe fields only (name, price, stock availability, store URL).', 'whatsapp',
            ['type' => 'object', 'required' => ['query'], 'properties' => [
                'query' => ['type' => 'string'],
                'limit' => ['type' => 'integer'],
            ]],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->searchProductsForCustomer($c, $a));

        $this->register('get_live_product_details', 'Get live customer-facing details (price, stock availability, description, store URL) for one product a customer asked about.', 'whatsapp',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => ['product_id' => ['type' => 'integer']]],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getLiveProductDetails($c, $a));

        $this->register('get_live_product_inventory', 'Check live stock availability of one product for a customer. Returns in/out-of-stock and quantity bucket — not internal thresholds.', 'whatsapp',
            ['type' => 'object', 'required' => ['product_id'], 'properties' => ['product_id' => ['type' => 'integer']]],
            ToolPermission::READ_PRODUCT, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getLiveProductInventory($c, $a));

        $this->register('request_human_handoff', 'Flag the WhatsApp conversation for a human agent. Records the handoff request in the conversation log; no message is sent.', 'whatsapp',
            ['type' => 'object', 'required' => ['phone'], 'properties' => [
                'phone' => ['type' => 'string'],
                'reason' => ['type' => 'string'],
                'user_id' => ['type' => 'integer'],
            ]],
            ToolPermission::READ_CUSTOMER, ToolRisk::LOW_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->requestHumanHandoff($c, $a));
    }
}
