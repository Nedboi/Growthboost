<?php

namespace App\AI\Console;

use Illuminate\Console\Command;
use App\AI\Services\ScheduleService;

class GenerateAiContent extends Command
{
    protected $signature = 'ai:generate {--tenant= : Tenant ID} {--type= : Content type}';
    protected $description = 'Generate AI content for a tenant';

    public function handle(ScheduleService $scheduleService): int
    {
        $this->info('Generating AI content...');

        $tenantId = $this->option('tenant') ? (int) $this->option('tenant') : null;
        $type = $this->option('type') ?? 'general';

        if ($tenantId) {
            $scheduleService->scheduleForTenant($tenantId);
            $this->info("Content generation scheduled for tenant {$tenantId}");
        } else {
            $this->info('Content generation scheduled for all tenants');
        }

        return 0;
    }
}