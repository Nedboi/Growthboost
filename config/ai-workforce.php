<?php

/**
 * GrowthBoost AI Workforce configuration.
 *
 * EVENT REGISTRY: maps SLE/business event types to the workers that consume
 * them and the capability they register. The orchestrator uses this to
 * interpret events and select workers — workers never build their own
 * independent trigger systems.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Event -> Worker capability registry
    |--------------------------------------------------------------------------
    |
    | Each entry: event_type => [ [worker, capability], ... ]
    | The orchestrator interprets an incoming event, then delegates to every
    | registered worker whose mode allows execution.
    */
    'event_registry' => [
        'order.completed' => [
            ['worker' => 'customer-intelligence-worker', 'capability' => 'update_customer_360'],
            ['worker' => 'recommendation-worker', 'capability' => 'post_purchase_recommendations'],
            ['worker' => 'cross-sell-worker', 'capability' => 'learn_relationships'],
            ['worker' => 'referral-worker', 'capability' => 'referral_invitation'],
        ],
        'order.created' => [
            ['worker' => 'customer-intelligence-worker', 'capability' => 'update_customer_360'],
        ],
        'product.back_in_stock' => [
            ['worker' => 'back-in-stock-worker', 'capability' => 'notify_matching_customers'],
        ],
        'inventory.size_available' => [
            ['worker' => 'back-in-stock-worker', 'capability' => 'notify_size_watchers'],
        ],
        'product.price_changed' => [
            ['worker' => 'price-drop-worker', 'capability' => 'wishlist_price_alerts'],
        ],
        'wishlist.product_price_drop' => [
            ['worker' => 'price-drop-worker', 'capability' => 'wishlist_price_alerts'],
        ],
        'cart.abandoned' => [
            ['worker' => 'cart-recovery-worker', 'capability' => 'recovery_message_after_delay'],
        ],
        'customer.reorder_due' => [
            ['worker' => 'reengagement-worker', 'capability' => 'reorder_nudge'],
        ],
        'customer.inactive' => [
            ['worker' => 'reengagement-worker', 'capability' => 'win_back_message'],
        ],
        'customer.at_risk' => [
            ['worker' => 'reengagement-worker', 'capability' => 'retention_checkin'],
        ],
        'customer.vip' => [
            ['worker' => 'whatsapp-worker', 'capability' => 'vip_recognition'],
        ],
        'new_product' => [
            ['worker' => 'recommendation-worker', 'capability' => 'match_new_product_to_customers'],
        ],
        'feedback.received' => [
            ['worker' => 'feedback-recovery-worker', 'capability' => 'feedback_triage'],
        ],
        'complaint.received' => [
            ['worker' => 'feedback-recovery-worker', 'capability' => 'service_recovery'],
        ],
        'schedule.daily' => [
            ['worker' => 'customer-intelligence-worker', 'capability' => 'refresh_profiles_and_detect_signals'],
            ['worker' => 'inventory-worker', 'capability' => 'daily_inventory_scan'],
            ['worker' => 'opportunity-worker', 'capability' => 'opportunity_sweep'],
            ['worker' => 'owner-insight-worker', 'capability' => 'daily_business_report'],
        ],
        'schedule.weekly' => [
            ['worker' => 'opportunity-worker', 'capability' => 'weekly_opportunity_review'],
        ],

        /*
        |------------------------------------------------------------------
        | AI Tool Registry era events (Phases 6-9, 18)
        |------------------------------------------------------------------
        */
        'whatsapp.message_received' => [
            // WhatsApp SaaS: governed tool-loop worker (bounded context,
            // thread-state gate, governance-gated delivery). The legacy
            // whatsapp-worker template auto-respond is no longer on the
            // inbound path (it bypassed governance on send).
            ['worker' => 'whatsapp-commerce-worker', 'capability' => 'auto-respond'],
        ],
        'whatsapp.message_sent' => [
            ['worker' => 'customer-intelligence-worker', 'capability' => 'record_engagement'],
        ],
        'product.low_stock' => [
            ['worker' => 'inventory-worker', 'capability' => 'daily_inventory_scan'],
            ['worker' => 'tenant-success-worker', 'capability' => 'opportunity_sweep'],
        ],
        'product.out_of_stock' => [
            ['worker' => 'tenant-success-worker', 'capability' => 'opportunity_sweep'],
        ],
        'social.post_created' => [
            ['worker' => 'smo-worker', 'capability' => 'optimize'],
        ],
        'social.post_published' => [
            ['worker' => 'analytics-worker', 'capability' => 'analyze'],
        ],
        'social.engagement_updated' => [
            ['worker' => 'tenant-success-worker', 'capability' => 'opportunity_sweep'],
        ],
        'social.content_imported' => [
            ['worker' => 'social-import-worker', 'capability' => 'sync'],
        ],
        'product.created_from_social' => [
            ['worker' => 'product-intelligence-worker', 'capability' => 'content_optimize'],
            ['worker' => 'seo-worker', 'capability' => 'optimize'],
        ],
        'product.created' => [
            ['worker' => 'product-intelligence-worker', 'capability' => 'intelligence_scan'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Default governance limits (tenant settings may override per worker)
    |--------------------------------------------------------------------------
    */
    'default_limits' => [
        'quiet_hours_start' => 21,
        'quiet_hours_end' => 8,
        'max_messages_per_customer_per_day' => 1,
        'cooldown_hours' => 48,
        'min_confidence' => 0.6,
        'cart_recovery_delay_hours' => 4,
        'max_cart_recovery_attempts' => 1,
    ],

    /*
    |--------------------------------------------------------------------------
    | WhatsApp conversation memory (WhatsApp SaaS Phase 5/9)
    |
    | Summaries are regenerated only after this many NEW inbound messages
    | since the last one (cost-bounded). The summary is prompt CONTEXT only —
    | never authoritative for inventory, pricing, payment or order data.
    |--------------------------------------------------------------------------
    */
    'whatsapp' => [
        'summary_min_new_inbound' => (int) env('WHATSAPP_SUMMARY_MIN_NEW_INBOUND', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Minimum output objectives (Phase 29) — targets, never quotas.
    | The AI reports shortfalls honestly instead of manufacturing activity.
    |--------------------------------------------------------------------------
    */
    'minimum_outputs' => [
        'weekly_upsell_opportunities' => 3,
        'weekly_reengagement_opportunities' => 5,
        'weekly_inventory_alerts' => 2,
        'weekly_referral_opportunities' => 2,
    ],

    /*
    |--------------------------------------------------------------------------
    | Message style defaults (tenant message_style overrides)
    |--------------------------------------------------------------------------
    */
    'message_style' => [
        'greeting' => 'Hi {name} 👋',
        'tone' => 'warm',
        'include_emoji' => true,
        'signature' => '',
    ],
];