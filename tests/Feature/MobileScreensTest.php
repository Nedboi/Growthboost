<?php namespace Tests\Feature;

use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\ConnectedWebsite;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * GrowthBoost mobile app (nine screens) — navigation, active states,
 * workflow routes, community engagement persistence and tenant isolation.
 */
class MobileScreensTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $user;
    protected User $peer;
    protected Community $pod;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $mk = fn ($name) => User::factory()->create(['tenant_id' => $this->tenant->id, 'name' => $name]);
        $this->user = $mk('Ada');
        $this->peer = $mk('Chidi');

        $this->pod = Community::create([
            'tenant_id' => $this->tenant->id,
            'uid' => (string) Str::uuid(),
            'name' => 'Test POD',
            'slug' => 'test-pod-mobile-'.uniqid(),
            'description' => 'mobile test pod',
            'is_public' => true,
            'requires_approval' => false,
            'status' => 'active',
            'visibility' => 'public',
            'join_policy' => 'open',
        ]);
        foreach ([$this->user, $this->peer] as $member) {
            CommunityMember::create([
                'community_id' => $this->pod->id,
                'user_id' => $member->id,
                'role' => 'member',
                'status' => 'approved',
                'joined_at' => now(),
                'approved_at' => now(),
            ]);
        }
    }

    /** All nine primary screens render for an authenticated merchant. */
    public function test_all_nine_mobile_screens_render(): void
    {
        $screens = [
            'user.home',            // Screen 1
            'user.create.index',    // Screen 2
            'user.content.index',   // Screen 3
            'user.analytics.index', // Screen 4
            'user.store.index',     // Screen 5
            'user.orders.index',    // Screen 6
            'user.copilot.index',   // Screen 7
            'user.profile',         // Screen 8 (More)
            'user.pod.index',       // Screen 9 (POD Community)
        ];

        foreach ($screens as $routeName) {
            $this->actingAs($this->user, 'web')
                ->get(route($routeName))
                ->assertOk();
        }
    }

    /** Guests are pushed to the login flow by the auth guard. */
    public function test_guest_is_redirected_from_mobile_screens(): void
    {
        foreach (['user.home', 'user.pod.index', 'user.store.index'] as $routeName) {
            $this->get(route($routeName))->assertRedirect();
        }
    }

    /** Create menu tiles open real workflow screens (product tile shortcuts to the store form). */
    public function test_create_menu_workflows_render(): void
    {
        $workflows = [
            'user.create.post',
            'user.create.campaign',
            'user.create.plan',
            'user.create.ai',
            'user.store.product.create',
        ];

        foreach ($workflows as $routeName) {
            $this->actingAs($this->user, 'web')
                ->get(route($routeName))
                ->assertOk();
        }

        // The Product tile is a documented shortcut to the store product form.
        $this->actingAs($this->user, 'web')
            ->get(route('user.create.product'))
            ->assertRedirect(route('user.store.product.create'));
    }

    /** Exactly one bottom-nav destination is active and it is the live screen. */
    public function test_bottom_nav_marks_only_the_active_destination(): void
    {
        $cases = [
            'user.home',
            'user.content.index',
            'user.pod.index',
            'user.store.index',
        ];

        foreach ($cases as $screen) {
            $html = $this->actingAs($this->user, 'web')->get(route($screen))->assertOk()->getContent();

            $this->assertSame(
                1,
                substr_count($html, 'gb-bnav-item is-active'),
                "Expected exactly one active bottom-nav item while viewing {$screen}."
            );
            $this->assertStringContainsString(
                'gb-bnav-item is-active" href="'.route($screen).'"',
                $html,
                "Bottom nav should mark {$screen} active while viewing {$screen}."
            );
        }
    }

    /** Like toggle persists, keeps the counter accurate and is idempotent. */
    public function test_like_toggle_persists_with_consistent_counts(): void
    {
        $post = $this->makePost($this->peer, 'Hand-locked tees selling well');

        $this->actingAs($this->user, 'web')
            ->postJson(route('user.pod.like', $post->id))
            ->assertOk()
            ->assertJsonPath('active', true)
            ->assertJsonPath('count', 1);

        $this->assertDatabaseHas('community_post_likes', [
            'community_post_id' => $post->id,
            'user_id' => $this->user->id,
        ]);
        $this->assertSame(1, (int) $post->fresh()->likes_count);

        // Second tap removes the like — no duplicate rows, no negative counts.
        $this->actingAs($this->user, 'web')
            ->postJson(route('user.pod.like', $post->id))
            ->assertOk()
            ->assertJsonPath('active', false)
            ->assertJsonPath('count', 0);

        $this->assertDatabaseMissing('community_post_likes', [
            'community_post_id' => $post->id,
            'user_id' => $this->user->id,
        ]);
        $this->assertSame(0, (int) $post->fresh()->likes_count);
    }

    /** Comments persist, increment the post counter and notify the author. */
    public function test_comment_persists_and_counts(): void
    {
        $post = $this->makePost($this->peer, 'Which colourway should I restock?');

        $this->actingAs($this->user, 'web')
            ->postJson(route('user.pod.comment.store', $post->id), [
                'content' => 'The olive one flies off the shelf.',
            ])
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('count', 1);

        $this->assertDatabaseHas('community_comments', [
            'community_post_id' => $post->id,
            'user_id' => $this->user->id,
            'content' => 'The olive one flies off the shelf.',
        ]);
        $this->assertSame(1, (int) $post->fresh()->comments_count);
        $this->assertDatabaseHas('community_notifications', [
            'community_id' => $this->pod->id,
            'user_id' => $this->peer->id,
            'actor_id' => $this->user->id,
            'type' => 'comment',
        ]);
    }

    /** Follow/unfollow persists both ways. */
    public function test_follow_toggle_persists(): void
    {
        $this->actingAs($this->user, 'web')
            ->postJson(route('user.pod.follow', $this->peer->id))
            ->assertOk()
            ->assertJsonPath('active', true);

        $this->assertDatabaseHas('community_follows', [
            'follower_id' => $this->user->id,
            'following_id' => $this->peer->id,
        ]);

        $this->actingAs($this->user, 'web')
            ->postJson(route('user.pod.follow', $this->peer->id))
            ->assertOk()
            ->assertJsonPath('active', false);

        $this->assertDatabaseMissing('community_follows', [
            'follower_id' => $this->user->id,
            'following_id' => $this->peer->id,
        ]);
    }

    /** Group membership is server-validated: join persists, leave removes it. */
    public function test_group_join_and_leave_persist(): void
    {
        CommunityMember::where('community_id', $this->pod->id)
            ->where('user_id', $this->user->id)
            ->delete();

        $this->actingAs($this->user, 'web')
            ->post(route('user.communities.join', $this->pod->id))
            ->assertRedirect();

        $this->assertDatabaseHas('community_members', [
            'community_id' => $this->pod->id,
            'user_id' => $this->user->id,
        ]);

        $this->actingAs($this->user, 'web')
            ->post(route('user.communities.leave', $this->pod->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('community_members', [
            'community_id' => $this->pod->id,
            'user_id' => $this->user->id,
        ]);
    }

    /** Private POD content never renders for a non-member. */
    public function test_private_group_post_is_hidden_from_non_members(): void
    {
        $post = $this->makePost($this->peer, 'Members-only drop details');
        $this->pod->update(['visibility' => 'private', 'is_public' => false]);

        CommunityMember::where('community_id', $this->pod->id)
            ->where('user_id', $this->user->id)
            ->delete();

        $this->actingAs($this->user, 'web')
            ->get(route('user.pod.post', $post->id))
            ->assertForbidden();

        $this->actingAs($this->user, 'web')
            ->postJson(route('user.pod.like', $post->id))
            ->assertForbidden();
    }

    /** Store connections resolve by uid but never cross tenants. */
    public function test_connected_websites_are_tenant_scoped(): void
    {
        $foreign = Tenant::factory()->create();
        $site = ConnectedWebsite::create([
            'tenant_id' => $foreign->id,
            'name' => 'Foreign store',
            'connector_type' => 'nazmart',
            'website_url' => 'https://foreign.example.com',
            'status' => 'connected',
        ]);

        $this->actingAs($this->user, 'web')
            ->get(route('user.connected-websites.edit', $site->uid))
            ->assertNotFound();

        $own = ConnectedWebsite::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Own store',
            'connector_type' => 'nazmart',
            'website_url' => 'https://own.example.com',
            'status' => 'connected',
        ]);

        $this->actingAs($this->user, 'web')
            ->get(route('user.connected-websites.edit', $own->uid))
            ->assertOk();
    }

    /** Orders screen: search, status change, validation and tenant isolation. */
    public function test_orders_screen_search_filter_and_status_update(): void
    {
        $own = Order::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'order_number' => 'GB-OWN-001',
            'status' => 'processing',
            'total_amount' => 4500,
            'currency' => 'NGN',
        ]);

        $foreignTenant = Tenant::factory()->create();
        $foreign = Order::create([
            'tenant_id' => $foreignTenant->id,
            'order_number' => 'GB-FOREIGN-999',
            'status' => 'processing',
            'total_amount' => 900,
            'currency' => 'NGN',
        ]);

        $list = $this->actingAs($this->user, 'web')
            ->get(route('user.orders.index', ['q' => 'GB-OWN']))
            ->assertOk();
        $this->assertStringContainsString('GB-OWN-001', $list->getContent());
        $this->assertStringNotContainsString('GB-FOREIGN-999', $list->getContent());

        // Foreign order details are refused server-side.
        $this->actingAs($this->user, 'web')
            ->get(route('user.orders.show', $foreign->id))
            ->assertForbidden();

        // Status change persists through the backend.
        $this->actingAs($this->user, 'web')
            ->post(route('user.orders.status', $own->id), ['status' => 'shipped'])
            ->assertRedirect(route('user.orders.show', $own->id));

        $this->assertSame('shipped', $own->fresh()->status);

        // Invalid statuses are rejected by validation.
        $this->actingAs($this->user, 'web')
            ->from(route('user.orders.show', $own->id))
            ->post(route('user.orders.status', $own->id), ['status' => 'teleported'])
            ->assertSessionHasErrors('status');
    }

    /** The Home screen renders KPI/chart structure without mockup figures. */
    public function test_home_screen_renders_kpi_and_chart_structure(): void
    {
        $html = $this->actingAs($this->user, 'web')
            ->get(route('user.home', ['range' => '7d']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('gb-mini-kpis', $html);
        $this->assertStringContainsString('Revenue Overview', $html);
        // Mockup sample figures must never leak into a real merchant screen.
        $this->assertStringNotContainsString('1,284,500', $html);
    }

    protected function makePost(User $author, string $content): CommunityPost
    {
        return CommunityPost::create([
            'community_id' => $this->pod->id,
            'user_id' => $author->id,
            'content' => $content,
            'category' => 'general',
            'type' => 'discussion',
            'status' => CommunityPost::STATUS_APPROVED,
            'feed_status' => CommunityPost::FEED_VISIBLE,
        ]);
    }
}
