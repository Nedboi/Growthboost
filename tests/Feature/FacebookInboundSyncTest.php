<?php

namespace Tests\Feature;

use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Models\SocialContent;
use App\Models\SocialSyncRun;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SocialSync\Contracts\ProviderException;
use App\Services\SocialSync\FacebookOAuthStateStore;
use App\Services\SocialSync\InstagramOAuthStateStore;
use App\Services\SocialSync\InstagramSyncService;
use App\Services\SocialSync\Providers\FacebookSocialProvider;
use App\Services\SocialSync\SocialProviderRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// P1: fixtures
class FacebookInboundSyncTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;
    private Tenant $tenantB;
    private User $userA;
    private User $userB;
    private MediaPlatform $platform;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create(['company_name' => 'FB A', 'subdomain' => 'fb-a', 'domain' => 'fb-a.example.com']);
        $this->tenantB = Tenant::create(['company_name' => 'FB B', 'subdomain' => 'fb-b', 'domain' => 'fb-b.example.com']);

        $this->userA = User::create(['tenant_id' => $this->tenantA->id, 'name' => 'User A', 'email' => 'fb-a@example.com', 'password' => bcrypt('password')]);
        $this->userB = User::create(['tenant_id' => $this->tenantB->id, 'name' => 'User B', 'email' => 'fb-b@example.com', 'password' => bcrypt('password')]);

        $this->platform = MediaPlatform::create([
            'name' => 'Facebook',
            'slug' => 'facebook',
            'configuration' => [
                'client_id' => 'fb-test-client',
                'client_secret' => 'fb-test-secret',
                'graph_api_url' => 'https://graph.local',
                'app_version' => 'v21.0',
            ],
            'status' => '1',
            'is_integrated' => '1',
        ]);
    }

    private function provider(): FacebookSocialProvider
    {
        return app(FacebookSocialProvider::class);
    }

    /**
     * InstagramSyncService is the SHARED provider-agnostic orchestrator —
     * platform, dedupe and run rows all come from the injected provider.
     */
    private function svc(): InstagramSyncService
    {
        return new InstagramSyncService($this->provider());
    }

    private function makeAccount(Tenant $tenant, array $overrides = []): SocialAccount
    {
        $userId = $tenant->id === $this->tenantA->id ? $this->userA->id : $this->userB->id;

        return SocialAccount::create(array_merge([
            'platform_id' => $this->platform->id,
            'tenant_id' => $tenant->id,
            'user_id' => $userId,
            'name' => 'fb-acct',
            'account_id' => '111122223333',
            'account_information' => [
                'page_name' => 'Shop Page',
                'user_fbid' => '99887766',
                'connected_via' => 'facebook_provider',
            ],
            'status' => '1',
            'is_connected' => '1',
            'is_official' => '1',
            'account_type' => '1',
            // Non-expiring Page token: access_token_expire_at stays NULL.
            'access_token_expire_at' => null,
            'token' => 'page_tok',
            'refresh_token' => 'user_long_tok',
            'refresh_token_expire_at' => now()->addDays(55),
        ], $overrides));
    }

    /** Raw {page}/feed item shape (photo post). */
    private function feedItem(string $id, string $ts = '2024-05-01T10:00:00+0000'): array
    {
        return [
            'id' => $id,
            'message' => "Post {$id}",
            'created_time' => $ts,
            'permalink_url' => "https://www.facebook.com/shop/posts/{$id}",
            'status_type' => 'mobile_status_update',
            'full_picture' => "http://cdn/{$id}.jpg",
            'attachments' => ['data' => [[
                'type' => 'photo',
                'media' => ['image' => ['src' => "http://cdn/{$id}.jpg"]],
            ]]],
        ];
    }
// P2: oauth tests
    public function test_connect_builds_authorize_url_and_persists_state(): void
    {
        $url = $this->provider()->connect($this->platform, $this->userA);

        $this->assertStringStartsWith('https://www.facebook.com/v21.0/dialog/oauth?', $url);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);

        $this->assertSame('fb-test-client', $params['client_id']);
        $this->assertStringEndsWith('/user/social/facebook/callback', $params['redirect_uri']);
        $this->assertStringContainsString('pages_show_list', $params['scope']);
        $this->assertStringContainsString('pages_read_engagement', $params['scope']);
        $this->assertNotEmpty($params['state']);

        $ctx = FacebookOAuthStateStore::pull($params['state']);
        $this->assertNotNull($ctx);
        $this->assertSame((int) $this->userA->id, $ctx['user_id']);
        $this->assertSame((int) $this->platform->id, $ctx['platform_id']);
    }

    public function test_callback_denied_maps_to_auth(): void
    {
        try {
            $this->provider()->callback($this->platform, $this->userA, ['error' => 'access_denied']);
            $this->fail('Expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertTrue($e->isAuth());
        }
    }

    public function test_callback_rejects_invalid_state(): void
    {
        try {
            $this->provider()->callback($this->platform, $this->userA, ['code' => 'x', 'state' => 'state-other']);
            $this->fail('Expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertTrue($e->isAuth());
        }
    }

    public function test_callback_without_pages_maps_to_auth(): void
    {
        FacebookOAuthStateStore::put('state-np', $this->userA->id, $this->tenantA->id, $this->platform->id);

        Http::fake([
            'graph.local*' => Http::sequence()
                ->push(['access_token' => 'short_tok', 'expires_in' => 3600])
                ->push(['access_token' => 'long_user_tok', 'expires_in' => 5184000])
                ->push(['id' => '99887766', 'name' => 'Merchant'])
                ->push(['data' => []]),
        ]);

        try {
            $this->provider()->callback($this->platform, $this->userA, ['code' => 'c', 'state' => 'state-np']);
            $this->fail('Expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertTrue($e->isAuth());
        }

        $this->assertSame(0, SocialAccount::where('platform_id', $this->platform->id)->count());
    }
    public function test_callback_persists_every_authorized_page_with_tokens(): void
    {
        FacebookOAuthStateStore::put('state-ok', $this->userA->id, $this->tenantA->id, $this->platform->id);

        Http::fake([
            // code exchange → long-lived user token → /me → /me/accounts
            'graph.local*' => Http::sequence()
                ->push(['access_token' => 'short_tok', 'expires_in' => 3600])
                ->push(['access_token' => 'long_user_tok', 'expires_in' => 5184000])
                ->push(['id' => '99887766', 'name' => 'Merchant'])
                ->push(['data' => [
                    ['id' => '1111', 'name' => 'Page One', 'access_token' => 'page_tok_1', 'category' => 'Retail'],
                    ['id' => '2222', 'name' => 'Page Two', 'access_token' => 'page_tok_2', 'category' => 'Retail'],
                ]]),
        ]);

        $account = $this->provider()->callback($this->platform, $this->userA, ['code' => 'authcode', 'state' => 'state-ok']);

        $this->assertSame('1111', $account->account_id);
        $this->assertSame($this->tenantA->id, (int) $account->tenant_id);
        $this->assertSame((int) $this->userA->id, (int) $account->user_id);
        $this->assertSame('1', (string) $account->account_type); // AccountType::PAGE

        // ONE handshake, EVERY authorized Page persisted as its own account.
        $ids = SocialAccount::where('platform_id', $this->platform->id)->pluck('account_id')->all();
        sort($ids);
        $this->assertSame(['1111', '2222'], $ids);

        // Page token in `token` — encrypted at rest, plaintext in the model.
        $raw = \DB::table('social_accounts')->where('id', $account->id)->value('token');
        $this->assertNotSame('page_tok_1', $raw);

        $fresh = $account->fresh();
        $this->assertSame('page_tok_1', $fresh->token);
        $this->assertSame('long_user_tok', $fresh->refresh_token);
        // Non-expiring Page token: TokenVault must never try to exchange it.
        $this->assertNull($fresh->access_token_expire_at);
        $this->assertNotNull($fresh->refresh_token_expire_at);
        $this->assertSame('99887766', $fresh->account_information->user_fbid ?? null);
        $this->assertSame('facebook_provider', $fresh->account_information->connected_via ?? null);

        $pageTwo = SocialAccount::where('account_id', '2222')->first();
        $this->assertNotNull($pageTwo);
        $this->assertSame('page_tok_2', $pageTwo->fresh()->token);
        $this->assertSame($this->tenantA->id, (int) $pageTwo->tenant_id);

        // One-time state: consumed after use.
        $this->assertNull(FacebookOAuthStateStore::pull('state-ok'));
    }
    public function test_normalize_maps_facebook_posts_to_library_shape(): void
    {
        $p = $this->provider();

        $photo = $p->normalizeMedia([
            'id' => '1111_1',
            'message' => 'New drop!',
            'created_time' => '2024-03-01T09:30:00+0000',
            'permalink_url' => 'https://www.facebook.com/shop/posts/1111_1',
            'status_type' => 'mobile_status_update',
            'full_picture' => 'http://cdn/full1.jpg',
            'attachments' => ['data' => [[
                'type' => 'photo',
                'media' => ['image' => ['src' => 'http://cdn/photo1.jpg']],
            ]]],
        ]);
        $this->assertSame('image', $photo['post_type']);
        $this->assertSame('1111_1', $photo['platform_post_id']);
        $this->assertSame('New drop!', $photo['caption']);
        $this->assertNull($photo['description']);
        $this->assertSame('http://cdn/photo1.jpg', $photo['media_url']);
        $this->assertSame('http://cdn/full1.jpg', $photo['thumbnail_url']);
        $this->assertSame('https://www.facebook.com/shop/posts/1111_1', $photo['permalink']);
        $this->assertSame('2024-03-01 09:30:00', $photo['published_at']);
        $this->assertSame('mobile_status_update', $photo['metadata']['status_type']);

        $video = $p->normalizeMedia([
            'id' => '1111_2',
            'message' => 'Watch this',
            'created_time' => '2024-03-02T10:00:00+0000',
            'permalink_url' => 'https://www.facebook.com/shop/videos/1111_2',
            'status_type' => 'video',
            'full_picture' => 'http://cdn/vthumb.jpg',
            'attachments' => ['data' => [[
                'type' => 'video',
                'media' => ['image' => ['src' => 'http://cdn/vthumb.jpg']],
            ]]],
        ]);
        $this->assertSame('video', $video['post_type']);
        // No official streamable src on feed attachments — thumbnail + permalink.
        $this->assertNull($video['media_url']);
        $this->assertSame('http://cdn/vthumb.jpg', $video['thumbnail_url']);

        $carousel = $p->normalizeMedia([
            'id' => '1111_3',
            'message' => 'Set of 3',
            'created_time' => '2024-03-03T11:00:00+0000',
            'permalink_url' => 'https://www.facebook.com/shop/posts/1111_3',
            'status_type' => 'mobile_status_update',
            'full_picture' => 'http://cdn/a.jpg',
            'attachments' => ['data' => [[
                'type' => 'share',
                'subattachments' => ['data' => [
                    ['type' => 'photo', 'media' => ['image' => ['src' => 'http://cdn/a.jpg']]],
                    ['type' => 'photo', 'media' => ['image' => ['src' => 'http://cdn/b.jpg']]],
                    ['type' => 'photo', 'media' => ['image' => ['src' => 'http://cdn/c.jpg']]],
                ]],
            ]]],
        ]);
        $this->assertSame('carousel', $carousel['post_type']);
        $this->assertCount(3, $carousel['metadata']['children']);
        $this->assertSame('http://cdn/a.jpg', $carousel['media_url']);

        $text = $p->normalizeMedia([
            'id' => '1111_4',
            'message' => 'Just text',
            'created_time' => '2024-03-04T12:00:00+0000',
            'permalink_url' => 'https://www.facebook.com/shop/posts/1111_4',
            'status_type' => 'mobile_status_update',
            'full_picture' => 'http://cdn/t.jpg',
        ]);
        $this->assertSame('feed', $text['post_type']);
        $this->assertNull($text['media_url']);
        $this->assertSame('http://cdn/t.jpg', $text['thumbnail_url']);
        $this->assertSame('Just text', $text['caption']);
    }
// P3: media retrieval + sync tests
    public function test_list_media_paginates_with_cursor(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'graph.local*' => Http::sequence()
                ->push(['data' => [$this->feedItem('f1')], 'paging' => ['next' => 'https://graph.local/next-page']])
                ->push(['data' => [$this->feedItem('f2')], 'paging' => []]),
        ]);

        $page1 = $this->provider()->listMedia($account);
        $this->assertTrue($page1['has_more']);
        $this->assertSame('https://graph.local/next-page', $page1['next_cursor']);
        $this->assertCount(1, $page1['items']);
        $this->assertSame('f1', $page1['items'][0]['id']);

        $page2 = $this->provider()->listMedia($account, $page1['next_cursor']);
        $this->assertFalse($page2['has_more']);
        $this->assertNull($page2['next_cursor']);
        $this->assertSame('f2', $page2['items'][0]['id']);
    }

    public function test_get_media_returns_single_post(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake(['graph.local*' => Http::response($this->feedItem('detail1'), 200)]);

        $raw = $this->provider()->getMedia($account, '1111_99');
        $this->assertSame('detail1', $raw['id']);

        $normalized = $this->provider()->normalizeMedia($raw);
        $this->assertSame('image', $normalized['post_type']);
    }

    public function test_sync_persists_media_and_dedupes_on_rerun(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'graph.local*' => Http::response([
                'data' => [$this->feedItem('m1'), $this->feedItem('m2', '2024-04-01T08:00:00+0000')],
                'paging' => [],
            ], 200),
        ]);

        $r1 = $this->svc()->syncAccount($this->tenantA, $account, 'manual');
        $this->assertSame('success', $r1['status']);
        $this->assertSame(2, $r1['new']);
        $this->assertSame(0, $r1['existing']);

        $row = SocialContent::forTenant($this->tenantA->id)->where('platform_post_id', 'm1')->first();
        $this->assertNotNull($row);
        $this->assertSame('facebook', $row->platform);
        $this->assertSame('image', $row->post_type);
        $this->assertSame('https://www.facebook.com/shop/posts/m1', $row->permalink);
        $this->assertSame(SocialContent::STATUS_SYNCED, $row->sync_status);

        $r2 = $this->svc()->syncAccount($this->tenantA, $account, 'manual');
        $this->assertSame(0, $r2['new']);
        $this->assertSame(2, $r2['existing']);
        $this->assertSame(2, SocialContent::forTenant($this->tenantA->id)->count());

        $run = SocialSyncRun::forTenant($this->tenantA->id)->orderByDesc('id')->first();
        $this->assertNotNull($run);
        $this->assertSame('facebook', $run->platform);
        $this->assertSame('success', $run->status);
    }

    public function test_sync_pagination_walks_cursors(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'pagewalk.local*' => Http::sequence()
                ->push(['data' => [$this->feedItem('p1')], 'paging' => ['next' => 'https://pagewalk.local/n2']])
                ->push(['data' => [$this->feedItem('p2')], 'paging' => []]),
        ]);

        // Point the platform base at the fake host for this test.
        $this->platform->configuration = array_merge((array) $this->platform->configuration, ['graph_api_url' => 'https://pagewalk.local']);
        $this->platform->save();

        $r = $this->svc()->syncAccount($this->tenantA, $account->fresh('platform'), 'manual');
        $this->assertSame(2, $r['found']);
        $this->assertSame(2, $r['pages']);
        $this->assertSame(2, SocialContent::forTenant($this->tenantA->id)->count());
    }

    public function test_sync_incremental_since_stops_early(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'graph.local*' => Http::response(['data' => [
                $this->feedItem('new1', '2024-06-01T10:00:00+0000'),
                $this->feedItem('old1', '2024-01-01T10:00:00+0000'),
            ], 'paging' => []], 200),
        ]);

        $r = $this->svc()->syncAccount($this->tenantA, $account, 'manual', '2024-05-15 00:00:00');
        $this->assertSame(1, $r['found']);
        $this->assertSame(1, $r['new']);
        $this->assertTrue(SocialContent::forTenant($this->tenantA->id)->where('platform_post_id', 'new1')->exists());
        $this->assertFalse(SocialContent::forTenant($this->tenantA->id)->where('platform_post_id', 'old1')->exists());
    }
// P4: error + isolation tests
    public function test_sync_rate_limit_records_error_run(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'graph.local*' => Http::response(['error' => ['message' => 'Application request limit reached', 'code' => 4]], 429),
        ]);

        $r = $this->svc()->syncAccount($this->tenantA, $account, 'hourly');
        $this->assertSame('error', $r['status']);
        $this->assertSame(0, SocialContent::forTenant($this->tenantA->id)->count());

        $run = SocialSyncRun::forTenant($this->tenantA->id)->first();
        $this->assertNotNull($run);
        $this->assertSame('error', $run->status);

        // Rate limited = back off later; NOT a reconnect flag.
        $this->assertSame('1', (string) $account->fresh()->is_connected);
        $this->assertFalse((bool) ($account->fresh()->account_information->needs_reconnect ?? false));
    }

    public function test_sync_auth_failure_flags_reconnect(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'graph.local*' => Http::response(['error' => ['message' => 'Error validating access token: Session has expired', 'code' => 190]], 400),
        ]);

        $r = $this->svc()->syncAccount($this->tenantA, $account, 'hourly');
        $this->assertSame('error', $r['status']);

        $fresh = $account->fresh();
        $this->assertSame('0', (string) $fresh->is_connected);
        $this->assertTrue((bool) ($fresh->account_information->needs_reconnect ?? false));
    }

    public function test_sync_server_error_is_transient(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake(['graph.local*' => Http::response('oops', 500)]);

        $r = $this->svc()->syncAccount($this->tenantA, $account, 'hourly');
        $this->assertSame('error', $r['status']);
        // Transient: NOT flagged for reconnect, stays connected.
        $this->assertSame('1', (string) $account->fresh()->is_connected);
    }

    public function test_sync_missing_token_maps_to_reconnect(): void
    {
        // social_accounts.token is NOT NULL — an empty token is how a
        // "missing token" account looks; validToken() treats '' as missing.
        $account = $this->makeAccount($this->tenantA, ['token' => '', 'refresh_token' => '']);

        // validToken fails BEFORE any HTTP call — TokenRefreshException is
        // translated to ProviderException(AUTH) by the provider.
        $r = $this->svc()->syncAccount($this->tenantA, $account, 'hourly');
        $this->assertSame('error', $r['status']);

        $fresh = SocialAccount::find($account->id);
        $this->assertSame('0', (string) $fresh->is_connected);
        $this->assertTrue((bool) ($fresh->account_information->needs_reconnect ?? false));
    }

    public function test_sync_rejects_cross_tenant_account(): void
    {
        $otherAccount = $this->makeAccount($this->tenantB);

        $r = $this->svc()->syncAccount($this->tenantA, $otherAccount, 'hourly');
        $this->assertSame('error', $r['status']);
        $this->assertSame(0, SocialContent::forTenant($this->tenantA->id)->count());
    }

    public function test_same_post_id_isolated_per_tenant(): void
    {
        $accountA = $this->makeAccount($this->tenantA);
        $accountB = $this->makeAccount($this->tenantB, ['account_id' => '44445555']);

        Http::fake([
            'graph.local*' => Http::response(['data' => [$this->feedItem('shared1')], 'paging' => []], 200),
        ]);

        $this->svc()->syncAccount($this->tenantA, $accountA, 'manual');
        $this->svc()->syncAccount($this->tenantB, $accountB, 'manual');

        $this->assertSame(1, SocialContent::forTenant($this->tenantA->id)->count());
        $this->assertSame(1, SocialContent::forTenant($this->tenantB->id)->count());
    }
// P5: registry + disconnect + state store tests
    public function test_registry_resolves_facebook(): void
    {
        $registry = app(SocialProviderRegistry::class);

        $this->assertTrue($registry->has('facebook'));
        $this->assertInstanceOf(FacebookSocialProvider::class, $registry->get('facebook'));
        $this->assertContains('facebook', $registry->slugs());

        // Instagram registration preserved.
        $this->assertTrue($registry->has('instagram'));
        $this->assertContains('instagram', $registry->slugs());
    }

    public function test_disconnect_marks_local_and_revokes_permissions(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake(['graph.local*' => Http::response(['success' => true], 200)]);

        $this->provider()->disconnect($account);

        $this->assertSame('0', (string) $account->fresh()->is_connected);

        // Official revocation: DELETE /{user-fbid}/permissions with the
        // long-lived USER token kept at connect time.
        Http::assertSent(function ($request) {
            return $request->method() === 'DELETE'
                && str_contains($request->url(), '/99887766/permissions');
        });
    }

    public function test_disconnect_without_revocation_context_stays_local(): void
    {
        // No user_fbid in account_information → skip the remote call, the
        // local disconnect still succeeds (it is authoritative).
        $account = $this->makeAccount($this->tenantA, [
            'account_information' => ['page_name' => 'Shop Page'],
        ]);

        Http::fake(['graph.local*' => Http::response(['success' => true], 200)]);

        $this->provider()->disconnect($account);

        $this->assertSame('0', (string) $account->fresh()->is_connected);
        Http::assertNothingSent();
    }

    public function test_state_store_is_namespaced_from_instagram(): void
    {
        FacebookOAuthStateStore::put('shared-nonce', $this->userA->id, $this->tenantA->id, $this->platform->id);

        // Same nonce in the Instagram namespace must not resolve it.
        $this->assertNull(InstagramOAuthStateStore::pull('shared-nonce'));

        $ctx = FacebookOAuthStateStore::pull('shared-nonce');
        $this->assertNotNull($ctx);
        $this->assertSame((int) $this->userA->id, $ctx['user_id']);

        // One-time consumption.
        $this->assertNull(FacebookOAuthStateStore::pull('shared-nonce'));
    }
}






