<?php

namespace App\Jobs;

use App\AI\Workers\BusinessIntelligenceWorker;
use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class BusinessIntelligenceWorkerJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    protected int $timeout = 180;
    protected string $queue = 'ai-high';

    public function __construct(
        public readonly array $payload
    ) {}

    public function handle(): void
    {
        $worker = new BusinessIntelligenceWorker($this->payload);
        $worker->handle($this->payload);
    }
}