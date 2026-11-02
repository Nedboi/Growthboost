<?php namespace App\Listeners\Pod;

use App\Events\Pod\SocialPostPublished;
use App\Jobs\Pod\ProcessPublishedPostForPods;

class DispatchPodFanout
{
    public function handle(SocialPostPublished $event): void
    {
        ProcessPublishedPostForPods::dispatch($event);
    }
}