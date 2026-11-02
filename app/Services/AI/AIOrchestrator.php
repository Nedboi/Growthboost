<?php

namespace App\Services\AI;

use App\Events\AI\AiEvent;
use App\Jobs\AI\ProcessAiEvent;
use App\Models\AI\AiEvent as AiEventModel;
use App\Models\AI\AiExecutionLog;
use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AiOrchestrator
{
    protected array $workerMap = [
        'seo-worker' => \App\Workers\AI\SeoWorker::class,
        'smo-worker' => \App\Workers\AI\SmoWorker::class,
        'content-worker' => \App\Workers\AI\ContentWorker::class,
        'customer-success-worker' => \App\Workers\AI\CustomerSuccessWorker::class,
        'analytics-worker' => \App\Workers\AI\AnalyticsWorker::class,
        'business-analytics-worker' => \App\Workers\AI\BusinessAnalyticsWorker::class,
        'seo-optimization-worker' => \App\Workers\AI\SeoOptimizationAiWorker::class,
        'whatsapp-worker' => \App\Workers\AI\WhatsAppAiWorker::class,
        'learning-worker' => \App\Workers\AI\LearningAiWorker::class,
        'recommendation-worker' => \App\Workers\AI\RecommendationAiWorker::class,
        'cross-sell-worker' => \App\Workers\AI\CrossSellAiWorker::class,
        'upsell-worker' => \App\Workers\AI\UpsellAiWorker::class,
        'inventory-worker' => \App\Workers\AI\InventoryAiWorker::class,
        'collaboration-worker' => \App\Workers\AI\CollaborationWorker::class,
        'matching-worker' => \App\Workers\AI\MatchingWorker::class,
        'ai-optimization' => \App\Workers\AI\AIOptimizationWorker::class,
        'social-import-worker' => \App\Workers\AI\SocialContentSyncWorker::class,
        'social-extraction-worker' => \App\Workers\AI\SocialProductExtractionWorker::class,
        'social-publish-worker' => \App\Workers\AI\SocialProductPublishWorker::class,

        // AI Workforce (audit & expansion): coordination + customer lifecycle.
        'customer-intelligence-worker' => \App\Workers\AI\CustomerIntelligenceAiWorker::class,
        'reengagement-worker' => \App\Workers\AI\ReengagementAiWorker::class,
        'back-in-stock-worker' => \App\Workers\AI\BackInStockAiWorker::class,
        'price-drop-worker' => \App\Workers\AI\PriceDropAiWorker::class,
        'cart-recovery-worker' => \App\Workers\AI\CartRecoveryAiWorker::class,
        'referral-worker' => \App\Workers\AI\ReferralAiWorker::class,
        'feedback-recovery-worker' => \App\Workers\AI\FeedbackRecoveryAiWorker::class,
        'opportunity-worker' => \App\Workers\AI\BusinessOpportunityAiWorker::class,
        'owner-insight-worker' => \App\Workers\AI\OwnerInsightAiWorker::class,

        // AI Tool Registry era: specialized workers with registry-scoped tools.
        'product-intelligence-worker' => \App\Workers\AI\ProductIntelligenceAiWorker::class,
        'social-media-worker' => \App\Workers\AI\SocialMediaWorker::class,
        'whatsapp-commerce-worker' => \App\Workers\AI\WhatsAppCommerceWorker::class,
        'tenant-success-worker' => \App\Workers\AI\TenantSuccessAiWorker::class,
    ];

    protected array $providerMap = [
        'groq' => [
            'text' => 'qwen/qwen3.8-27b',
            'image' => 'qwen/qwen3.8-27b',
        ],
        'openai' => [
            'text' => 'gpt-4',
            'image' => 'dall-e-3',
            'video' => 'kling-v1',
        ],
        'anthropic' => [
            'text' => 'claude-3-opus',
        ],
        'google' => [
            'text' => 'gemini-2.0-flash',
            'image' => 'gemini-2.0-flash',
        ],
    ];

    protected int $maxConcurrentWorkers = 5;

    protected array $workerHealth = [];

    protected array $quotaLimits = [];

    public function __construct()
    {
        $this->loadQuotaLimits();
    }

    public function route(AiEvent $event): mixed
    {
        $workerType = $event->workerType;
        $workerClass = $this->workerMap[$workerType] ?? null;

        if (! $workerClass) {
            Log::channel('ai')->warning('Unknown worker type', [
                'worker_type' => $workerType,
                'tenant_id' => $event->tenant->id,
            ]);

            return null;
        }

        if (! $this->canExecute($event)) {
            Log::channel('ai')->warning('Worker quota exceeded', [
                'worker_type' => $workerType,
                'tenant_id' => $event->tenant->id,
            ]);

            return $this->queueEvent($event);
        }

        return $this->executeWorker($event, $workerClass);
    }

    public function executeWorker(AiEvent $event, string $workerClass): mixed
    {
        $startTime = microtime(true);

        $executionLog = AiExecutionLog::create([
            'tenant_id' => $event->tenant->id,
            'worker_type' => $event->workerType,
            'task_type' => get_class($event),
            'input' => $event->payload,
            'started_at' => now(),
            'provider' => $event->payload['provider'] ?? null,
            'model' => $event->payload['model'] ?? null,
        ]);

        try {
            $worker = app($workerClass);

            if (! method_exists($worker, 'handle')) {
                throw new \Exception('Worker does not have handle method');
            }

            $result = $worker->handle($event);

            $durationMs = (int) ((microtime(true) - $startTime) * 1000);

            $executionLog->complete([
                'success' => true,
                'result' => $result,
            ], $event->payload['tokens_used'] ?? 0, $durationMs);

            $this->updateWorkerHealth($event->workerType, true);
            $this->trackTokenUsage($event->tenant->id, $event->payload['tokens_used'] ?? 0);

            return $result;
        } catch (\Throwable $e) {
            $durationMs = (int) ((microtime(true) - $startTime) * 1000);

            $executionLog->fail($e->getMessage());

            $this->updateWorkerHealth($event->workerType, false);

            Log::channel('ai')->error('Worker execution failed', [
                'worker_type' => $event->workerType,
                'tenant_id' => $event->tenant->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }

    public function queueEvent(AiEvent $event): mixed
    {
        return dispatch(new ProcessAiEvent($event));
    }

    protected function canExecute(AiEvent $event): bool
    {
        $tenantId = $event->tenant->id;
        $workerType = $event->workerType;

        $quotaKey = "ai_quota:{$tenantId}:{$workerType}";
        $quota = $this->quotaLimits[$tenantId] ?? [];

        if (isset($quota['max_concurrent']) && $this->getRunningWorkers($tenantId) >= $quota['max_concurrent']) {
            return false;
        }

        return true;
    }

    protected function getRunningWorkers(int $tenantId): int
    {
        $cacheKey = "running_workers:{$tenantId}";

        return Cache::get($cacheKey, 0);
    }

    protected function loadQuotaLimits(): void
    {
        $this->quotaLimits = Cache::get('ai_quota_limits', []);

        if (empty($this->quotaLimits)) {
            try {
                $this->quotaLimits = Tenant::with('subscriptions')->get()->keyBy('id')->mapWithKeys(function ($tenant) {
                    $subscription = $tenant->subscriptions()->running()->first();
                    $plan = $subscription?->plan;

                    return [
                        $tenant->id => [
                            'max_concurrent' => $plan?->features['max_concurrent_ai_workers'] ?? $this->maxConcurrentWorkers,
                            'token_limit' => $plan?->features['token_limit'] ?? 100000,
                        ],
                    ];
                })->toArray();

                Cache::put('ai_quota_limits', $this->quotaLimits, 3600);
            } catch (\Throwable $e) {
                // Tables may not exist yet (e.g., during migrations). Skip gracefully.
                $this->quotaLimits = [];
            }
        }
    }

    protected function updateWorkerHealth(string $workerType, bool $success): void
    {
        $key = "ai_worker_health:{$workerType}";
        $health = Cache::get($key, [
            'total' => 0,
            'successful' => 0,
            'failed' => 0,
        ]);

        $health['total']++;
        if ($success) {
            $health['successful']++;
        } else {
            $health['failed']++;
        }

        Cache::put($key, $health, 86400);
    }

    protected function trackTokenUsage(int $tenantId, int $tokens): void
    {
        $key = "ai_tokens_used:{$tenantId}";
        $current = Cache::get($key, 0);
        Cache::put($key, $current + $tokens, 86400);
    }

    public function selectProvider(string $taskType, array $capabilities = []): array
    {
        $preferredProvider = $capabilities['provider'] ?? null;

        if ($preferredProvider && isset($this->providerMap[$preferredProvider])) {
            $providerConfig = $this->providerMap[$preferredProvider];
            $model = $providerConfig[$taskType] ?? reset($providerConfig);

            return ['provider' => $preferredProvider, 'model' => $model];
        }

        foreach ($this->providerMap as $provider => $models) {
            if (isset($models[$taskType])) {
                return ['provider' => $provider, 'model' => $models[$taskType]];
            }
        }

        return ['provider' => 'openai', 'model' => 'gpt-4'];
    }

    public function executeParallel(array $events): array
    {
        $results = [];
        $promises = [];

        foreach ($events as $event) {
            $promises[] = function () use ($event, &$results) {
                $results[] = $this->route($event);
            };
        }

        foreach ($promises as $promise) {
            $promise();
        }

        return $results;
    }

    public function mergeResults(array $results): array
    {
        $merged = [
            'success' => true,
            'results' => [],
            'errors' => [],
        ];

        foreach ($results as $result) {
            if (isset($result['status']) && $result['status'] === false) {
                $merged['success'] = false;
                $merged['errors'][] = $result['message'] ?? 'Unknown error';
            } else {
                $merged['results'][] = $result;
            }
        }

        return $merged;
    }

    public function retryFailed(AiEventModel $eventModel, int $maxRetries = 3): bool
    {
        if ($eventModel->attempt >= $maxRetries) {
            return false;
        }

        $eventModel->incrementAttempt();
        $eventModel->status = 'pending';
        $eventModel->error_message = null;
        $eventModel->save();

        $tenant = Tenant::find($eventModel->tenant_id);

        if (! $tenant) {
            return false;
        }

        $event = new \App\Events\AI\GenericAiEvent(
            $tenant,
            $eventModel->worker_type,
            $eventModel->payload,
            $eventModel->correlation_id,
            $eventModel->priority,
            $eventModel->attempt + 1
        );

        $this->queueEvent($event);

        return true;
    }

    public function getWorkerHealth(string $workerType): array
    {
        return Cache::get("ai_worker_health:{$workerType}", [
            'total' => 0,
            'successful' => 0,
            'failed' => 0,
        ]);
    }

    public function getWorkerStatus(): array
    {
        $status = [];

        foreach (array_keys($this->workerMap) as $workerType) {
            $status[$workerType] = $this->getWorkerHealth($workerType);
        }

        return $status;
    }

    public function enforceTenantQuota(Tenant $tenant, string $operation): bool
    {
        $cacheKey = "tenant_quota:{$tenant->id}";
        $usage = Cache::get($cacheKey, ['tokens' => 0, 'requests' => 0]);

        $limits = $tenant->usageLimits()->first();

        if ($limits && $limits->tokens_used >= ($limits->tokens_limit ?? 0)) {
            return false;
        }

        return true;
    }

    public function emit(string $eventName, Tenant $tenant, array $payload = []): AiEvent
    {
        $eventClass = "App\\Events\\AI\\{$eventName}";

        if (! class_exists($eventClass)) {
            // AiEvent itself is abstract; use the concrete generic event.
            $eventClass = \App\Events\AI\GenericAiEvent::class;
        }

        $event = new $eventClass($tenant, $payload['worker_type'] ?? 'generic', $payload);

        return $this->dispatch($event);
    }

    /**
     * SLE EVENT INTERPRETATION (Phase 22/23)
     *
     * Interprets a business/SLE event type and delegates to every worker
     * registered against it in config/ai-workforce.php event_registry.
     * Workers whose tenant mode is DISABLED are skipped; APPROVAL_REQUIRED
     * workers still run (they gate their own sends through governance).
     *
     * @return array results keyed by worker type
     */
    public function interpretEvent(string $eventType, Tenant $tenant, array $payload = []): array
    {
        $registry = config('ai-workforce.event_registry', []);
        $registrations = $registry[$eventType] ?? [];

        if (empty($registrations)) {
            Log::channel('ai')->info('No workers registered for event', [
                'event_type' => $eventType,
                'tenant_id' => $tenant->id,
            ]);

            return [];
        }

        $results = [];
        $settings = app(\App\Services\AI\Workforce\WorkerSettingsService::class);

        foreach ($registrations as $registration) {
            $workerType = $registration['worker'];
            $workerClass = $this->workerMap[$workerType] ?? null;

            if (! $workerClass) {
                continue;
            }

            if (! $settings->isEnabled($tenant, $workerType)) {
                $results[$workerType] = ['status' => 'skipped', 'reason' => 'worker_disabled'];
                continue;
            }

            try {
                $event = new \App\Events\AI\GenericAiEvent(
                    $tenant,
                    $workerType,
                    array_merge($payload, [
                        'action' => $registration['capability'],
                        'sle_event' => $eventType,
                        'trigger_event' => $eventType,
                    ])
                );

                $results[$workerType] = $this->executeWorker($event, $workerClass);
            } catch (\Throwable $e) {
                // One worker failing must not break the chain (Phase 33).
                Log::channel('ai')->error('Worker failed during event interpretation', [
                    'event_type' => $eventType,
                    'worker' => $workerType,
                    'tenant_id' => $tenant->id,
                    'error' => $e->getMessage(),
                ]);

                $results[$workerType] = ['status' => 'failed', 'error' => $e->getMessage()];
            }
        }

        return $results;
    }

    /**
     * Full workforce status for the Remote Command Center (Phase 30).
     */
    public function getWorkforceStatus(Tenant $tenant): array
    {
        $settings = app(\App\Services\AI\Workforce\WorkerSettingsService::class);

        $descriptions = [
            'whatsapp-worker' => 'WhatsApp conversations & proactive messages',
            'customer-intelligence-worker' => 'Customer 360 & lifecycle signals',
            'recommendation-worker' => 'Personalized recommendations',
            'upsell-worker' => 'Upsell opportunities & bundles',
            'cross-sell-worker' => 'Cross-sell from transaction history',
            'inventory-worker' => 'Stock monitoring & demand intelligence',
            'reengagement-worker' => 'Reorder nudges & win-back',
            'back-in-stock-worker' => 'Back-in-stock & size alerts',
            'price-drop-worker' => 'Wishlist price-drop alerts',
            'cart-recovery-worker' => 'Abandoned cart recovery',
            'referral-worker' => 'Permission-based referrals',
            'feedback-recovery-worker' => 'Feedback triage & service recovery',
            'opportunity-worker' => 'Business opportunity detection',
            'owner-insight-worker' => 'Daily owner business report',
            'seo-worker' => 'SEO content generation',
            'smo-worker' => 'Social media optimization',
            'content-worker' => 'Marketing content',
            'customer-success-worker' => 'Customer success campaigns',
            'analytics-worker' => 'Business analytics',
            'business-analytics-worker' => 'Analytics assistant (tool-loop, read-only)',
            'seo-optimization-worker' => 'SEO/SMO optimization (tool-loop, drafts)',
            'learning-worker' => 'Outcome learning',
            'collaboration-worker' => 'Growth network collaboration',
            'matching-worker' => 'Merchant matching',
            'ai-optimization' => 'Content optimization',
            'social-import-worker' => 'Social content sync',
            'social-extraction-worker' => 'Social post -> product draft',
            'social-publish-worker' => 'Product draft publishing',
            'product-intelligence-worker' => 'Product understanding & optimization',
            'tenant-success-worker' => 'Merchant growth assistant (Today & Business)',
        ];

        $workers = [];
        foreach ($this->workerMap as $type => $class) {
            $health = $this->getWorkerHealth($type);
            $workers[] = [
                'worker_type' => $type,
                'name' => $descriptions[$type] ?? $type,
                'mode' => $settings->modeFor($tenant, $type),
                'health' => $health,
                'success_rate' => ($health['total'] ?? 0) > 0
                    ? round((($health['successful'] ?? 0) / $health['total']) * 100, 1)
                    : null,
            ];
        }

        return $workers;
    }

    protected function dispatch(AiEvent $event): AiEvent
    {
        Log::channel('ai')->info('AI Event Dispatched', [
            'event' => get_class($event),
            'tenant_id' => $event->tenant->id,
            'worker_type' => $event->workerType,
            'correlation_id' => $event->correlationId,
            'priority' => $event->priority,
        ]);

        if ($event->priority < 3) {
            return $this->executeWorker($event, $this->workerMap[$event->workerType]);
        }

        $this->queueEvent($event);

        return $event;
    }

    /**
     * AI ORCHESTRATOR TASK DISPATCH (Phase 5)
     *
     * Deterministic worker selection for merchant-facing / event tasks.
     * The orchestrator decides:
     *   1. which specialized worker handles the task,
     *   2. which tools that worker is allowed (ToolRegistry permissions),
     *   3. whether human approval applies (WorkerSettingsService mode + tool risk),
     *   4. immediate vs queued execution (priority),
     *   5. the tenant context (resolved server-side, NEVER from user input),
     *   6. which SLE event triggered the task (kept for observability).
     *
     * The orchestrator never executes a tool the selected worker is not
     * authorized for — the registry would deny it anyway.
     */
    public function dispatchTask(Tenant $tenant, string $taskType, array $payload = [], ?int $priority = null): array
    {
        $workerType = $this->resolveWorkerForTask($taskType);

        if (! $workerType) {
            Log::channel('ai')->warning('No worker mapped for task type', [
                'tenant_id' => $tenant->id,
                'task_type' => $taskType,
            ]);

            return ['status' => 'error', 'error_code' => 'NO_WORKER_FOR_TASK', 'message' => 'No specialized worker is mapped for this task.'];
        }

        // 1. Tenant worker mode gates the whole task (human control).
        $settings = app(\App\Services\AI\Workforce\WorkerSettingsService::class);

        if (! $settings->isEnabled($tenant, $workerType)) {
            return ['status' => 'skipped', 'worker' => $workerType, 'reason' => 'worker_disabled'];
        }

        // 2. Build the event with the resolved worker + tenant context.
        $event = new \App\Events\AI\GenericAiEvent(
            $tenant,
            $workerType,
            array_merge($payload, [
                'task_type' => $taskType,
                'sle_event' => $payload['sle_event'] ?? null,
            ]),
            $payload['correlation_id'] ?? null,
            $priority ?? 5
        );

        // 3. Approval-required workers still run (they gate their own sends);
        //    the registry + governance enforce per-tool approval.
        try {
            $result = $this->executeWorker($event, $this->workerMap[$workerType]);
            $status = is_array($result) && isset($result['status']) ? $result['status'] : 'completed';

            return ['status' => $status === 'error' ? 'failed' : $status, 'worker' => $workerType, 'result' => $result];
        } catch (\Throwable $e) {
            Log::channel('ai')->error('Task dispatch failed', [
                'tenant_id' => $tenant->id,
                'task_type' => $taskType,
                'worker' => $workerType,
                'error' => $e->getMessage(),
            ]);

            return ['status' => 'failed', 'worker' => $workerType, 'error' => 'task_execution_failed'];
        }
    }

    /**
     * Deterministic task -> worker selection. Extend this map as new
     * specialized workers are introduced; it is the single place where
     * routing policy lives (Phases 5/6).
     */
    protected function resolveWorkerForTask(string $taskType): ?string
    {
        return match ($taskType) {
            'product.intelligence_scan',
            'product.content_optimize',
            'product.gap_analysis' => 'product-intelligence-worker',
            'product.created_from_social',
            'product.draft_review' => 'social-extraction-worker',
            'product.publish_draft' => 'social-publish-worker',
            'social.content_optimize',
            'social.content_generate',
            'social.content_audit',
            'social.post_draft' => 'smo-worker',
            'seo.optimize_product',
            'seo.audit' => 'seo-worker',
            'customer.intelligence_refresh',
            'customer.reorder_signal' => 'customer-intelligence-worker',
            'whatsapp.inbound_message' => 'whatsapp-worker',
            'whatsapp.recommend' => 'whatsapp-worker',
            'growth.daily_report',
            'growth.opportunity_sweep',
            'growth.assistant_query' => 'tenant-success-worker',
            'recommendation.generate' => 'recommendation-worker',
            'inventory.low_stock_scan' => 'inventory-worker',
            default => null,
        };
    }

    /**
     * Tool access summary for a worker (used by the assistant endpoint and
     * observability). Returns tool schemas the worker is allowed to invoke.
     */
    public function toolSchemasForWorker(string $workerType): array
    {
        return app(\App\Services\AI\Tools\ToolRegistry::class)->schemasForWorker($workerType);
    }
}
