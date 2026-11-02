<?php

namespace App\Services\AI\Workforce;

use App\Models\AI\WorkerSetting;
use App\Models\Tenant;

/**
 * WorkerSettingsService
 *
 * Human control over every AI worker, per tenant:
 *
 *   AUTO              -> worker may execute actions end-to-end
 *   APPROVAL_REQUIRED -> worker prepares actions; owner approves before send
 *   HUMAN_ONLY        -> worker only produces recommendations for humans
 *   DISABLED          -> worker does not run at all
 *
 * Defaults are safe: workers default to AUTO for read-only analysis but any
 * worker that contacts customers defaults to APPROVAL_REQUIRED until the
 * owner explicitly enables automation.
 */
class WorkerSettingsService
{
    public const MODE_AUTO = 'auto';
    public const MODE_APPROVAL_REQUIRED = 'approval_required';
    public const MODE_HUMAN_ONLY = 'human_only';
    public const MODE_DISABLED = 'disabled';

    /** Workers that contact customers require explicit opt-in to AUTO. */
    protected array $customerFacingWorkers = [
        'whatsapp-worker',
        'reengagement-worker',
        'back-in-stock-worker',
        'price-drop-worker',
        'cart-recovery-worker',
        'referral-worker',
        'feedback-recovery-worker',
    ];

    public function modeFor(Tenant $tenant, string $workerType): string
    {
        $setting = WorkerSetting::where('tenant_id', $tenant->id)
            ->where('worker_type', $workerType)
            ->first();

        if ($setting) {
            // Paused overrides everything except disabled.
            if ($setting->paused_until && $setting->paused_until->isFuture()
                && $setting->mode !== self::MODE_DISABLED) {
                return self::MODE_APPROVAL_REQUIRED;
            }

            return $setting->mode;
        }

        return in_array($workerType, $this->customerFacingWorkers, true)
            ? self::MODE_APPROVAL_REQUIRED
            : self::MODE_AUTO;
    }

    public function isEnabled(Tenant $tenant, string $workerType): bool
    {
        return $this->modeFor($tenant, $workerType) !== self::MODE_DISABLED;
    }

    public function canExecuteDirectly(Tenant $tenant, string $workerType): bool
    {
        return $this->modeFor($tenant, $workerType) === self::MODE_AUTO;
    }

    public function requiresApproval(Tenant $tenant, string $workerType): bool
    {
        return $this->modeFor($tenant, $workerType) === self::MODE_APPROVAL_REQUIRED;
    }

    /**
     * Tenant-configured limits for a worker (frequency caps, cooldowns,
     * quiet hours). Falls back to sensible global defaults.
     */
    public function limitsFor(Tenant $tenant, string $workerType): array
    {
        $setting = WorkerSetting::where('tenant_id', $tenant->id)
            ->where('worker_type', $workerType)
            ->first();

        $defaults = config('ai-workforce.default_limits', []);

        return array_merge(
            $defaults,
            $setting?->limits ?? []
        );
    }

    public function setMode(Tenant $tenant, string $workerType, string $mode): WorkerSetting
    {
        abort_unless(in_array($mode, [self::MODE_AUTO, self::MODE_APPROVAL_REQUIRED, self::MODE_HUMAN_ONLY, self::MODE_DISABLED], true), 422);

        return WorkerSetting::updateOrCreate(
            ['tenant_id' => $tenant->id, 'worker_type' => $workerType],
            ['mode' => $mode]
        );
    }

    public function setLimits(Tenant $tenant, string $workerType, array $limits): WorkerSetting
    {
        return WorkerSetting::updateOrCreate(
            ['tenant_id' => $tenant->id, 'worker_type' => $workerType],
            ['limits' => $limits]
        );
    }

    public function pause(Tenant $tenant, string $workerType, int $hours): WorkerSetting
    {
        return WorkerSetting::updateOrCreate(
            ['tenant_id' => $tenant->id, 'worker_type' => $workerType],
            ['paused_until' => now()->addHours($hours)]
        );
    }

    public function resume(Tenant $tenant, string $workerType): WorkerSetting
    {
        return WorkerSetting::updateOrCreate(
            ['tenant_id' => $tenant->id, 'worker_type' => $workerType],
            ['paused_until' => null]
        );
    }
}