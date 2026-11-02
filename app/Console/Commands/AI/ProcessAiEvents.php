<?php

namespace App\Console\Commands\AI;

use App\Models\AI\AiEvent;
use App\Services\AI\AiOrchestrator;
use Illuminate\Console\Command;

class ProcessAiEvents extends Command
{
    protected $signature = 'ai:process-events {--worker= : Process events for specific worker} {--tenant= : Process events for specific tenant}';
    protected $description = 'Process pending AI events';

    protected AiOrchestrator $orchestrator;

    public function __construct(AiOrchestrator $orchestrator)
    {
        parent::__construct();
        $this->orchestrator = $orchestrator;
    }

    public function handle(): int
    {
        $this->info('Processing AI events...');

        $query = AiEvent::where('status', 'pending')
            ->orderBy('priority', 'desc')
            ->orderBy('created_at');

        if ($worker = $this->option('worker')) {
            $query->where('worker_type', $worker);
        }

        if ($tenantId = $this->option('tenant')) {
            $query->where('tenant_id', $tenantId);
        }

        $events = $query->limit(100)->get();

        if ($events->isEmpty()) {
            $this->info('No pending AI events found.');
            return Command::SUCCESS;
        }

        $bar = $this->output->createProgressBar($events->count());
        $bar->start();

        foreach ($events as $event) {
            $this->processEvent($event);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('Processed ' . $events->count() . ' AI events.');

        return Command::SUCCESS;
    }

    protected function processEvent(AiEvent $event): void
    {
        try {
            $this->orchestrator->route($event);
        } catch (\Exception $e) {
            $event->status = 'failed';
            $event->error_message = $e->getMessage();
            $event->save();

            if ($event->attempt < $event->tries) {
                $event->incrementAttempt();
                $event->status = 'pending';
                $event->save();
            }
        }
    }
}