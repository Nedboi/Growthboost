<?php

namespace App\Services\AI\Tools\Concerns;

use App\Models\BusinessProfile;
use App\Models\ConnectedWebsite;
use App\Models\TenantBrandProfile;
use App\Models\TenantContactSettings;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolResult;

/**
 * Milestone 4 — business & tenant context handlers (gap B4).
 *
 * Every query is tenant-scoped from ToolContext (server-resolved tenant).
 * Output is an explicit field whitelist — api_credentials, WhatsApp tokens
 * and other secret columns on ConnectedWebsite are never serialized.
 */
trait HandlesBusinessTools
{
    protected function getBusinessContext(ToolContext $ctx): ToolResult
    {
        $profile = BusinessProfile::where('tenant_id', $ctx->tenant->id)->first();
        $brand = TenantBrandProfile::where('tenant_id', $ctx->tenant->id)->first();
        $contact = TenantContactSettings::where('tenant_id', $ctx->tenant->id)->first();

        if (! $profile && ! $brand && ! $contact) {
            return ToolResult::success([
                'configured' => false,
                'business_name' => $ctx->tenant->company_name,
            ], 'No business profile configured yet.');
        }

        return ToolResult::success([
            'configured' => true,
            'business_name' => $profile?->business_name
                ?? $brand?->brand_name
                ?? $ctx->tenant->company_name,
            'description' => $profile?->business_description ?? $brand?->about_business,
            'business_type' => $profile?->business_type,
            'industry' => $profile?->industry,
            'target_audiences' => $profile?->target_audiences ?? [],
            'business_goals' => $profile?->business_goals ?? [],
            'brand_voice' => $profile?->brand_voice,
            'brand_personality' => $profile?->brand_personality ?? [],
            'tagline' => $brand?->tagline,
            'contact' => [
                'email' => $contact?->contact_email ?? $brand?->business_email,
                'phone' => $contact?->contact_phone ?? $brand?->business_phone,
                'support_email' => $contact?->support_email,
                'support_phone' => $contact?->support_phone,
            ],
            'timezone' => $profile?->timezone,
            'locale' => $profile?->locale,
        ], 'Business context retrieved.');
    }

    protected function getConnectedChannels(ToolContext $ctx): ToolResult
    {
        // Column whitelist — never select api_credentials / whatsapp tokens.
        $websites = ConnectedWebsite::where('tenant_id', $ctx->tenant->id)
            ->get(['id', 'name', 'connector_type', 'website_url', 'status', 'last_sync_at']);

        return ToolResult::success([
            'count' => $websites->count(),
            'channels' => $websites->map(fn ($w) => [
                'id' => $w->id,
                'name' => $w->name,
                'connector_type' => $w->connector_type,
                'website_url' => $w->website_url,
                'status' => $w->status,
                'last_sync_at' => $w->last_sync_at,
            ])->all(),
        ], $websites->isEmpty() ? 'No commerce channels connected.' : 'Connected channels retrieved.');
    }

    protected function getBusinessPolicies(ToolContext $ctx): ToolResult
    {
        // No policy content model exists yet (documented in INTEGRATION_GAPS).
        // Honest empty contract — the model must not invent policy text.
        return ToolResult::success([
            'configured' => false,
            'policies' => [],
            'note' => 'No store policies have been configured. Ask the merchant to add them; do not invent policy text.',
        ], 'No store policies configured.');
    }

    protected function getBusinessFaqs(ToolContext $ctx): ToolResult
    {
        // No FAQ content model exists yet (documented in INTEGRATION_GAPS).
        return ToolResult::success([
            'configured' => false,
            'faqs' => [],
            'note' => 'No FAQs have been configured for this store. Do not invent FAQ answers.',
        ], 'No store FAQs configured.');
    }
}