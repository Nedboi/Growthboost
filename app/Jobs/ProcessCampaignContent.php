<?php

namespace App\Jobs;

use App\Models\Growth\JointCampaign;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessCampaignContent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $timeout = 300;

    public function __construct(
        public readonly JointCampaign $campaign
    ) {}

    public function handle(): void
    {
        $worker = app(\App\Workers\AI\CollaborationWorker::class);

        $event = new \App\Events\AI\AiEvent(
            app('tenant'),
            'collaboration-worker',
            [
                'action' => 'generate',
                'campaign_id' => $this->campaign->id,
            ]
        );

        $worker->handle($event);
    }
}