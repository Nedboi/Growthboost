<?php namespace App\Jobs\Pod;

use App\Events\Pod\SocialPostPublished;
use App\Services\Pod\PodCommunityService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessPublishedPostForPods implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public int $tries = 3;
    public int $timeout = 120;
    public int $uniqueFor = 3600;
    public function __construct(public SocialPostPublished $event) {}
    public function handle(PodCommunityService $service): void { $service->handlePublished($this->event); }
    public function uniqueId(): string { return 'pod-publish-'.($this->event->socialPostId ?? 'x'); }
}
