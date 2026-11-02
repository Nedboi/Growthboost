<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AI\AiOpportunity;
use App\Models\AI\CustomerProfile;
use App\Models\AI\ProactiveMessage;
use App\Services\AI\AiOrchestrator;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AI\Workforce\GrowthOpportunityService;
use App\Services\AI\Workforce\WorkerSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * WorkforceController — Remote Command Center (Phase 30/31).
 *
 * Exposes the entire AI workforce to the owner:
 *   - WORKERS: status + mode + health per worker
 *   - ACTIVE OPPORTUNITIES: grouped counts + list
 *   - ACTIONS: messages sent/suppressed, approvals pending
 *   - WORKER HEALTH: success rate, events processed, escalations
 *   - HUMAN CONTROL: enable/disable/pause/approve/reject/change limits
 */
class WorkforceController extends Controller
{
    public function __construct(
        protected AiOrchestrator $orchestrator,
        protected WorkerSettingsService $settings,
        protected GrowthOpportunityService $opportunities,
    ) {}

    /**
     * GET /api/ai/workforce
     * Full command-center snapshot.
     */
    public function index(Request $request): JsonResponse
    {
        $tenant = app('tenant');

        return response()->json([
            'workers' => $this->orchestrator->getWorkforceStatus($tenant),
            'active_opportunities' => $this->opportunities->activeSummary($tenant),
            'actions' => $this->actionMetrics($tenant),
            'customer_intelligence' => [
                'profiles' => CustomerProfile::forTenant($tenant->id)->count(),
                'vip_customers' => CustomerProfile::forTenant($tenant->id)->where('tier', 'vip')->count(),
                'reorder_due_now' => collect($this->reorderDueCount($tenant)),
            ],
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * GET /api/ai/workforce/workers
     */
    public function workers(Request $request): JsonResponse
    {
        $tenant = app('tenant');

        return response()->json(['workers' => $this->orchestrator->getWorkforceStatus($tenant)]);
    }

    /**
     * POST /api/ai/workforce/workers/{workerType}/mode
     * Body: { mode: auto|approval_required|human_only|disabled }
     */
    public function setMode(Request $request, string $workerType): JsonResponse
    {
        $tenant = app('tenant');
        $mode = (string) $request->input('mode');

        try {
            $setting = $this->settings->setMode($tenant, $workerType, $mode);
        } catch (\InvalidArgumentException) {
            return response()->json(['message' => 'Invalid mode'], 422);
        }

        return response()->json([
            'message' => "Worker '{$workerType}' mode set to '{$mode}'",
            'worker_type' => $workerType,
            'mode' => $setting->mode,
        ]);
    }

    /**
     * POST /api/ai/workforce/workers/{workerType}/limits
     * Body: { quiet_hours_start, quiet_hours_end, cooldown_hours, ... }
     */
    public function setLimits(Request $request, string $workerType): JsonResponse
    {
        $tenant = app('tenant');
        $limits = (array) $request->input('limits', []);

        $this->settings->setLimits($tenant, $workerType, $limits);

        return response()->json([
            'message' => "Limits updated for '{$workerType}'",
            'limits' => $this->settings->limitsFor($tenant, $workerType),
        ]);
    }

    /**
     * POST /api/ai/workforce/workers/{workerType}/pause  Body: { hours }
     */
    public function pause(Request $request, string $workerType): JsonResponse
    {
        $tenant = app('tenant');
        $hours = max(1, (int) $request->input('hours', 24));

        $this->settings->pause($tenant, $workerType, $hours);

        return response()->json(['message' => "'{$workerType}' paused for {$hours}h"]);
    }

    /**
     * POST /api/ai/workforce/workers/{workerType}/resume
     */
    public function resume(string $workerType): JsonResponse
    {
        $tenant = app('tenant');
        $this->settings->resume($tenant, $workerType);

        return response()->json(['message' => "'{$workerType}' resumed"]);
    }

    /**
     * GET /api/ai/workforce/opportunities
     */
    public function opportunities(Request $request): JsonResponse
    {
        $tenant = app('tenant');

        $query = AiOpportunity::where('tenant_id', $tenant->id)
            ->orderByDesc('priority')
            ->orderByDesc('confidence');

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        } else {
            $query->whereIn('status', ['pending', 'approved']);
        }

        return response()->json([
            'opportunities' => $query->limit(50)->get(),
            'summary_by_type' => $this->opportunities->activeSummary($tenant),
        ]);
    }

    /**
     * GET /api/ai/workforce/messages — governance ledger (sent + suppressed).
     */
    public function messages(Request $request): JsonResponse
    {
        $tenant = app('tenant');

        $query = ProactiveMessage::forTenant($tenant->id)
            ->with('user:id,name,phone')
            ->orderByDesc('created_at');

        if ($state = $request->input('state')) {
            $query->where('state', $state);
        }

        return response()->json(['messages' => $query->limit(100)->get()]);
    }

    /**
     * POST /api/ai/workforce/messages/{id}/approve
     * Owner approves a pending proactive message -> send it now.
     */
    public function approveMessage(Request $request, int $id): JsonResponse
    {
        $tenant = app('tenant');

        $message = ProactiveMessage::forTenant($tenant->id)
            ->where('state', ProactiveMessage::STATE_APPROVAL_PENDING)
            ->find($id);

        if (!$message) {
            return response()->json(['message' => 'Pending message not found'], 404);
        }

        $user = \App\Models\User::where('tenant_id', $tenant->id)->find($message->user_id);

        if (!$user?->phone) {
            $message->update(['state' => ProactiveMessage::STATE_FAILED, 'suppress_reason' => 'no_phone_on_approval']);

            return response()->json(['message' => 'Customer no longer reachable'], 422);
        }

        $result = app(\App\Services\AI\Workforce\WhatsAppSender::class)->send($tenant, $user->phone, (string) $message->message);

        $message->update([
            'state' => ($result['success'] ?? false) ? ProactiveMessage::STATE_SENT : ProactiveMessage::STATE_FAILED,
            'sent_at' => ($result['success'] ?? false) ? now() : null,
            'suppress_reason' => ($result['success'] ?? false) ? null : 'send_failed_on_approval',
        ]);

        return response()->json([
            'message' => ($result['success'] ?? false) ? 'Message sent' : 'Send failed',
            'ledger_id' => $message->id,
        ]);
    }

    /**
     * POST /api/ai/workforce/messages/{id}/reject
     */
    public function rejectMessage(int $id): JsonResponse
    {
        $tenant = app('tenant');

        $updated = ProactiveMessage::forTenant($tenant->id)
            ->where('state', ProactiveMessage::STATE_APPROVAL_PENDING)
            ->where('id', $id)
            ->update(['state' => ProactiveMessage::STATE_SUPPRESSED, 'suppress_reason' => 'rejected_by_owner']);

        abort_unless($updated > 0, 404);

        return response()->json(['message' => 'Message rejected']);
    }

    /**
     * POST /api/ai/workforce/events/{eventType}
     * Manually trigger SLE event interpretation (also used by webhooks).
     */
    public function triggerEvent(Request $request, string $eventType): JsonResponse
    {
        $tenant = app('tenant');

        $results = $this->orchestrator->interpretEvent(
            $eventType,
            $tenant,
            (array) $request->input('payload', [])
        );

        return response()->json([
            'event_type' => $eventType,
            'workers_triggered' => array_keys($results),
            'results' => $results,
        ]);
    }

    /**
     * GET /api/ai/workforce/health — aggregate worker health.
     */
    public function health(): JsonResponse
    {
        $tenant = app('tenant');

        $workers = $this->orchestrator->getWorkforceStatus($tenant);

        $totals = ['events_processed' => 0, 'successful' => 0, 'failed' => 0];
        foreach ($workers as $worker) {
            $totals['events_processed'] += $worker['health']['total'] ?? 0;
            $totals['successful'] += $worker['health']['successful'] ?? 0;
            $totals['failed'] += $worker['health']['failed'] ?? 0;
        }

        return response()->json([
            'aggregate' => $totals,
            'success_rate' => $totals['events_processed'] > 0
                ? round(($totals['successful'] / $totals['events_processed']) * 100, 1)
                : null,
            'suppressed_messages_30d' => ProactiveMessage::forTenant($tenant->id)
                ->where('state', ProactiveMessage::STATE_SUPPRESSED)
                ->where('created_at', '>=', now()->subDays(30))
                ->count(),
            'human_escalations_open' => AiOpportunity::where('tenant_id', $tenant->id)
                ->where('type', 'human_handoff_required')
                ->where('status', 'pending')
                ->count(),
            'sle' => app(ServiceLevelEngine::class)->monitorTenant($tenant)['gaps'] ?? [],
        ]);
    }

    protected function actionMetrics($tenant): array
    {
        $since = now()->subDays(30);

        return [
            'messages_sent_30d' => ProactiveMessage::forTenant($tenant->id)->where('state', ProactiveMessage::STATE_SENT)->where('created_at', '>=', $since)->count(),
            'messages_suppressed_30d' => ProactiveMessage::forTenant($tenant->id)->where('state', ProactiveMessage::STATE_SUPPRESSED)->where('created_at', '>=', $since)->count(),
            'messages_pending_approval' => ProactiveMessage::forTenant($tenant->id)->where('state', ProactiveMessage::STATE_APPROVAL_PENDING)->count(),
            'referrals_created' => \App\Models\Referral::forTenant($tenant->id)->count(),
            'referrals_converted' => \App\Models\Referral::forTenant($tenant->id)->whereIn('status', [\App\Models\Referral::STATUS_CONVERTED, \App\Models\Referral::STATUS_REWARDED])->count(),
            'referral_revenue_attributed' => (float) \App\Models\Referral::forTenant($tenant->id)->sum('revenue_attributed'),
        ];
    }

    protected function reorderDueCount($tenant): int
    {
        try {
            return count(app(\App\Services\AI\Workforce\CustomerIntelligenceService::class)->findReorderDueCustomers($tenant, 500));
        } catch (\Throwable) {
            return 0;
        }
    }
}