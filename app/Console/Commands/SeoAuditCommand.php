<?php

namespace App\Console\Commands;

use App\Models\ConnectedWebsite;
use App\Services\SEOServices\SeoOptimizationService;
use Illuminate\Console\Command;

class SeoAuditCommand extends Command
{
    protected $signature = 'seo:audit {--website= : Specific website ID to audit}';
    protected $description = 'Perform SEO audit on connected websites';

    protected SeoOptimizationService $seoService;

    public function __construct(SeoOptimizationService $seoService)
    {
        parent::__construct();
        $this->seoService = $seoService;
    }

    public function handle(): int
    {
        $this->info('Starting SEO Audit...');

        $query = ConnectedWebsite::where('status', 'connected');
        
        if ($websiteId = $this->option('website')) {
            $query->where('id', $websiteId);
        }

        $websites = $query->get();

        if ($websites->isEmpty()) {
            $this->warn('No connected websites found.');
            return Command::SUCCESS;
        }

        $bar = $this->output->createProgressBar($websites->count());
        $bar->start();

        foreach ($websites as $website) {
            $this->performWebsiteAudit($website);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('SEO Audit completed for ' . $websites->count() . ' websites.');

        return Command::SUCCESS;
    }

    protected function performWebsiteAudit(ConnectedWebsite $website): void
    {
        $tenant = $website->tenant;
        
        if (! $tenant) {
            return;
        }

        $audit = $this->seoService->performSeoAudit($tenant);
        
        $this->logAuditResults($website, $audit);
    }

    protected function logAuditResults(ConnectedWebsite $website, array $audit): void
    {
        $status = $audit['overall_score'] >= 70 ? 'good' : ($audit['overall_score'] >= 50 ? 'needs_attention' : 'critical');
        
        $this->line("Website: {$website->name} - Score: {$audit['overall_score']} ({$status})");
        
        if (!empty($audit['issues'])) {
            $this->table(['Issue'], collect($audit['issues'])->map(fn($issue) => [$issue]));
        }
    }
}