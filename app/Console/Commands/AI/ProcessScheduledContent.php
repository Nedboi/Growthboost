<?php

namespace App\Console\Commands\AI;

use App\Models\Tenant;
use App\Services\AI\AiScheduler;
use Illuminate\Console\Command;

class ProcessScheduledContent extends Command
{
    protected $signature = 'ai:schedule-content {--tenant= : Specific tenant ID}';
    protected $description = 'Process and publish scheduled content';

    protected AiScheduler $scheduler;

    public function __construct(AiScheduler $scheduler)
    {
        parent::__construct();
        $this->scheduler = $scheduler;
    }

    public function handle(): int
    {
        $this->info('Processing scheduled content...');

        $query = \App\Models\AI\ScheduledContent::where('status', 'scheduled')
            ->where('scheduled_at', '<=', now());

        if ($tenantId = $this->option('tenant')) {
            $query->where('tenant_id', $tenantId);
        }

        $scheduledContents = $query->get();

        if ($scheduledContents->isEmpty()) {
            $this->info('No scheduled content found.');
            return Command::SUCCESS;
        }

        $bar = $this->output->createProgressBar($scheduledContents->count());
        $bar->start();

        foreach ($scheduledContents as $scheduledContent) {
            $this->processScheduledContent($scheduledContent);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('Processed ' . $scheduledContents->count() . ' scheduled content items.');

        return Command::SUCCESS;
    }

    protected function processScheduledContent($scheduledContent): void
    {
        $tenant = Tenant::find($scheduledContent->tenant_id);

        if (!$tenant) {
            return;
        }

        $event = new \App\Events\AI\ContentScheduled(
            $tenant,
            $scheduledContent->content_id,
            $scheduledContent->platform,
            \Illuminate\Support\Carbon::parse($scheduledContent->scheduled_at),
            []
        );

        dispatch(new \App\Jobs\AI\ProcessAiEvent($event));
    }
}