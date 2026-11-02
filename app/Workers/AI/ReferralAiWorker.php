<?php

namespace App\Workers\AI;

use App\Events\AI\AiEvent;
use App\Models\Referral;
use App\Models\User;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AI\Workforce\AiGovernanceService;
use Illuminate\Support\Facades\Log;

/**
 * ReferralAiWorker
 *
 * Flow: successful experience -> AI asks PERMISSION -> customer approves ->
 * personalized referral content + code/link -> share -> attribution -> reward.
 *
 * HARD RULE: the AI NEVER messages a customer's contacts. It only invites
 * the customer themselves to share; sharing is always human-initiated.
 */
class ReferralAiWorker extends AiWorker
{
    protected string $name = 'Referral Worker';

    protected string $type = 'referral-worker';

    public function __construct(
        protected AiGovernanceService $governance,
    ) {}

    protected function execute(AiEvent $event): mixed
    {
        $tenant = $event->tenant;
        $action = $event->payload['action'] ?? 'referral_invitation';

        return match ($action) {
            'referral_invitation' => $this->inviteReferral($event),
            'approve_referral' => $this->approveReferral($event),
            default => ['status' => 'error', 'message' => "Unknown action '{$action}'"],
        };
    }

    /**
     * After a positive signal (completed order / positive feedback), invite
     * the CUSTOMER (not their contacts) to refer a friend.
     */
    protected function inviteReferral(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $userId = (int) ($event->payload['user_id'] ?? 0);

        if ($userId <= 0) {
            return ['status' => 'error', 'message' => 'user_id required'];
        }

        // Only invite customers with at least one completed order.
        $hasCompletedOrder = \Illuminate\Support\Facades\DB::table('orders')
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $userId)
            ->whereIn('status', ['completed', 'delivered'])
            ->exists();

        if (!$hasCompletedOrder) {
            return ['status' => 'success', 'outcome' => [
                'status' => 'suppressed',
                'reason' => 'no_completed_order_yet',
            ]];
        }

        // One active invitation per customer.
        $existing = Referral::forTenant($tenant->id)
            ->where('referrer_id', $userId)
            ->whereIn('status', [Referral::STATUS_INVITED, Referral::STATUS_CLICKED])
            ->first();

        if ($existing) {
            return ['status' => 'success', 'outcome' => [
                'status' => 'suppressed',
                'reason' => 'active_invitation_exists',
                'referral_code' => $existing->referral_code,
            ]];
        }

        $user = User::where('tenant_id', $tenant->id)->find($userId);
        if (!$user?->phone) {
            return ['status' => 'error', 'message' => 'Customer not found or has no phone'];
        }

        $firstName = explode(' ', trim($user->name))[0] ?: 'there';

        $message = sprintf(
            "%s

So glad you enjoyed your order! 💛

If you have friends who'd love our store too, I can create a personal referral link for you — you both get a treat when they order.

Want me to set that up? Just reply YES.",
            $this->greeting($tenant, $firstName)
        );

        $outcome = $this->governance->gateAndSend($tenant, [
            'user_id' => $userId,
            'phone' => $user->phone,
            'worker_type' => $this->type,
            'trigger_event' => 'order.completed',
            'idempotency_key' => "refinvite:{$tenant->id}:{$userId}:".now()->format('Ym'),
            'confidence' => 0.7,
            'reason' => 'Completed order detected; permission-based referral invitation.',
        ], $message, fn ($in, $msg) => app(\App\Services\AI\Workforce\WhatsAppSender::class)->send($tenant, $in['phone'], $msg));

        try {
            app(ServiceLevelEngine::class)->trackActivity($tenant, 'referral_invitation', $this->type, [
                'activity_id' => (string) ($outcome['ledger_id'] ?? ''),
                'status' => $outcome['status'],
                'approval_required' => true, // Sharing always needs customer consent.
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('SLE tracking failed for referral', ['error' => $e->getMessage()]);
        }

        return ['status' => 'success', 'outcome' => $outcome];
    }

    /**
     * Customer replied YES: generate the referral code/link and send it.
     */
    protected function approveReferral(AiEvent $event): array
    {
        $tenant = $event->tenant;
        $userId = (int) ($event->payload['user_id'] ?? 0);

        $user = User::where('tenant_id', $tenant->id)->find($userId);
        if (!$user) {
            return ['status' => 'error', 'message' => 'Customer not found in tenant'];
        }

        // Generate the code explicitly (deterministic, auditable).
        $referral = Referral::create([
            'tenant_id' => $tenant->id,
            'referrer_id' => $userId,
            'referral_code' => strtoupper(\Illuminate\Support\Str::random(8)),
            'status' => Referral::STATUS_INVITED,
        ]);

        $referral->update([
            'referral_link' => rtrim(config('app.url'), '/').'/r/'.$referral->referral_code,
        ]);

        $referral->refresh();

        $rewardConfig = data_get($tenant->settings, 'ai.referral_reward', [
            'referrer_percent' => 10,
            'friend_percent' => 10,
        ]);

        $firstName = explode(' ', trim($user->name))[0] ?: 'there';

        $message = sprintf(
            "%s

Your referral link is ready! 🎁

%s

Share it with friends — when they place their first order you get %d%% off and they get %d%% off too.",
            $this->greeting($tenant, $firstName),
            $referral->referral_link,
            (int) ($rewardConfig['referrer_percent'] ?? 10),
            (int) ($rewardConfig['friend_percent'] ?? 10)
        );

        $sendResult = app(\App\Services\AI\Workforce\WhatsAppSender::class)->send($tenant, $user->phone, $message);

        return [
            'status' => 'success',
            'referral_code' => $referral->referral_code,
            'referral_link' => $referral->referral_link,
            'sent' => $sendResult['success'] ?? false,
        ];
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