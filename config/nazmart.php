<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Nazmart integration (GrowthBoost side)
    |--------------------------------------------------------------------------
    | Server-to-server client for the Nazmart commerce engine. Secrets come
    | from the environment only and are never logged or exposed to the UI.
    */

    'enabled' => (bool) env('NAZMART_INTEGRATION_ENABLED', false),

    'base_url' => env('NAZMART_BASE_URL', 'http://localhost'),

    'client_id' => env('NAZMART_CLIENT_ID', 'growthboost'),

    'signing_secret' => env('NAZMART_SIGNING_SECRET'),

    // Browser SSO entry point on the Nazmart installation.
    'sso_url' => env('NAZMART_SSO_URL'),

    'timeouts' => [
        'connect' => (int) env('NAZMART_TIMEOUT_CONNECT', 5),
        'request' => (int) env('NAZMART_TIMEOUT_REQUEST', 30),
        // Store provisioning runs tenant migrations server-side; allow longer.
        'provisioning' => (int) env('NAZMART_TIMEOUT_PROVISIONING', 150),
    ],

    'retries' => [
        'max' => (int) env('NAZMART_RETRY_MAX', 2),
        'backoff_ms' => (int) env('NAZMART_RETRY_BACKOFF_MS', 400),
    ],

    // Product-post feature toggle (Phase 4).
    'product_post_enabled' => (bool) env('NAZMART_PRODUCT_POST_ENABLED', true),

];
