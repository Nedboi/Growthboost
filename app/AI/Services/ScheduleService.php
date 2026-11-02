<?php

namespace App\AI\Services;

use App\AI\Events\DailySchedule;
use App\AI\Events\MonthlySchedule;
use App\AI\Events\WeeklySchedule;
use App\AI\Orchestrator\AIOrchestrator;
use Illuminate\Support\Facades\Log;

class ScheduleService
{
    protected AIOrchestrator $orchestrator;

    public function __construct(AIOrchestrator $orchestrator)
    {
        $this->orchestrator = $orchestrator;
    }

    public function scheduleDaily(): void
    {
        $this->orchestrator->handleSchedule('daily', [
            'tenant_ids' => $this->getTenantIds(),
            'timestamp' => now()->toIso8601String(),
        ], 0);

        Log::channel('ai')->info('Daily schedule dispatched');
    }

    public function scheduleWeekly(): void
    {
        $this->orchestrator->handleSchedule('weekly', [
            'tenant_ids' => $this->getTenantIds(),
            'timestamp' => now()->toIso8601String(),
        ], 0);

        Log::channel('ai')->info('Weekly schedule dispatched');
    }

    public function scheduleMonthly(): void
    {
        $this->orchestrator->handleSchedule('monthly', [
            'tenant_ids' => $this->getTenantIds(),
            'timestamp' => now()->toIso8601String(),
        ], 0);

        Log::channel('ai')->info('Monthly schedule dispatched');
    }

    public function scheduleForTenant(int $tenantId, string $type = 'daily'): void
    {
        $this->orchestrator->handleSchedule($type, [
            'tenant_id' => $tenantId,
            'timestamp' => now()->toIso8601String(),
        ], $tenantId);
    }

    protected function getTenantIds(): array
    {
        return \App\Models\Tenant::pluck('id')->toArray();
    }
}