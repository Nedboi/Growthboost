<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AI\Workforce\CustomerIntelligenceService;
use Illuminate\Support\Facades\Log;

/**
 * CustomerIntelligenceAiWorker
 *
 * Owns Customer 360 per tenant.
 *
 * OBSERVE : order.completed / order.created / schedule.daily events
 * UNDERSTAND: purchase history, favourite products/categories, sizes,
 *             colours, reorder rhythm, VIP qualification
 * DECIDE  : which customers are reorder_due / inactive / at_risk / vip
 * ACT     : persist profile; emit SLE signals for downstream workers
 * VERIFY  : profile row written with facts/predictions separated
 * RECORD  : SLE activity log entry
 */
class CustomerIntelligenceAiWorker extends AiWorker
{
    protected string $name = 'Customer Intelligence Worker';

    protected string $type = 'customer-intelligence-worker';

    public function __construct(
        protected CustomerIntelligenceService $intelligence,
    ) {}

    protected function execute(AiEvent $event): mixed
    {
        $tenant = $event->tenant;
        $action = $event->payload['action'] ?? 'update_customer_360';

        return match ($action) {
            'update_customer_360' => $this->updateSingleCustomer($event),
            'refresh_profiles_and_detect_signals' => $this->refreshAllAndDetect($event),
            default => ['status' => 'error', 'message' => "Unknown action '{$action}'"],
        };
    }

    /**
     * Rebuild one customer's 360 after an order event and emit follow-up
     * signals when their behaviour changes.
     */
    protected function updateSingleCustomer(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $userId = (int) ($event->payload['user_id'] ?? 0);

        if ($userId <= 0) {
            return ['status' => 'error', 'message' => 'user_id required'];
        }

        $profile = $this->intelligence->buildProfile($tenant, $userId);

        if (!$profile) {
            // Missing customer in THIS tenant — never fall back to other tenants.
            return ['status' => 'error', 'message' => 'Customer not found in tenant'];
        }

        $signals = [];

        if ($profile->isReorderDue()) {
            $signals[] = 'customer.reorder_due';
        }

        if (($profile->predictions['churn_risk'] ?? '') === 'high') {
            $signals[] = 'customer.at_risk';
        }

        if ($profile->tier === \App\Models\AI\CustomerProfile::TIER_VIP) {
            $signals[] = 'customer.vip';
        }

        foreach ($signals as $signal) {
            app(\App\Services\AI\AiOrchestrator::class)->emit('schedule.daily', $tenant, [
                'worker_type' => $this->type,
                'sle_signal' => $signal,
                'user_id' => $userId,
                'trigger_event' => $signal,
            ]);
        }

        try {
            app(ServiceLevelEngine::class)->trackActivity($tenant, 'customer_profile_updated', $this->type, [
                'activity_id' => (string) $profile->id,
                'business_impact' => count($signals),
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('SLE tracking failed for customer intelligence', ['error' => $e->getMessage()]);
        }

        return [
            'status' => 'success',
            'user_id' => $userId,
            'tier' => $profile->tier,
            'order_count' => $profile->order_count,
            'reorder_interval_days' => $profile->avg_order_interval_days,
            'signals_emitted' => $signals,
        ];
    }

    /**
     * Daily sweep: refresh profiles for active customers and detect
     * reorder-due / inactive cohorts for the re-engagement worker.
     */
    protected function refreshAllAndDetect(AiEvent $event): array
    {
        $tenant = $event->tenant;

        // Refresh profiles of customers who ordered in the last 90 days.
        $activeUserIds = \Illuminate\Support\Facades\DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('created_at', '>=', now()->subDays(90))
            ->distinct()
            ->pluck('user_id');

        $refreshed = 0;
        foreach ($activeUserIds as $userId) {
            if ($this->intelligence->buildProfile($tenant, (int) $userId)) {
                $refreshed++;
            }
        }

        $reorderDue = $this->intelligence->findReorderDueCustomers($tenant);
        $inactive = $this->intelligence->findInactiveCustomers($tenant);

        // Hand detected cohorts to the re-engagement worker via orchestrator.
        $orchestrator = app(\App\Services\AI\AiOrchestrator::class);

        foreach (array_slice($reorderDue, 0, 25) as $customer) {
            $orchestrator->emit('schedule.daily', $tenant, [
                'worker_type' => 'reengagement-worker',
                'action' => 'reorder_nudge',
                'sle_signal' => 'customer.reorder_due',
                'user_id' => $customer['user_id'],
                'days_overdue' => $customer['days_overdue'],
                'favourite_products' => $customer['favourite_products'],
            ]);
        }

        foreach (array_slice($inactive, 0, 15) as $customer) {
            $orchestrator->emit('schedule.daily', $tenant, [
                'worker_type' => 'reengagement-worker',
                'action' => 'win_back_message',
                'sle_signal' => 'customer.inactive',
                'user_id' => $customer['user_id'],
                'days_inactive' => $customer['days_inactive'],
                'favourite_products' => $customer['favourite_products'],
            ]);
        }

        return [
            'status' => 'success',
            'profiles_refreshed' => $refreshed,
            'reorder_due_detected' => count($reorderDue),
            'inactive_detected' => count($inactive),
        ];
    }
}