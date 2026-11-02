<?php namespace Tests\Feature;

use App\Events\Pod\SocialPostPublished;
use App\Jobs\Pod\FanOutPodNotifications;
use App\Jobs\Pod\ReconcilePublishedPostPermalink;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityNotification;
use App\Models\CommunityPost;
use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Pod\PodCommunityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class PodCommunityTest extends TestCase
{
    use RefreshDatabase;
    protected Tenant $tenant;
    protected User $matthew;
    protected User $clark;
    protected User $henry;
    protected Community $pod;
    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $mk = fn ($n) => User::factory()->create(['tenant_id' => $this->tenant->id, 'name' => $n]);
        $this->matthew = $mk('Matthew');
        $this->clark = $mk('Clark');
        $this->henry = $mk('Henry');
        $this->pod = Community::create(['tenant_id' => $this->tenant->id, 'uid' => (string) Str::uuid(), 'name' => 'LagosVendor POD', 'slug' => 'lagosvendor-pod-test', 'description' => 'test', 'is_public' => true, 'requires_approval' => false, 'status' => 'active', 'visibility' => 'public', 'join_policy' => 'open']);
        foreach ([$this->matthew, $this->clark, $this->henry] as $u) {
            CommunityMember::create(['community_id' => $this->pod->id, 'user_id' => $u->id, 'role' => 'member', 'status' => 'approved', 'joined_at' => now(), 'approved_at' => now()]);
        }
    }
    protected function socialPost(User $author, string $status = '1'): SocialPost
    {
        $platform = MediaPlatform::firstOrCreate(['slug' => 'instagram'], ['name' => 'Instagram']);
        $account = SocialAccount::create(['platform_id' => $platform->id, 'user_id' => $author->id, 'tenant_id' => $this->tenant->id, 'name' => 'ig', 'account_id' => 'x-'.$author->id, 'is_connected' => 1, 'status' => 1, 'token' => 'test-token', 'account_type' => '1']);
        return SocialPost::create(['account_id' => $account->id, 'platform_id' => $platform->id, 'user_id' => $author->id, 'tenant_id' => $this->tenant->id, 'content' => 'New stock available!', 'link' => 'https://www.instagram.com/p/ABC123/', 'status' => $status]);
    }
    public function test_successful_publication_creates_feed_and_notifies_others(): void
    {
        $post = $this->socialPost($this->matthew);
        $svc = app(PodCommunityService::class);
        $svc->handlePublished(new SocialPostPublished($this->matthew->id, $this->tenant->id, $post->account_id, 'instagram', $post->id, null, 'https://www.instagram.com/p/ABC123/', 'New stock', null, now()->toDateTimeString()));
        $this->assertDatabaseHas('community_posts', ['community_id' => $this->pod->id, 'social_post_id' => $post->id, 'platform' => 'instagram']);
        // Fan-out is queued in production; run it synchronously here.
        $feed = CommunityPost::where('community_id', $this->pod->id)->where('social_post_id', $post->id)->first();
        (new FanOutPodNotifications($this->pod->id, $feed->id, $this->matthew->id))->handle();
        $this->assertDatabaseHas('community_notifications', ['community_id' => $this->pod->id, 'user_id' => $this->clark->id]);
        $this->assertDatabaseHas('community_notifications', ['community_id' => $this->pod->id, 'user_id' => $this->henry->id]);
        $this->assertDatabaseMissing('community_notifications', ['community_id' => $this->pod->id, 'user_id' => $this->matthew->id]);
    }
    public function test_failed_publication_creates_nothing(): void
    {
        $post = $this->socialPost($this->matthew, '2');
        app(PodCommunityService::class)->handlePublished(new SocialPostPublished($this->matthew->id, $this->tenant->id, $post->account_id, 'instagram', $post->id));
        $this->assertDatabaseMissing('community_posts', ['social_post_id' => $post->id]);
        $this->assertDatabaseCount('community_notifications', 0);
    }
    public function test_duplicate_events_do_not_duplicate(): void
    {
        $post = $this->socialPost($this->matthew);
        $e = new SocialPostPublished($this->matthew->id, $this->tenant->id, $post->account_id, 'instagram', $post->id, null, 'https://www.instagram.com/p/ABC123/');
        $svc = app(PodCommunityService::class);
        $svc->handlePublished($e);
        $svc->handlePublished($e);
        $this->assertEquals(1, CommunityPost::where('community_id', $this->pod->id)->where('social_post_id', $post->id)->count());
        $feed = CommunityPost::where('community_id', $this->pod->id)->where('social_post_id', $post->id)->first();
        (new FanOutPodNotifications($this->pod->id, $feed->id, $this->matthew->id))->handle();
        (new FanOutPodNotifications($this->pod->id, $feed->id, $this->matthew->id))->handle();
        $this->assertEquals(1, CommunityNotification::where('community_id', $this->pod->id)->where('user_id', $this->clark->id)->count());
    }
    public function test_suspended_pod_creates_nothing(): void
    {
        $this->pod->update(['status' => 'suspended']);
        $post = $this->socialPost($this->matthew);
        app(PodCommunityService::class)->handlePublished(new SocialPostPublished($this->matthew->id, $this->tenant->id, $post->account_id, 'instagram', $post->id, null, 'https://www.instagram.com/p/X/'));
        $this->assertDatabaseMissing('community_posts', ['social_post_id' => $post->id]);
    }
    public function test_leave_stops_future_notifications(): void
    {
        CommunityMember::where('community_id', $this->pod->id)->where('user_id', $this->henry->id)->delete();
        $post = $this->socialPost($this->matthew);
        app(PodCommunityService::class)->handlePublished(new SocialPostPublished($this->matthew->id, $this->tenant->id, $post->account_id, 'instagram', $post->id, null, 'https://www.instagram.com/p/Y/'));
        $feed = CommunityPost::where('community_id', $this->pod->id)->where('social_post_id', $post->id)->first();
        (new FanOutPodNotifications($this->pod->id, $feed->id, $this->matthew->id))->handle();
        $this->assertDatabaseMissing('community_notifications', ['user_id' => $this->henry->id]);
        $this->assertDatabaseHas('community_notifications', ['user_id' => $this->clark->id]);
    }
    public function test_policy_blocks_private_pod_for_non_member(): void
    {
        $this->pod->update(['visibility' => 'private', 'is_public' => false]);
        $outsider = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->assertFalse((new \App\Policies\PodPolicy())->view($outsider, $this->pod));
        $this->assertTrue((new \App\Policies\PodPolicy())->view($this->clark, $this->pod));
    }

    public function test_full_event_pipeline_creates_one_feed_item_and_notifies_members(): void
    {
        $post = $this->socialPost($this->matthew, SocialPost::STATUS_SUCCESS);

        SocialPostPublished::dispatch(
            userId: $this->matthew->id,
            tenantId: $this->tenant->id,
            socialAccountId: $post->account_id,
            platform: 'instagram',
            socialPostId: $post->id,
            permalink: 'https://www.instagram.com/p/ABC123/',
        );

        $this->assertEquals(1, CommunityPost::where('community_id', $this->pod->id)->where('social_post_id', $post->id)->count());
        $feed = CommunityPost::where('community_id', $this->pod->id)->where('social_post_id', $post->id)->first();
        $this->assertSame('instagram', $feed->platform);
        $this->assertSame('https://www.instagram.com/p/ABC123/', $feed->permalink);
        $this->assertSame('visible', $feed->feed_status);

        $this->assertDatabaseHas('community_notifications', ['community_id' => $this->pod->id, 'user_id' => $this->clark->id, 'feed_item_id' => $feed->id]);
        $this->assertDatabaseHas('community_notifications', ['community_id' => $this->pod->id, 'user_id' => $this->henry->id, 'feed_item_id' => $feed->id]);
        $this->assertDatabaseMissing('community_notifications', ['user_id' => $this->matthew->id]);
    }

    public function test_tenant_less_post_never_leaks_across_tenants(): void
    {
        $post = $this->socialPost($this->matthew);
        $otherTenant = Tenant::factory()->create();
        $stranger = User::factory()->create(['tenant_id' => $otherTenant->id]);
        $strangerPod = Community::create(['tenant_id' => $otherTenant->id, 'uid' => (string) Str::uuid(), 'name' => 'Other Tenant POD', 'slug' => 'other-tenant-pod', 'is_public' => true, 'status' => 'active', 'visibility' => 'public', 'join_policy' => 'open']);
        CommunityMember::create(['community_id' => $strangerPod->id, 'user_id' => $this->matthew->id, 'role' => 'member', 'status' => 'approved', 'joined_at' => now()]);

        app(PodCommunityService::class)->handlePublished(new SocialPostPublished($this->matthew->id, null, $post->account_id, 'instagram', $post->id));

        $this->assertDatabaseMissing('community_posts', ['social_post_id' => $post->id]);
    }

    public function test_missing_permalink_queues_reconcile_job(): void
    {
        Queue::fake();
        $post = $this->socialPost($this->matthew, SocialPost::STATUS_SUCCESS);
        $post->update(['link' => null]);

        app(PodCommunityService::class)->handlePublished(new SocialPostPublished($this->matthew->id, $this->tenant->id, $post->account_id, 'instagram', $post->id));

        Queue::assertPushed(ReconcilePublishedPostPermalink::class);
        Queue::assertPushed(FanOutPodNotifications::class);
    }

    public function test_reconcile_job_backfills_permalink_when_platform_late(): void
    {
        $post = $this->socialPost($this->matthew, SocialPost::STATUS_SUCCESS);
        $feed = CommunityPost::create([
            'community_id' => $this->pod->id, 'user_id' => $this->matthew->id, 'social_post_id' => $post->id,
            'social_account_id' => $post->account_id, 'platform' => 'instagram', 'content' => 'late link',
            'type' => CommunityPost::TYPE_SOCIAL_POST, 'status' => CommunityPost::STATUS_APPROVED,
            'feed_status' => CommunityPost::FEED_VISIBLE, 'shared_at' => now(),
        ]);
        $this->assertNull($feed->permalink);

        (new ReconcilePublishedPostPermalink($feed->id))->handle();

        $this->assertSame('https://www.instagram.com/p/ABC123/', $feed->fresh()->permalink);
    }

    public function test_second_delivery_backfills_missing_permalink(): void
    {
        $post = $this->socialPost($this->matthew, SocialPost::STATUS_SUCCESS);
        $post->update(['link' => null]);
        $svc = app(PodCommunityService::class);
        $svc->handlePublished(new SocialPostPublished($this->matthew->id, $this->tenant->id, $post->account_id, 'instagram', $post->id));
        $this->assertNull(CommunityPost::where('social_post_id', $post->id)->first()->permalink);

        $svc->handlePublished(new SocialPostPublished($this->matthew->id, $this->tenant->id, $post->account_id, 'instagram', $post->id, null, 'https://www.instagram.com/p/ABC123/'));

        $feed = CommunityPost::where('social_post_id', $post->id)->first();
        $this->assertSame('https://www.instagram.com/p/ABC123/', $feed->permalink);
        $this->assertEquals(1, CommunityPost::where('social_post_id', $post->id)->count());
    }

    public function test_database_rejects_duplicate_feed_item_for_same_pod_and_post(): void
    {
        $post = $this->socialPost($this->matthew, SocialPost::STATUS_SUCCESS);
        app(PodCommunityService::class)->handlePublished(new SocialPostPublished($this->matthew->id, $this->tenant->id, $post->account_id, 'instagram', $post->id));

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('community_posts')->insert([
            'community_id' => $this->pod->id,
            'user_id' => $this->matthew->id,
            'social_post_id' => $post->id,
            'type' => 'social_post',
            'status' => 'approved',
            'feed_status' => 'visible',
            'shared_at' => now(),
        ]);
    }

    public function test_join_policy_allows_re_request_after_rejection(): void
    {
        $policy = new \App\Policies\PodPolicy();
        $outsider = User::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->assertTrue($policy->join($outsider, $this->pod));

        CommunityMember::create(['community_id' => $this->pod->id, 'user_id' => $outsider->id, 'role' => 'member', 'status' => 'rejected', 'joined_at' => now()]);
        $this->assertTrue($policy->join($outsider, $this->pod));

        $member = CommunityMember::where('community_id', $this->pod->id)->where('user_id', $outsider->id)->first();
        $member->update(['status' => 'pending']);
        $this->assertFalse($policy->join($outsider, $this->pod));
    }

    public function test_accept_invite_requires_a_valid_invitation_token(): void
    {
        $invitee = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $token = Str::random(32);
        CommunityMember::create(['community_id' => $this->pod->id, 'user_id' => $invitee->id, 'role' => 'member', 'status' => 'pending', 'joined_at' => now(), 'invitation_token' => $token]);

        $controller = app(\App\Http\Controllers\User\CommunityController::class);
        $this->actingAs($invitee, 'web');

        $response = $controller->acceptInvite(request(), $this->pod);
        $this->assertTrue(CommunityMember::where('user_id', $invitee->id)->first()->status === 'pending');

        $response = $controller->acceptInvite(request()->merge(['token' => 'wrong-token']), $this->pod);
        $this->assertEquals('pending', CommunityMember::where('user_id', $invitee->id)->first()->status);

        $response = $controller->acceptInvite(request()->merge(['token' => $token]), $this->pod);
        $member = CommunityMember::where('user_id', $invitee->id)->first();
        $this->assertEquals('approved', $member->status);
        $this->assertNull($member->invitation_token);
    }

    public function test_social_post_persist_accepts_publishing_fields(): void
    {
        $post = $this->socialPost($this->matthew, SocialPost::STATUS_SUCCESS);
        $post->update([
            'title' => 'New stock available!',
            'excerpt' => 'Restocked',
            'hashtags' => ['lagos', 'vendors'],
            'tags' => ['market'],
            'error_message' => null,
            'external_url' => 'https://www.instagram.com/p/ABC123/',
        ]);

        $this->assertSame('New stock available!', $post->fresh()->title);
        $this->assertSame('https://www.instagram.com/p/ABC123/', $post->fresh()->external_url);
    }

    public function test_content_pipeline_publish_persists_without_schema_errors(): void
    {
        $seed = $this->socialPost($this->matthew, SocialPost::STATUS_SUCCESS);
        $post = new SocialPost();
        $post->tenant_id = $this->tenant->id;
        $post->account_id = $seed->account_id;
        $post->platform_id = $seed->platform_id;
        $post->user_id = $this->matthew->id;
        $post->content = 'Content pipeline post';
        $post->title = 'Adapted title';
        $post->excerpt = 'Adapted excerpt';
        $post->hashtags = ['a', 'b'];
        $post->status = SocialPost::STATUS_PENDING;
        $post->save();

        $post->update([
            'status' => SocialPost::STATUS_SUCCESS,
            'platform_response' => ['permalink' => 'https://www.instagram.com/p/XYZ/'],
            'external_url' => 'https://www.instagram.com/p/XYZ/',
        ]);

        $this->assertSame(SocialPost::STATUS_SUCCESS, (string) $post->fresh()->status);
        $this->assertSame('https://www.instagram.com/p/XYZ/', $post->fresh()->external_url);
    }

    public function test_publishing_job_no_longer_has_duplicate_community_path(): void
    {
        $this->assertFalse(method_exists(\App\Jobs\PublishingJob::class, 'notifyCommunities'));
    }

    public function test_api_share_post_requires_membership_and_ownership(): void
    {
        $post = $this->socialPost($this->matthew, SocialPost::STATUS_SUCCESS);

        $outsider = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->actingAs($outsider, 'sanctum')
            ->postJson('/api/communities/'.$this->pod->id.'/share-post', ['social_post_id' => $post->id])
            ->assertStatus(403);
        $this->assertDatabaseMissing('community_posts', ['social_post_id' => $post->id, 'user_id' => $outsider->id]);

        $otherUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
        CommunityMember::create(['community_id' => $this->pod->id, 'user_id' => $otherUser->id, 'role' => 'member', 'status' => 'approved', 'joined_at' => now()]);
        $this->actingAs($otherUser, 'sanctum')
            ->postJson('/api/communities/'.$this->pod->id.'/share-post', ['social_post_id' => $post->id])
            ->assertNotFound();
        $this->assertDatabaseMissing('community_posts', ['social_post_id' => $post->id, 'user_id' => $otherUser->id]);

        $this->actingAs($this->matthew, 'sanctum')
            ->postJson('/api/communities/'.$this->pod->id.'/share-post', ['social_post_id' => $post->id])
            ->assertCreated();
        $this->assertDatabaseHas('community_posts', ['social_post_id' => $post->id, 'user_id' => $this->matthew->id, 'platform' => 'instagram', 'feed_status' => 'visible']);

        $this->actingAs($this->matthew, 'sanctum')
            ->postJson('/api/communities/'.$this->pod->id.'/share-post', ['social_post_id' => $post->id])
            ->assertOk();
        $this->assertEquals(1, CommunityPost::where('social_post_id', $post->id)->where('community_id', $this->pod->id)->count());

        $this->assertDatabaseHas('community_notifications', ['community_id' => $this->pod->id, 'user_id' => $this->clark->id]);
        $this->assertDatabaseMissing('community_notifications', ['user_id' => $this->matthew->id]);
    }

    public function test_feed_endpoints_hide_unavailable_items(): void
    {
        $post = $this->socialPost($this->matthew, SocialPost::STATUS_SUCCESS);
        app(PodCommunityService::class)->handlePublished(new SocialPostPublished($this->matthew->id, $this->tenant->id, $post->account_id, 'instagram', $post->id));

        $this->assertSame(1, $this->pod->feedItems()->count());

        CommunityPost::where('social_post_id', $post->id)->update(['feed_status' => CommunityPost::FEED_HIDDEN]);

        $this->assertSame(0, $this->pod->feedItems()->count());
        $this->assertSame(1, $this->pod->posts()->where('status', CommunityPost::STATUS_APPROVED)->count());
    }
}