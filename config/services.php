<?php

return [

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Cloud API (Phases 6.6, 18)
    |--------------------------------------------------------------------------
    |
    | Inbound webhook verification. APP_SECRET is the Meta app secret used to
    | verify X-Hub-Signature-256; VERIFY_TOKEN is the token you enter in the
    | Meta App dashboard during webhook subscription.
    |
    */
    'whatsapp' => [
        'app_id' => env('WHATSAPP_APP_ID'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v22.0'),
        // Meta WhatsApp Embedded Signup v4
        'embedded_signup_config_id' => env('META_EMBEDDED_SIGNUP_CONFIG_ID'),
        'embedded_signup_redirect_uri' => env('META_EMBEDDED_SIGNUP_REDIRECT_URI'),
    ],

    /*
    |--------------------------------------------------------------------------
    | WhatJet WhatsApp Business API (BSP)
    |--------------------------------------------------------------------------
    |
    | WhatJet is a WhatsApp Business Solution Provider. Tenants connect their
    |   WhatJet instance (phone number) using a WhatJet API key. All endpoints
    |   are configurable below so they can be adjusted to match WhatJet's
    |   actual API shape without touching code.
    |
    |   - base_url    : WhatJet API base URL (no trailing slash)
    |   - api_version : API version prefix, e.g. v1
    |   - api_key     : Platform-level default WhatJet API key (override per tenant)
    |   - webhook_secret : Shared secret used to validate inbound webhook signatures
    */
    'whatjet' => [
        'base_url' => env('WHATJET_BASE_URL', 'https://api.whatjet.com'),
        'api_version' => env('WHATJET_API_VERSION', 'v1'),
        'api_key' => env('WHATJET_API_KEY'),
        'webhook_secret' => env('WHATJET_WEBHOOK_SECRET'),
        'timeout' => (int) env('WHATJET_TIMEOUT', 30),
        'retries' => [
            'max' => (int) env('WHATJET_RETRIES_MAX', 2),
            'backoff_ms' => (int) env('WHATJET_RETRIES_BACKOFF_MS', 400),
        ],
        'timeouts' => [
            'connect' => (int) env('WHATJET_TIMEOUT_CONNECT', 5),
            'request' => (int) env('WHATJET_TIMEOUT_REQUEST', 30),
            'provisioning' => (int) env('WHATJET_TIMEOUT_PROVISIONING', 120),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'linkedin' => [
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        'redirect' => env('LINKEDIN_REDIRECT_URI'),
        'scopes' => [
            'r_liteprofile', // Basic profile information
            'r_emailaddress', // Email address
            'w_member_social', // Share on behalf of user
            'rw_organization_admin', // Manage organizations

        ],

    ],

    'facebook' => [
        'client_id' => env('FACEBOOK_APP_ID'),
        'client_secret' => env('FACEBOOK_APP_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI', 'https://themarketplace.com.ng/login/facebook/callback'),
        'scopes' => ['email', 'public_profile'],
    ],

    'twitter' => [
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        'redirect' => env('LINKEDIN_REDIRECT_URI'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Social inbound webhooks (Phase 3)
    |--------------------------------------------------------------------------
    |
    | One public route set per platform family, mirroring the WhatsApp
    | webhook pattern: Meta handshake + HMAC on every POST, tenant resolved
    | server-side from the platform account id. Hourly pull stays fallback.
    |
    */
    'social_webhook' => [
        'instagram' => [
            'app_secret' => env('INSTAGRAM_WEBHOOK_APP_SECRET', env('WHATSAPP_APP_SECRET')),
            'verify_token' => env('INSTAGRAM_WEBHOOK_VERIFY_TOKEN'),
        ],
        'facebook' => [
            'app_secret' => env('FACEBOOK_WEBHOOK_APP_SECRET', env('WHATSAPP_APP_SECRET')),
            'verify_token' => env('FACEBOOK_WEBHOOK_VERIFY_TOKEN'),
        ],
        'tiktok' => [
            'client_secret' => env('TIKTOK_WEBHOOK_CLIENT_SECRET'),
        ],
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
    ],

    'deepseek' => [
        'key' => env('DEEPSEEK_API_KEY'),
    ],

    'qwen' => [
        'key' => env('QWEN_API_KEY'),
    ],

    'kimi' => [
        'key' => env('MOONSHOT_API_KEY'),
    ],

    'groq' => [
        'key' => env('GROQ_API_KEY'),
    ],

    'store_creation' => [
        'amount' => env('STORE_CREATION_AMOUNT', 10.00),
    ],

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
    ],

     'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
        'ai_key' => env('GOOGLE_AI_KEY'),
        'key' => env('GOOGLE_AI_KEY'),
    ],
];
