<?php

namespace App\Services\AI\Workforce;

use App\Models\AI\ProactiveMessage;
use App\Models\Tenant;
use Illuminate\Support\Facades\Log;

/**
 * AiGovernanceService
 *
 * Proactive AI governance: EVERY AI-initiated customer message passes
 * through this gate before it is sent.
 *
 * Checks (all must pass):
 *   - tenant worker mode allows sending (AUTO) or records approval-pending
 *   - customer exists in this tenant and has a phone
 *   - customer marketing opt-in is valid
 *   - not within quiet hours (tenant-configured)
 *   - frequency cap respected (per customer per day)
 *   - cooldown between similar messages respected
 *   - no duplicate of the same idempotency_key already sent
 *   - confidence meets the minimum threshold
 *
 * Suppressed attempts are RECORDED with a reason. Objective:
 *   relevance over volume — never spam customers.
 */
class AiGovernanceService
{
    public const DECISION_ALLOW = 'allow';
    public const DECISION_SUPPRESS = 'suppress';
    public const DECISION_APPROVAL_REQUIRED = 'approval_required';

    public function __construct(
        protected WorkerSettingsService $settings,
        protected \App\Services\AI\Workforce\CustomerIntelligenceService $intelligence,
    ) {}

    /**
     * Evaluate whether an AI-initiated message may be sent.
     *
     * @param array{user_id?:int|null, phone?:string|null, trigger_event:string,
     *              worker_type:string, idempotency_key:string,
     *              confidence?:float, product_id?:int|null} $input
     * @return array{decision:string, reason:?string}
     */
    public function evaluate(Tenant $tenant, array $input): array
    {
        $workerType = $input['worker_type'];
        $limits = $this->settings->limitsFor($tenant, $workerType);

        // 1. Worker enabled for this tenant?
        if (!$this->settings->isEnabled($tenant, $workerType)) {
            return ['decision' => self::DECISION_SUPPRESS, 'reason' => 'worker_disabled'];
        }

        // 2. Confidence sufficient?
        $minConfidence = (float) ($limits['min_confidence'] ?? 0.6);
        if (($input['confidence'] ?? 1.0) < $minConfidence) {
            return ['decision' => self::DECISION_SUPPRESS, 'reason' => 'confidence_below_threshold'];
        }

        // 3. Customer known + opted in?
        if (!empty($input['user_id'])) {
            $profile = \App\Models\AI\CustomerProfile::forTenant($tenant->id)
                ->where('user_id', $input['user_id'])
                ->first();

            if ($profile && !$profile->marketing_opt_in) {
                return ['decision' => self::DECISION_SUPPRESS, 'reason' => 'customer_opted_out'];
            }
        }

        if (empty($input['phone'])) {
            return ['decision' => self::DECISION_SUPPRESS, 'reason' => 'no_phone_number'];
        }

        // 4. Duplicate guard (idempotency): same trigger already sent/scheduled.
        //    Deterministic guards (dedupe/frequency/cooldown) run BEFORE the
        //    time-of-day gate so their reasons are never masked by quiet hours
        //    (gap A4 hardening, Milestone 10).
        $duplicate = ProactiveMessage::forTenant($tenant->id)
            ->where('idempotency_key', $input['idempotency_key'])
            ->whereIn('state', [ProactiveMessage::STATE_SENT, ProactiveMessage::STATE_APPROVAL_PENDING])
            ->exists();

        if ($duplicate) {
            return ['decision' => self::DECISION_SUPPRESS, 'reason' => 'duplicate_message'];
        }

        // 6. Frequency cap per customer per day.
        if (!empty($input['user_id'])) {
            $dailyCap = (int) ($limits['max_messages_per_customer_per_day'] ?? 1);
            $sentToday = ProactiveMessage::forTenant($tenant->id)
                ->where('user_id', $input['user_id'])
                ->where('state', ProactiveMessage::STATE_SENT)
                ->whereDate('created_at', today())
                ->count();

            if ($sentToday >= $dailyCap) {
                return ['decision' => self::DECISION_SUPPRESS, 'reason' => 'frequency_cap_reached'];
            }

            // 7. Cooldown since last contact of any kind.
            $cooldownHours = (int) ($limits['cooldown_hours'] ?? 48);
            $lastContact = \App\Models\AI\CustomerProfile::forTenant($tenant->id)
                ->where('user_id', $input['user_id'])
                ->value('last_contacted_at');

            if ($lastContact && now()->diffInHours($lastContact) < $cooldownHours) {
                return ['decision' => self::DECISION_SUPPRESS, 'reason' => 'cooldown_active'];
            }
        }

        // 8. Quiet hours (tenant timezone) — delivery-timing gate, evaluated
        //    LAST among suppressors so dedupe/frequency/cooldown reasons above
        //    always take precedence (gap A4, Milestone 10).
        //
        //    Narrow, documented exemption: SERVICE replies inside a
        //    customer-initiated WhatsApp conversation (trigger
        //    whatsapp_inbound_reply) are not marketing messages and are
        //    permitted within Meta's customer-service window — quiet hours
        //    must not silence answers the customer is waiting for. All
        //    deterministic guards above still apply to these replies.
        $quietStart = (int) ($limits['quiet_hours_start'] ?? 21);
        $quietEnd = (int) ($limits['quiet_hours_end'] ?? 8);
        $hour = (int) now()->format('G');
        $inQuietHours = $quietStart > $quietEnd
            ? ($hour >= $quietStart || $hour < $quietEnd)
            : ($hour >= $quietStart && $hour < $quietEnd);

        if ($inQuietHours && ($input['trigger_event'] ?? null) !== 'whatsapp_inbound_reply') {
            return ['decision' => self::DECISION_SUPPRESS, 'reason' => 'quiet_hours'];
        }

        // 9. Worker mode decides execution path.
        if ($this->settings->requiresApproval($tenant, $workerType)) {
            return ['decision' => self::DECISION_APPROVAL_REQUIRED, 'reason' => null];
        }

        return ['decision' => self::DECISION_ALLOW, 'reason' => null];
    }

    /**
     * Record an attempt in the governance ledger (sent OR suppressed).
     */
    public function record(Tenant $tenant, array $input, string $state, ?string $message = null, ?string $suppressReason = null): ProactiveMessage
    {
        try {
            return ProactiveMessage::create([
                'tenant_id' => $tenant->id,
                'user_id' => $input['user_id'] ?? null,
                'worker_type' => $input['worker_type'],
                'trigger_event' => $input['trigger_event'],
                'channel' => $input['channel'] ?? 'whatsapp',
                'message' => $message,
                'state' => $state,
                'suppress_reason' => $suppressReason,
                'context' => array_intersect_key($input, array_flip([
                    'product_id', 'order_id', 'cart_id', 'reason', 'customer_name',
                    'old_price', 'new_price', 'size',
                ])),
                'idempotency_key' => $input['idempotency_key'],
                'sent_at' => $state === ProactiveMessage::STATE_SENT ? now() : null,
            ]);
        } catch (\Throwable $e) {
            // Ledger failure must never break sending; log instead.
            Log::channel('ai')->warning('Governance ledger write failed', [
                'tenant_id' => $tenant->id,
                'error' => $e->getMessage(),
            ]);

            return new ProactiveMessage(['state' => $state]);
        }
    }

    /**
     * Full pipeline: evaluate -> send via callback -> record outcome.
     * Returns the ledger entry + send result.
     */
    public function gateAndSend(Tenant $tenant, array $input, string $message, callable $sender): array
    {
        $evaluation = $this->evaluate($tenant, $input);

        if ($evaluation['decision'] === self::DECISION_SUPPRESS) {
            $entry = $this->record($tenant, $input, ProactiveMessage::STATE_SUPPRESSED, null, $evaluation['reason']);

            return [
                'status' => 'suppressed',
                'reason' => $evaluation['reason'],
                'ledger_id' => $entry->id ?? null,
            ];
        }

        if ($evaluation['decision'] === self::DECISION_APPROVAL_REQUIRED) {
            $entry = $this->record($tenant, $input, ProactiveMessage::STATE_APPROVAL_PENDING, $message);

            return [
                'status' => 'approval_required',
                'ledger_id' => $entry->id ?? null,
                'message' => $message,
            ];
        }

        $result = $sender($input, $message);
        $sent = (bool) ($result['success'] ?? false);

        $entry = $this->record(
            $tenant,
            $input,
            $sent ? ProactiveMessage::STATE_SENT : ProactiveMessage::STATE_FAILED,
            $message
        );

        if ($sent && !empty($input['user_id'])) {
            $this->intelligence->recordContact((int) $input['user_id'], $tenant);
        }

        return [
            'status' => $sent ? 'sent' : 'failed',
            'ledger_id' => $entry->id ?? null,
            'send_result' => $result,
        ];
    }
}