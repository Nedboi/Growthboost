<?php

namespace App\Services\AI\Tools;

/**
 * Tool-level permissions (Phase 10).
 *
 * Workers receive ONLY the permissions required for their role. The registry
 * denies any tool whose required permission is not granted to the calling
 * worker, and records the denial in the execution log.
 */
class ToolPermission
{
    public const READ_PRODUCT = 'read_product';
    public const WRITE_PRODUCT = 'write_product';
    public const PUBLISH_PRODUCT = 'publish_product';

    public const READ_CUSTOMER = 'read_customer';
    public const READ_ORDER = 'read_order';

    /**
     * Milestone 7 — cart & checkout tools. Separated from READ_ORDER so that
     * read-only order visibility and commerce-changing cart operations can be
     * granted independently to workers.
     */
    public const MANAGE_CART = 'manage_cart';

    public const READ_ANALYTICS = 'read_analytics';

    public const READ_SOCIAL = 'read_social';
    public const WRITE_SOCIAL_DRAFT = 'write_social_draft';
    public const PUBLISH_SOCIAL = 'publish_social';

    public const WRITE_SEO = 'write_seo';

    public const SEND_WHATSAPP = 'send_whatsapp';

    public const MANAGE_STORE = 'manage_store';
    public const MANAGE_CAMPAIGN = 'manage_campaign';

    /**
     * Default worker -> permissions map. The Role permission matrix in
     * ToolRegistry $workerPermissions is derived from this.
     */
    public const WORKER_DEFAULTS = [
        'product-intelligence-worker' => [self::READ_PRODUCT, self::READ_ANALYTICS, self::WRITE_PRODUCT, self::WRITE_SEO],
        'social-media-worker' => [self::READ_SOCIAL, self::WRITE_SOCIAL_DRAFT, self::READ_ANALYTICS],
        'smo-worker' => [self::READ_PRODUCT, self::READ_SOCIAL, self::READ_ANALYTICS, self::WRITE_SOCIAL_DRAFT, self::PUBLISH_SOCIAL],
        'seo-worker' => [self::READ_PRODUCT, self::WRITE_SEO],
        'customer-intelligence-worker' => [self::READ_CUSTOMER, self::READ_ORDER, self::READ_PRODUCT, self::READ_ANALYTICS],
        'recommendation-worker' => [self::READ_PRODUCT, self::READ_CUSTOMER, self::READ_ORDER],
        'whatsapp-worker' => [self::READ_PRODUCT, self::READ_CUSTOMER, self::READ_ORDER, self::SEND_WHATSAPP, self::MANAGE_CART],
        'whatsapp-commerce-worker' => [self::READ_PRODUCT, self::READ_CUSTOMER, self::SEND_WHATSAPP, self::MANAGE_CART],
        'tenant-success-worker' => [self::READ_PRODUCT, self::READ_CUSTOMER, self::READ_ORDER, self::READ_ANALYTICS, self::READ_SOCIAL],
        'social-extraction-worker' => [self::READ_SOCIAL, self::WRITE_PRODUCT],
        'social-publish-worker' => [self::READ_SOCIAL, self::WRITE_PRODUCT, self::PUBLISH_PRODUCT],
        'owner-insight-worker' => [self::READ_PRODUCT, self::READ_CUSTOMER, self::READ_ORDER, self::READ_ANALYTICS, self::READ_SOCIAL],
        'inventory-worker' => [self::READ_PRODUCT, self::READ_ANALYTICS],
        'cross-sell-worker' => [self::READ_PRODUCT, self::READ_CUSTOMER, self::READ_ORDER],
        'upsell-worker' => [self::READ_PRODUCT, self::READ_CUSTOMER, self::READ_ORDER],
        'cart-recovery-worker' => [self::READ_CUSTOMER, self::READ_ORDER, self::READ_PRODUCT, self::SEND_WHATSAPP],
        'back-in-stock-worker' => [self::READ_CUSTOMER, self::READ_PRODUCT, self::SEND_WHATSAPP],
        'reengagement-worker' => [self::READ_CUSTOMER, self::READ_PRODUCT, self::SEND_WHATSAPP],
        'price-drop-worker' => [self::READ_CUSTOMER, self::READ_PRODUCT, self::SEND_WHATSAPP],
        'referral-worker' => [self::READ_CUSTOMER, self::SEND_WHATSAPP],
        'feedback-recovery-worker' => [self::READ_CUSTOMER, self::READ_ORDER, self::SEND_WHATSAPP],
        'opportunity-worker' => [self::READ_PRODUCT, self::READ_ANALYTICS, self::READ_SOCIAL],
        'business-analytics-worker' => [self::READ_PRODUCT, self::READ_CUSTOMER, self::READ_ORDER, self::READ_ANALYTICS],
        'seo-optimization-worker' => [self::READ_PRODUCT, self::WRITE_SEO, self::WRITE_SOCIAL_DRAFT, self::READ_ANALYTICS],
    ];

    public static function forWorker(string $workerType): array
    {
        return self::WORKER_DEFAULTS[$workerType] ?? [];
    }
}
