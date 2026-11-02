<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\User;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AI\Workforce\AiGovernanceService;
use App\Services\AI\Workforce\AiToolbox;
use Illuminate\Support\Facades\Log;

/**
 * FeedbackRecoveryAiWorker
 *
 * Detects negative feedback / complaints / refund requests / delivery issues.
 *
 * Mode switch: SELL -> RECOVER RELATIONSHIP.
 *  - Acknowledges the issue with empathy (no selling language)
 *  - Escalates to a human via the Command Center when severity warrants it
 *  - Records feedback for learning
 */
class FeedbackRecoveryAiWorker extends AiWorker
{
    protected string $name = 'Feedback & Service Recovery Worker';

    protected string $type = 'feedback-recovery-worker';

    /** Keywords that classify a message as a complaint. */
    protected array $negativeKeywords = [
        'refund', 'return', 'broken', 'damaged', 'late', 'never arrived',
        'wrong item', 'complaint', 'terrible', 'awful', 'disappointed', 'scam', 'bad service',
    ];

    public function __construct(
        protected AiGovernanceService $governance,
        protected AiToolbox $toolbox,
    ) {}

    protected function execute(AiEvent $event): mixed
    {
        $tenant = $event->tenant;
        $action = $event->payload['action'] ?? 'feedback_triage';

        return match ($action) {
            'feedback_triage' => $this->triage($event),
            'service_recovery' => $this->recover($event),
            default => ['status' => 'error', 'message' => "Unknown action '{$action}'"],
        };
    }

    /**
     * Classify incoming feedback; route negative to recovery, positive to
     * referral opportunity.
     */
    protected function triage(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $userId = (int) ($event->payload['user_id'] ?? 0);
        $text = strtolower((string) ($event->payload['message'] ?? ''));
        $orderId = isset($event->payload['order_id']) ? (int) $event->payload['order_id'] : null;

        // Record the feedback for learning regardless of sentiment.
        $this->toolbox->call($tenant, $this->type, 'record_feedback', [
            'user_id' => $userId,
            'order_id' => $orderId,
            'sentiment' => $this->isNegative($text) ? 'negative' : 'positive',
            'excerpt' => substr($text, 0, 200),
        ]);

        if ($this->isNegative($text)) {
            return $this->recover($event);
        }

        // Positive feedback: hand to referral worker as an opportunity signal.
        app(\App\Services\AI\AiOrchestrator::class)->emit('schedule.daily', $tenant, [
            'worker_type' => 'referral-worker',
            'action' => 'referral_invitation',
            'sle_signal' => 'positive_feedback',
            'user_id' => $userId,
        ]);

        return ['status' => 'success', 'outcome' => ['triage' => 'positive', 'routed_to' => 'referral-worker']];
    }

    /**
     * Service recovery: empathetic acknowledgement + human escalation.
     */
    protected function recover(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $userId = (int) ($event->payload['user_id'] ?? 0);

        $user = User::where('tenant_id', $tenant->id)->find($userId);

        // Record outcome in learning records even without a user row.
        try {
            app(ServiceLevelEngine::class)->trackActivity($tenant, 'service_recovery', $this->type, [
                'activity_id' => (string) ($event->payload['order_id'] ?? $userId),
                'approval_required' => true,
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('SLE tracking failed for service recovery', ['error' => $e->getMessage()]);
        }

        // Always escalate to a human — money/refund issues are not autonomous.
        $handoff = $this->toolbox->call($tenant, $this->type, 'request_human_handoff', [
            'title' => 'Service recovery needed',
            'description' => substr((string) ($event->payload['message'] ?? ''), 0, 300),
            'reason' => 'Negative customer experience detected; relationship recovery requires owner judgement.',
            'user_id' => $userId,
        ]);

        if (!$user?->phone) {
            return ['status' => 'success', 'outcome' => [
                'triage' => 'negative',
                'escalated' => true,
                'customer_contacted' => false,
                'reason' => 'no_phone_on_file',
            ]];
        }

        $firstName = explode(' ', trim($user->name))[0] ?: 'there';

        $message = sprintf(
            "%s

I'm really sorry about your experience — that's not the standard we hold ourselves to.

I've flagged this to %s personally and they will reach out to make it right as quickly as possible.

Thank you for telling us. 🙏",
            $this->greeting($tenant, $firstName),
            $tenant->company_name ?? 'the owner'
        );

        $outcome = $this->governance->gateAndSend($tenant, [
            'user_id' => $userId,
            'phone' => $user->phone,
            'worker_type' => $this->type,
            'trigger_event' => 'complaint.received',
            'idempotency_key' => "recovery:{$tenant->id}:{$userId}:".now()->format('Ymd'),
            'confidence' => 1.0,
            'order_id' => $event->payload['order_id'] ?? null,
            'reason' => 'Complaint detected; recovery mode engaged.',
        ], $message, fn ($in, $msg) => app(\App\Services\AI\Workforce\WhatsAppSender::class)->send($tenant, $in['phone'], $msg));

        return ['status' => 'success', 'outcome' => [
            'triage' => 'negative',
            'escalated' => true,
            'contact_outcome' => $outcome,
        ]];
    }

    protected function isNegative(string $text): bool
    {
        foreach ($this->negativeKeywords as $keyword) {
            if (str_contains($text, $keyword)) {
                return true;
            }
        }

        return false;
    }

    protected function greeting(\App\Models\Tenant $tenant, string $name): string
    {
        $style = array_merge(
            config('ai-workforce.message_style', []),
            \App\Models\AI\WorkerSetting::where('tenant_id', $tenant->id)
                ->where('worker_type', $this->type)
                ->value('message_style') ?? []
        );

        return str_replace('{name}', $name, $style['greeting'] ?? "Hi {$name} 👋");
    }
}