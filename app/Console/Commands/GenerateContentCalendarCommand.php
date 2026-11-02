<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\SEOServices\ContentCalendarService;
use App\Services\TenantService;
use Illuminate\Console\Command;

class GenerateContentCalendarCommand extends Command
{
    protected $signature = 'content:calendar {--tenant= : Specific tenant ID} {--months= : Number of months (default: 3)}';
    protected $description = 'Generate optimized content calendar for tenants';

    protected ContentCalendarService $calendarService;
    protected TenantService $tenantService;

    public function __construct(
        ContentCalendarService $calendarService,
        TenantService $tenantService
    ) {
        parent::__construct();
        $this->calendarService = $calendarService;
        $this->tenantService = $tenantService;
    }

    public function handle(): int
    {
        $this->info('Generating Content Calendar...');

        $tenants = $this->getTenants();
        $months = (int) $this->option('months');

        $bar = $this->output->createProgressBar($tenants->count());
        $bar->start();

        foreach ($tenants as $tenant) {
            $this->generateTenantCalendar($tenant, $months);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('Content Calendar generated for ' . $tenants->count() . ' tenants.');

        return Command::SUCCESS;
    }

    protected function getTenants(): Collection
    {
        if ($tenantId = $this->option('tenant')) {
            return collect([Tenant::find($tenantId)]);
        }

        return Tenant::has('contents')->orHas('socialAccounts')->get();
    }

    protected function generateTenantCalendar(Tenant $tenant, int $months): void
    {
        $calendar = $this->calendarService->generateOptimizedCalendar($tenant, $months);
        
        $this->scheduleContent($calendar, $tenant);
    }

    protected function scheduleContent($calendar, Tenant $tenant): void
    {
        $scheduled = $this->calendarService->scheduleContent($calendar, $tenant);
        
        $this->line("Tenant {$tenant->company_name}: Scheduled " . $scheduled->count() . " posts");
    }
}