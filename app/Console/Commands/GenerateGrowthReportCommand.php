<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\SEOServices\GrowthRecommendationService;
use App\Services\TenantService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class GenerateGrowthReportCommand extends Command
{
    protected $signature = 'growth:report {--tenant= : Specific tenant ID} {--format= : Report format (json, html)}';
    protected $description = 'Generate comprehensive growth report for tenants';

    protected GrowthRecommendationService $growthService;
    protected TenantService $tenantService;

    public function __construct(
        GrowthRecommendationService $growthService,
        TenantService $tenantService
    ) {
        parent::__construct();
        $this->growthService = $growthService;
        $this->tenantService = $tenantService;
    }

    public function handle(): int
    {
        $format = $this->option('format') ?: 'json';
        
        $this->info('Generating Growth Report...');

        $tenants = $this->getTenants();

        $bar = $this->output->createProgressBar($tenants->count());
        $bar->start();

        foreach ($tenants as $tenant) {
            $report = $this->growthService->generateGrowthReport($tenant);
            $this->saveReport($tenant, $report, $format);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('Growth Report generated for ' . $tenants->count() . ' tenants.');

        return Command::SUCCESS;
    }

    protected function getTenants(): Collection
    {
        if ($tenantId = $this->option('tenant')) {
            return collect([Tenant::find($tenantId)]);
        }

        return Tenant::has('contents')->orHas('socialAccounts')->get();
    }

    protected function saveReport(Tenant $tenant, array $report, string $format): void
    {
        $filename = "growth_report_{$tenant->id}_" . now()->format('Y-m-d_H-i-s');
        
        if ($format === 'json') {
            Storage::disk('local')->put("reports/{$filename}.json", json_encode($report, JSON_PRETTY_PRINT));
        } else {
            Storage::disk('local')->put("reports/{$filename}.html", $this->generateHtmlReport($report, $tenant));
        }
    }

    protected function generateHtmlReport(array $report, Tenant $tenant): string
    {
        $html = "<!DOCTYPE html><html><head><title>Growth Report - {$tenant->company_name}</title>";
        $html .= "<style>body{font-family:Arial,sans-serif;margin:20px;} .score{font-size:48px;font-weight:bold;}";
        $html .= ".metric{padding:10px;margin:10px 0;background:#f5f5f5;border-radius:5px;}</style></head>";
        $html .= "<body><h1>Growth Report for {$tenant->company_name}</h1>";
        
        $html .= "<div class='metric'><span class='score'>{$report['executive_summary']['health_score']}</span>";
        $html .= "<p>Health Score</p></div>";
        
        $html .= "<h2>Key Metrics</h2><div class='metric'>SEO Score: {$report['seo_audit']['overall_score']}%</div>";
        $html .= "<div class='metric'>Content Count: {$report['content_performance']['content_metrics']['total_content']}</div>";
        $html .= "<div class='metric'>Total Engagement: {$report['content_performance']['social_metrics']['total_engagement']}</div>";
        
        $html .= "<h2>Action Items</h2><ul>";
        foreach ($report['action_plan'] as $action) {
            $html .= "<li>[{$action['priority']}] {$action['task']}</li>";
        }
        $html .= "</ul></body></html>";
        
        return $html;
    }
}