<?php

return [
    'default' => [
        'queue' => env('AI_QUEUE', 'ai-low'),
        'timeout' => env('AI_TIMEOUT', 60),
        'max_retries' => env('AI_MAX_RETRIES', 3),
        'retry_backoff' => env('AI_RETRY_BACKOFF', [5, 10, 20, 40]),
    ],

    'queues' => [
        'high' => env('AI_HIGH_QUEUE', 'ai-high'),
        'medium' => env('AI_MEDIUM_QUEUE', 'ai-medium'),
        'low' => env('AI_LOW_QUEUE', 'ai-low'),
        'batch' => env('AI_BATCH_QUEUE', 'ai-batch'),
    ],

    'workers' => [
        'store' => [
            'class' => \App\AI\Workers\StoreWorker::class,
            'events' => ['store.created', 'store.updated', 'store.deleted'],
            'queue' => 'ai-high',
            'timeout' => 45,
        ],
        'product' => [
            'class' => \App\AI\Workers\ProductWorker::class,
            'events' => ['product.created', 'product.updated', 'product.price_changed', 'product.inventory_changed'],
            'queue' => 'ai-medium',
            'timeout' => 30,
        ],
        'customer' => [
            'class' => \App\AI\Workers\CustomerWorker::class,
            'events' => ['customer.registered', 'customer.viewed_product', 'customer.birthday', 'cart.abandoned'],
            'queue' => 'ai-medium',
            'timeout' => 25,
        ],
        'order' => [
            'class' => \App\AI\Workers\OrderWorker::class,
            'events' => ['order.created', 'order.completed'],
            'queue' => 'ai-high',
            'timeout' => 35,
        ],
        'notification' => [
            'class' => \App\AI\Workers\NotificationWorker::class,
            'events' => ['notification.sent', 'notification.failed'],
            'queue' => 'ai-low',
            'timeout' => 20,
        ],
    ],

    'logging' => [
        'enabled' => env('AI_LOGGING_ENABLED', true),
        'channel' => env('AI_LOG_CHANNEL', 'ai'),
        'level' => env('AI_LOG_LEVEL', 'info'),
    ],

    'features' => [
        'auto_discovery' => env('AI_AUTO_DISCOVERY', true),
        'event_tracking' => env('AI_EVENT_TRACKING', true),
        'retry_on_failure' => env('AI_RETRY_ON_FAILURE', true),
        'dashboard_notifications' => env('AI_DASHBOARD_NOTIFICATIONS', true),
    ],

    'schedules' => [
        'daily' => env('AI_DAILY_SCHEDULE', '0 0 * * *'),
        'weekly' => env('AI_WEEKLY_SCHEDULE', '0 0 * * 0'),
        'monthly' => env('AI_MONTHLY_SCHEDULE', '0 0 1 * *'),
    ],
];