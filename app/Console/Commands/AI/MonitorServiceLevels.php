<?php

namespace App\Console\Commands\AI;

use App\Models\Tenant;
use App\Services\AI\ServiceLevelEngine;
use Illuminate\Console\Command;

class MonitorServiceLevels extends Command
{
    protected $signature = 'ai:sle-monitor {--tenant= : Specific tenant ID} {--generate : Generate missing tasks}';
    protected $description = 'Monitor and manage Service Level Engine for tenants';

    protected ServiceLevelEngine $sle;

    public function __construct(ServiceLevelEngine $sle)
    {
        parent::__construct();
        $this->sle = $sle;
    }

    public function handle(): int
    {
        if ($this->option('generate')) {
            return $this->generateMissingTasks();
        }

        $this->info('Monitoring Service Level Engine...');

        $tenants = $this->option('tenant')
            ? collect([Tenant::find($this->option('tenant'))])
            : Tenant::has('subscriptions')->get();

        $bar = $this->output->createProgressBar($tenants->count());
        $bar->start();

        foreach ($tenants as $tenant) {
            if (!$tenant) {
                continue;
            }

            $this->sle->monitorTenant($tenant);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();

        $this->info('Service Level Engine monitoring completed.');

        return Command::SUCCESS;
    }

    protected function generateMissingTasks(): int
    {
        $this->info('Generating missing AI tasks...');

        $tenants = $this->option('tenant')
            ? collect([Tenant::find($this->option('tenant'))])
            : Tenant::has('subscriptions')->get();

        $totalTasks = 0;
        $bar = $this->output->createProgressBar($tenants->count());
        $bar->start();

        foreach ($tenants as $tenant) {
            if (!$tenant) {
                continue;
            }

            $this->sle->checkAndFillGaps($tenant);
            $totalTasks++;
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();

        $this->info("Generated tasks for {$totalTasks} tenants.");

        return Command::SUCCESS;
    }
}