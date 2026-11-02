<?php namespace App\Jobs\Pod;

use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityNotification;
use App\Models\CommunityPost;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class FanOutPodNotifications implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public int $tries = 3;
    public int $timeout = 180;
    public int $uniqueFor = 3600;
    public function __construct(public int $podId, public int $feedItemId, public int $actorId) {}
    public function handle(): void
    {
        try {
            $pod = Community::find($this->podId);
            $feed = CommunityPost::find($this->feedItemId);
            if (!$pod || !$feed) return;
            if (($pod->status ?? Community::STATUS_ACTIVE) !== Community::STATUS_ACTIVE) return;
            $members = CommunityMember::where('community_id', $pod->id)->where('status', CommunityMember::STATUS_APPROVED)->where('user_id', '!=', $this->actorId)->pluck('user_id');
            $actorName = $feed->user?->name ?? 'A member';
            $platformName = $feed->platform ?: 'social';
            foreach ($members->chunk(100) as $chunk) {
                foreach ($chunk as $uid) {
                    CommunityNotification::firstOrCreate(
                        ['community_id' => $pod->id, 'user_id' => $uid, 'feed_item_id' => $feed->id, 'type' => CommunityNotification::TYPE_POST_SHARED],
                        ['actor_id' => $this->actorId, 'title' => 'New post in '.$pod->name,
                         'message' => $actorName.' shared a new '.$platformName.' post in '.$pod->name.'.',
                         'data' => ['sharer_id' => $this->actorId, 'sharer_name' => $actorName, 'social_post_id' => $feed->social_post_id, 'platform' => $feed->platform, 'permalink' => $feed->permalink],
                         'is_read' => false, 'delivery' => 'delivered']
                    );
                }
            }
        } catch (\Throwable $e) {
            Log::error('FanOutPodNotifications failed', ['pod_id' => $this->podId, 'feed' => $this->feedItemId, 'error' => $e->getMessage()]);
            throw $e;
        }
    }
    public function uniqueId(): string { return 'pod-fanout-'.$this->podId.'-'.$this->feedItemId; }
}
