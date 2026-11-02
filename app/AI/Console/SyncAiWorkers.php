<?php

namespace App\AI\Console;

use Illuminate\Console\Command;
use App\AI\Orchestrator\AIOrchestrator;

class SyncAiWorkers extends Command
{
    protected $signature = 'ai:sync-workers {--refresh : Refresh worker registry}';
    protected $description = 'Synchronize and register AI workers';

    public function handle(AIOrchestrator $orchestrator): int
    {
        $this->info('Synchronizing AI workers...');

        $workers = $orchestrator->getWorkers();

        $this->table(['Worker', 'Supported Events'], [
            ['StoreWorker', 'store.created, store.updated, store.deleted'],
            ['ProductWorker', 'product.created, product.updated, product.price_changed, product.inventory_changed'],
            ['CustomerWorker', 'customer.registered, customer.viewed_product, customer.birthday, cart.abandoned'],
            ['OrderWorker', 'order.created, order.completed'],
            ['NotificationWorker', 'notification.sent, notification.failed'],
        ]);

        $this->newLine();
        $this->info('Registered workers: ' . count($workers));

        return 0;
    }
}