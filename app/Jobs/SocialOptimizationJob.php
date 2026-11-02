<?php

namespace App\Jobs;

use App\AI\Workers\SocialOptimizationWorker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SocialOptimizationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    protected int $timeout = 120;
    protected string $queue = 'ai-medium';

    public function __construct(
        public readonly array $payload
    ) {}

    public function handle(): void
    {
        $worker = new SocialOptimizationWorker($this->payload);
        $worker->handle($this->payload);
    }
}