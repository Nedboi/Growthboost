<?php namespace App\Jobs\Pod;

use App\Models\CommunityPost;
use App\Services\Pod\PodCommunityService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ReconcilePublishedPostPermalink implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public int $tries = 5;
    public int $timeout = 60;
    public function __construct(public int $feedItemId) {}
    public function handle(): void
    {
        try {
            $feed = CommunityPost::with('socialPost')->find($this->feedItemId);
            if (!$feed) {
                $this->delete();
                return;
            }
            if ($feed->permalink) {
                $this->delete();
                return;
            }
            if (!$feed->socialPost) {
                $this->delete();
                return;
            }
            $url = PodCommunityService::resolvePermalink($feed->socialPost);
            if ($url) {
                $feed->forceFill(['permalink' => $url])->save();
                $this->delete();
                return;
            }
            // Platform has not exposed a canonical link yet: retry shortly
            // instead of parking the job in failed_jobs forever.
            if ($this->attempts() < $this->tries) {
                $this->release(now()->addMinutes(5));
                return;
            }
            Log::warning('ReconcilePublishedPostPermalink exhausted', ['feed' => $this->feedItemId]);
            $this->delete();
        } catch (\Throwable $e) {
            Log::warning('ReconcilePublishedPostPermalink failed', ['feed' => $this->feedItemId, 'error' => $e->getMessage()]);
            throw $e;
        }
    }
}
