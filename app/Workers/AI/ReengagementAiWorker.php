<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\AI\CustomerProfile;
use App\Models\Product;
use App\Models\User;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AI\Workforce\AiGovernanceService;
use Illuminate\Support\Facades\Log;

/**
 * ReengagementAiWorker
 *
 * Detects and acts on:
 *   customer.reorder_due  -> "Your favourite X is available today"
 *   customer.inactive     -> gentle win-back, never spammy
 *   customer.at_risk      -> retention check-in
 *
 * Every message is personalized from the customer's ACTUAL purchase history,
 * passes the governance gate (opt-in / quiet hours / frequency / dedupe),
 * and is recorded in the proactive-message ledger either way.
 */
class ReengagementAiWorker extends AiWorker
{
    protected string $name = 'Customer Re-engagement Worker';

    protected string $type = 'reengagement-worker';

    public function __construct(
        protected AiGovernanceService $governance,
    ) {}

    protected function execute(AiEvent $event): mixed
    {
        $tenant = $event->tenant;
        $action = $event->payload['action'] ?? ($event->payload['sle_signal'] === 'customer.inactive' ? 'win_back_message' : 'reorder_nudge');

        return match ($action) {
            'reorder_nudge' => $this->reorderNudge($event),
            'win_back_message' => $this->winBack($event),
            'retention_checkin' => $this->retentionCheckin($event),
            default => ['status' => 'error', 'message' => "Unknown action '{$action}'"],
        };
    }

    protected function reorderNudge(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $userId = (int) ($event->payload['user_id'] ?? 0);

        if ($userId <= 0) {
            return ['status' => 'error', 'message' => 'user_id required'];
        }

        $user = User::where('tenant_id', $tenant->id)->find($userId);
        $profile = CustomerProfile::forTenant($tenant->id)->where('user_id', $userId)->first();

        if (!$user || !$profile) {
            return ['status' => 'error', 'message' => 'Customer not found in tenant'];
        }

        // Pick the customer's actual favourite product that is available today.
        $favouriteName = null;
        foreach ((array) data_get($profile->facts, 'favourite_products', []) as $fav) {
            $product = Product::forTenant($tenant->id)
                ->active()
                ->inStock()
                ->where('name', $fav['name'] ?? '')
                ->first();
            if ($product) {
                $favouriteName = $product->name;
                break;
            }
        }

        $daysOverdue = (int) ($event->payload['days_overdue'] ?? 0);
        $firstName = explode(' ', trim($user->name))[0] ?: 'there';

        $message = sprintf(
            "%s

We haven't seen you in a little while.%s%s

Would you like me to help you order?",
            $this->greeting($tenant, $firstName),
            $favouriteName ? " Your favourite {$favouriteName} is available today." : '',
            $daysOverdue > 0 ? '' : ''
        );

        return $this->sendThroughGovernance($tenant, [
            'user_id' => $userId,
            'phone' => $user->phone,
            'worker_type' => $this->type,
            'trigger_event' => 'customer.reorder_due',
            'idempotency_key' => "reorder:{$tenant->id}:{$userId}:".now()->format('Ymd'),
            'confidence' => 0.8,
            'reason' => "Customer orders every {$profile->avg_order_interval_days} days; currently {$daysOverdue} days overdue.",
        ], $message);
    }

    protected function winBack(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $userId = (int) ($event->payload['user_id'] ?? 0);

        $user = User::where('tenant_id', $tenant->id)->find($userId);
        if (!$user) {
            return ['status' => 'error', 'message' => 'Customer not found in tenant'];
        }

        $daysInactive = (int) ($event->payload['days_inactive'] ?? 0);
        $firstName = explode(' ', trim($user->name))[0] ?: 'there';

        $message = sprintf(
            "%s

It's been a while — we miss you! New pieces have arrived since your last visit.

Would you like to see what's new?",
            $this->greeting($tenant, $firstName)
        );

        return $this->sendThroughGovernance($tenant, [
            'user_id' => $userId,
            'phone' => $user->phone,
            'worker_type' => $this->type,
            'trigger_event' => 'customer.inactive',
            'idempotency_key' => "winback:{$tenant->id}:{$userId}:".now()->format('Ym'),
            'confidence' => 0.7,
            'reason' => "No order for {$daysInactive} days (2x their normal interval).",
        ], $message);
    }

    protected function retentionCheckin(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $userId = (int) ($event->payload['user_id'] ?? 0);

        $user = User::where('tenant_id', $tenant->id)->find($userId);
        if (!$user) {
            return ['status' => 'error', 'message' => 'Customer not found in tenant'];
        }

        $firstName = explode(' ', trim($user->name))[0] ?: 'there';

        $message = sprintf(
            "%s

Just checking in — is there anything you've been looking for? We'd love to help you find it.",
            $this->greeting($tenant, $firstName)
        );

        return $this->sendThroughGovernance($tenant, [
            'user_id' => $userId,
            'phone' => $user->phone,
            'worker_type' => $this->type,
            'trigger_event' => 'customer.at_risk',
            'idempotency_key' => "atrisk:{$tenant->id}:{$userId}:".now()->format('Ym'),
            'confidence' => 0.65,
            'reason' => 'Churn risk high based on missed reorder windows.',
        ], $message);
    }

    /**
     * Governance gate + WhatsApp send + ledger record.
     */
    protected function sendThroughGovernance(\App\Models\Tenant $tenant, array $input, string $message): array
    {
        $result = $this->governance->gateAndSend(
            $tenant,
            $input,
            $message,
            function (array $input, string $message) use ($tenant) {
                return app(WhatsAppSender::class)->send($tenant, $input['phone'], $message);
            }
        );

        try {
            app(ServiceLevelEngine::class)->trackActivity($tenant, 'customer_reengagement', $this->type, [
                'activity_id' => (string) ($result['ledger_id'] ?? ''),
                'status' => $result['status'],
                'approval_required' => $result['status'] === 'approval_required',
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('SLE tracking failed for re-engagement', ['error' => $e->getMessage()]);
        }

        return ['status' => 'success', 'outcome' => $result];
    }

    /**
     * Tenant-configurable greeting with {name} placeholder.
     */
    protected function greeting(\App\Models\Tenant $tenant, string $name): string
    {
        $style = array_merge(
            config('ai-workforce.message_style', []),
            \App\Models\AI\WorkerSetting::where('tenant_id', $tenant->id)
                ->where('worker_type', $this->type)
                ->value('message_style') ?? []
        );

        $greeting = str_replace('{name}', $name, $style['greeting'] ?? "Hi {$name} 👋");

        return $style['include_emoji'] ?? true ? $greeting : preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', '', $greeting);
    }
}