<?php

namespace Tests\Feature;

use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Models\SocialContent;
use App\Models\SocialSyncRun;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SocialSync\Contracts\ProviderException;
use App\Services\SocialSync\Contracts\SocialMediaProviderInterface;
use App\Services\SocialSync\FacebookOAuthStateStore;
use App\Services\SocialSync\InstagramSyncService;
use App\Services\SocialSync\Providers\TikTokSocialProvider;
use App\Services\SocialSync\SocialProviderRegistry;
use App\Services\SocialSync\TikTokOAuthStateStore;
use App\Services\SocialSync\TikTokPkceStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

// P1: fixtures
class TikTokInboundSyncTest extends TestCase
{
    use RefreshDatabase;

    /** 2024-05-01 10:00:00 UTC */
    private const SAMPLE_CREATE_TIME = 1714567200;

    private Tenant $tenantA;
    private Tenant $tenantB;
    private User $userA;
    private User $userB;
    private MediaPlatform $platform;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create(['company_name' => 'TT A', 'subdomain' => 'tt-a', 'domain' => 'tt-a.example.com']);
        $this->tenantB = Tenant::create(['company_name' => 'TT B', 'subdomain' => 'tt-b', 'domain' => 'tt-b.example.com']);

        $this->userA = User::create(['tenant_id' => $this->tenantA->id, 'name' => 'User A', 'email' => 'tt-a@example.com', 'password' => bcrypt('password')]);
        $this->userB = User::create(['tenant_id' => $this->tenantB->id, 'name' => 'User B', 'email' => 'tt-b@example.com', 'password' => bcrypt('password')]);

        $this->platform = MediaPlatform::create([
            'name' => 'TikTok',
            'slug' => 'tiktok',
            'configuration' => [
                'client_key' => 'tt-test-key',
                'client_secret' => 'tt-test-secret',
                'app_version' => 'v2',
                'api_base_url' => 'https://tt.local',
            ],
            'status' => '1',
            'is_integrated' => '1',
        ]);
    }

    private function provider(): TikTokSocialProvider
    {
        return app(TikTokSocialProvider::class);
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
            'name' => 'tt-acct',
            'account_id' => 'ou_test_123',
            'account_information' => [
                'open_id' => 'ou_test_123',
                'display_name' => 'TT Merchant',
                'username' => 'tt_merchant',
                'connected_via' => 'tiktok_provider',
            ],
            'status' => '1',
            'is_connected' => '1',
            'is_official' => '1',
            'account_type' => '0',
            // NULL expiry => TokenVault never triggers an exchange unless a
            // test opts in explicitly (mirrors the Facebook fixtures).
            'access_token_expire_at' => null,
            'token' => 'tt-access',
            'refresh_token' => 'tt-refresh',
            'refresh_token_expire_at' => now()->addDays(55),
        ], $overrides));
    }

    private function video(array $overrides = []): array
    {
        return array_merge([
            'id' => '7100000000000000001',
            'create_time' => self::SAMPLE_CREATE_TIME,
            'title' => 'Summer lookbook',
            'video_description' => 'New arrivals #summer',
            'cover_image_url' => 'https://cdn.tt.local/cover1.jpg',
            'share_url' => 'https://www.tiktok.com/@tt_merchant/video/7100000000000000001',
            'embed_link' => 'https://www.tiktok.com/embed/v2/7100000000000000001',
            'duration' => 34,
            'like_count' => 12,
            'comment_count' => 3,
            'share_count' => 1,
            'view_count' => 456,
        ], $overrides);
    }

    private function validState(): string
    {
        $state = 'state-ok';
        TikTokOAuthStateStore::put($state, $this->userA->id, $this->tenantA->id, $this->platform->id);
        TikTokPkceStore::put($state, 'pkce-verifier-abc');

        return $state;
    }

    public function test_connect_builds_authorize_url_with_pkce_and_state(): void
    {
        $url = $this->provider()->connect($this->platform, $this->userA);

        $this->assertStringStartsWith('https://www.tiktok.com/v2/auth/authorize/?', $url);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

        $this->assertSame('tt-test-key', $q['client_key']);
        $this->assertSame('code', $q['response_type']);
        $this->assertSame(url('/user/social/tiktok/callback'), $q['redirect_uri']);
        $this->assertStringContainsString('user.info.basic', $q['scope']);
        $this->assertStringContainsString('video.list', $q['scope']);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertNotEmpty($q['state']);

        // State binds THIS user + platform (CSRF / tenant binding).
        $ctx = TikTokOAuthStateStore::pull($q['state']);
        $this->assertNotNull($ctx);
        $this->assertSame((int) $this->userA->id, $ctx['user_id']);
        $this->assertSame((int) $this->platform->id, $ctx['platform_id']);

        // PKCE verifier stored server-side; challenge derives from it (S256).
        $verifier = TikTokPkceStore::peek($q['state']);
        $this->assertNotNull($verifier);
        $expected = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $this->assertSame($expected, $q['code_challenge']);

        // One-time state.
        $this->assertNull(TikTokOAuthStateStore::pull($q['state']));
    }

    public function test_callback_denied_maps_to_auth(): void
    {
        try {
            $this->provider()->callback($this->platform, $this->userA, ['error' => 'access_denied']);
            $this->fail('Expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertSame(ProviderException::AUTH, $e->category());
        }
    }

    public function test_callback_rejects_invalid_state(): void
    {
        try {
            $this->provider()->callback($this->platform, $this->userA, ['code' => 'c', 'state' => 'unknown-state']);
            $this->fail('Expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertSame(ProviderException::AUTH, $e->category());
        }
    }

    public function test_callback_missing_pkce_verifier_maps_to_auth(): void
    {
        TikTokOAuthStateStore::put('state-nopkce', $this->userA->id, $this->tenantA->id, $this->platform->id);

        try {
            $this->provider()->callback($this->platform, $this->userA, ['code' => 'c', 'state' => 'state-nopkce']);
            $this->fail('Expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertSame(ProviderException::AUTH, $e->category());
        }
    }

    public function test_callback_persists_account_with_encrypted_tokens(): void
    {
        $state = $this->validState();

        Http::fake([
            'tt.local/v2/oauth/token*' => Http::response([
                'access_token' => 'tt-access-new',
                'expires_in' => 86400,
                'open_id' => 'ou_test_123',
                'refresh_expires_in' => 31536000,
                'refresh_token' => 'tt-refresh-new',
                'scope' => 'user.info.basic user.info.profile video.list',
                'token_type' => 'bearer',
            ]),
            'tt.local/v2/user/info*' => Http::response([
                'data' => ['user' => [
                    'open_id' => 'ou_test_123',
                    'union_id' => 'un_test_9',
                    'display_name' => 'TT Merchant',
                    'avatar_url' => 'https://cdn.tt.local/avatar.jpg',
                    'username' => 'tt_merchant',
                ]],
            ]),
        ]);

        $account = $this->provider()->callback($this->platform, $this->userA, ['code' => 'authcode', 'state' => $state]);

        $this->assertSame('ou_test_123', $account->account_id);
        $this->assertSame($this->tenantA->id, (int) $account->tenant_id);
        $this->assertSame((int) $this->userA->id, (int) $account->user_id);
        $this->assertSame('0', (string) $account->account_type); // AccountType::PROFILE
        $this->assertSame('TT Merchant', $account->name);

        // Encrypted at rest, plaintext in the model.
        $raw = \DB::table('social_accounts')->where('id', $account->id)->value('token');
        $this->assertNotSame('tt-access-new', $raw);

        $fresh = $account->fresh();
        $this->assertSame('tt-access-new', $fresh->token);
        $this->assertSame('tt-refresh-new', $fresh->refresh_token);
        $this->assertNotNull($fresh->access_token_expire_at);
        $this->assertTrue($fresh->access_token_expire_at->between(now()->addSeconds(86000), now()->addSeconds(87000)));
        $this->assertTrue($fresh->refresh_token_expire_at->between(now()->addSeconds(31535000), now()->addSeconds(31537000)));
        $this->assertSame('tt_merchant', $fresh->account_information->username ?? null);
        $this->assertSame('tiktok_provider', $fresh->account_information->connected_via ?? null);

        // One-time state + PKCE verifier: consumed after use.
        $this->assertNull(TikTokOAuthStateStore::pull($state));
        $this->assertNull(TikTokPkceStore::pull($state));

        // Exchange used the official token endpoint with the PKCE verifier.
        Http::assertSent(function ($req) {
            return str_contains($req->url(), '/v2/oauth/token/')
                && $req->method() === 'POST'
                && $req['grant_type'] === 'authorization_code'
                && $req['code_verifier'] === 'pkce-verifier-abc'
                && $req['redirect_uri'] === url('/user/social/tiktok/callback');
        });
    }

    public function test_normalize_maps_tiktok_video_to_library_shape(): void
    {
        $n = $this->provider()->normalizeMedia($this->video());

        $this->assertSame('7100000000000000001', $n['platform_post_id']);
        $this->assertSame('video', $n['post_type']);
        $this->assertSame('Summer lookbook New arrivals #summer', $n['caption']);
        $this->assertSame('New arrivals #summer', $n['description']);
        $this->assertNull($n['media_url']); // Display API exposes no file URLs
        $this->assertSame('https://cdn.tt.local/cover1.jpg', $n['thumbnail_url']);
        $this->assertSame('https://www.tiktok.com/@tt_merchant/video/7100000000000000001', $n['permalink']);
        $this->assertSame(\Carbon\Carbon::createFromTimestamp(self::SAMPLE_CREATE_TIME)->toDateTimeString(), $n['published_at']);
        $this->assertSame(34, $n['metadata']['duration']);
        $this->assertSame(456, $n['metadata']['view_count']);
        $this->assertSame(12, $n['metadata']['like_count']);
    }

    public function test_normalize_falls_back_when_cover_and_share_link_missing(): void
    {
        $n = $this->provider()->normalizeMedia([
            'id' => '7100000000000000002',
            'create_time' => self::SAMPLE_CREATE_TIME,
            'title' => 'Bare video',
        ]);

        $this->assertSame('video', $n['post_type']);
        $this->assertSame('Bare video', $n['caption']);
        $this->assertNull($n['description']);
        $this->assertNull($n['thumbnail_url']);
        $this->assertNull($n['permalink']);

        // Items without an id are skipped by the orchestrator.
        $this->assertSame('', $this->provider()->normalizeMedia(['title' => 'x'])['platform_post_id']);
    }

    public function test_list_media_paginates_with_cursor(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'tt.local/v2/video/list*' => Http::sequence()
                ->push(['data' => ['videos' => [$this->video()], 'cursor' => '40', 'has_more' => true]])
                ->push(['data' => ['videos' => [$this->video(['id' => '7100000000000000002'])], 'cursor' => '80', 'has_more' => false]]),
        ]);

        $page1 = $this->provider()->listMedia($account, null, 10);
        $this->assertCount(1, $page1['items']);
        $this->assertTrue($page1['has_more']);
        $this->assertSame('40', $page1['next_cursor']);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/v2/video/list/')
            && $req->method() === 'POST'
            && $req['max_count'] === 10
            && ! array_key_exists('cursor', $req->data()));

        $page2 = $this->provider()->listMedia($account, '40', 10);
        $this->assertCount(1, $page2['items']);
        $this->assertFalse($page2['has_more']);
        $this->assertNull($page2['next_cursor']);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/v2/video/list/')
            && ($req->data()['cursor'] ?? null) === 40);
    }

    public function test_list_media_clamps_max_count_to_twenty(): void
    {
        $account = $this->makeAccount($this->tenantA);
        $empty = ['data' => ['videos' => [], 'has_more' => false, 'cursor' => '0']];

        Http::fake(['tt.local/v2/video/list*' => Http::sequence()->push($empty)->push($empty)]);

        $this->provider()->listMedia($account, null, 50);
        $this->provider()->listMedia($account, null, 3);

        // Display API hard cap: max_count never exceeds 20.
        Http::assertSent(fn ($req) => $req['max_count'] === 20);
        Http::assertSent(fn ($req) => $req['max_count'] === 3);
    }

    public function test_get_media_returns_single_video(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'tt.local/v2/video/query*' => Http::response([
                'data' => ['videos' => [$this->video()]],
            ]),
        ]);

        $raw = $this->provider()->getMedia($account, '7100000000000000001');

        $this->assertSame('7100000000000000001', $raw['id']);
        $this->assertSame('video', $this->provider()->normalizeMedia($raw)['post_type']);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/v2/video/query/')
            && $req->method() === 'POST'
            && $req['filters']['video_ids'] === ['7100000000000000001']);
    }

    public function test_sync_persists_videos_and_dedupes_on_rerun(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'tt.local/v2/video/list*' => Http::response([
                'data' => [
                    'videos' => [$this->video(), $this->video(['id' => '7100000000000000002', 'title' => 'Second'])],
                    'has_more' => false,
                    'cursor' => '0',
                ],
            ]),
        ]);

        $r1 = $this->svc()->syncAccount($this->tenantA, $account, 'manual');

        $this->assertSame('success', $r1['status']);
        $this->assertSame(2, $r1['found']);
        $this->assertSame(2, $r1['new']);
        $this->assertSame(0, $r1['existing']);

        $rows = SocialContent::where('tenant_id', $this->tenantA->id)->where('platform', 'tiktok')->get();
        $this->assertCount(2, $rows);

        $first = $rows->firstWhere('platform_post_id', '7100000000000000001');
        $this->assertNotNull($first);
        $this->assertSame('video', $first->post_type);
        $this->assertSame('https://www.tiktok.com/@tt_merchant/video/7100000000000000001', $first->permalink);
        $this->assertSame(SocialContent::STATUS_SYNCED, $first->sync_status);
        $this->assertNotNull($account->fresh()->last_synced_at);

        $this->assertSame(1, SocialSyncRun::where('tenant_id', $this->tenantA->id)
            ->where('platform', 'tiktok')
            ->where('status', SocialSyncRun::STATUS_SUCCESS)
            ->count());

        // Rerun: dedupe key (tenant, platform, platform_post_id) wins.
        $r2 = $this->svc()->syncAccount($this->tenantA, $account, 'manual');

        $this->assertSame('success', $r2['status']);
        $this->assertSame(0, $r2['new']);
        $this->assertSame(2, $r2['existing']);
        $this->assertSame(2, SocialContent::where('tenant_id', $this->tenantA->id)->where('platform', 'tiktok')->count());
    }

    public function test_sync_walks_cursor_pages_until_exhausted(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'tt.local/v2/video/list*' => Http::sequence()
                ->push(['data' => ['videos' => [$this->video()], 'cursor' => '25', 'has_more' => true]])
                ->push(['data' => ['videos' => [$this->video(['id' => '7100000000000000002'])], 'cursor' => '50', 'has_more' => false]]),
        ]);

        $r = $this->svc()->syncAccount($this->tenantA, $account, 'manual');

        $this->assertSame('success', $r['status']);
        $this->assertSame(2, $r['found']);
        $this->assertSame(2, $r['pages']);
        $this->assertSame(2, SocialContent::where('tenant_id', $this->tenantA->id)->count());
    }

    public function test_sync_incremental_since_stops_early(): void
    {
        $account = $this->makeAccount($this->tenantA);

        // Newest-first page: a June 2024 video and a January 2024 video.
        Http::fake([
            'tt.local/v2/video/list*' => Http::response([
                'data' => [
                    'videos' => [
                        $this->video(['id' => 'new-1', 'create_time' => 1717200000]),
                        $this->video(['id' => 'old-1', 'create_time' => 1704067200]),
                    ],
                    'has_more' => false,
                    'cursor' => '0',
                ],
            ]),
        ]);

        $r = $this->svc()->syncAccount($this->tenantA, $account, 'manual', '2024-05-15 00:00:00');

        $this->assertSame('success', $r['status']);
        $this->assertSame(1, $r['found']);
        $this->assertSame(1, $r['new']);
        $this->assertTrue(SocialContent::where('platform_post_id', 'new-1')->exists());
        $this->assertFalse(SocialContent::where('platform_post_id', 'old-1')->exists());
    }

    public function test_sync_rate_limit_records_error_run_and_stays_connected(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'tt.local/v2/video/list*' => Http::response([
                'error' => ['code' => 'rate_limit_exceeded', 'message' => 'Too many requests', 'log_id' => 'abc'],
            ], 429),
        ]);

        $r = $this->svc()->syncAccount($this->tenantA, $account, 'manual');

        $this->assertSame('error', $r['status']);
        $this->assertSame(1, SocialSyncRun::where('platform', 'tiktok')
            ->where('status', SocialSyncRun::STATUS_ERROR)
            ->count());

        $fresh = $account->fresh();
        $this->assertSame('1', (string) $fresh->is_connected);
        $this->assertArrayNotHasKey('needs_reconnect', (array) $fresh->account_information);
    }

    public function test_sync_auth_failure_flags_reconnect(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'tt.local/v2/video/list*' => Http::response([
                'error' => ['code' => 'access_token_invalid', 'message' => 'Access token invalid'],
            ], 401),
        ]);

        $r = $this->svc()->syncAccount($this->tenantA, $account, 'manual');

        $this->assertSame('error', $r['status']);

        $fresh = $account->fresh();
        $this->assertSame('0', (string) $fresh->is_connected);
        $this->assertTrue((bool) ($fresh->account_information->needs_reconnect ?? false));
        // Skipped run row (reconnect UX) — no retry spam.
        $this->assertSame(1, SocialSyncRun::where('platform', 'tiktok')
            ->where('status', SocialSyncRun::STATUS_SKIPPED)
            ->count());
    }

    public function test_sync_server_error_is_transient(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'tt.local/v2/video/list*' => Http::response([
                'error' => ['code' => 'internal_error', 'message' => 'boom'],
            ], 500),
        ]);

        $r = $this->svc()->syncAccount($this->tenantA, $account, 'manual');

        $this->assertSame('error', $r['status']);

        $fresh = $account->fresh();
        $this->assertSame('1', (string) $fresh->is_connected);
        $this->assertArrayNotHasKey('needs_reconnect', (array) $fresh->account_information);
    }

    public function test_sync_missing_token_maps_to_reconnect(): void
    {
        $account = $this->makeAccount($this->tenantA, ['token' => '', 'refresh_token' => '']);

        Http::fake(['*' => Http::response('', 503)]);

        $r = $this->svc()->syncAccount($this->tenantA, $account, 'manual');

        $this->assertSame('error', $r['status']);
        $this->assertSame(0, $r['found']);

        $fresh = $account->fresh();
        $this->assertSame('0', (string) $fresh->is_connected);
        $this->assertTrue((bool) ($fresh->account_information->needs_reconnect ?? false));
    }

    public function test_sync_rejects_cross_tenant_account(): void
    {
        $account = $this->makeAccount($this->tenantA);

        $r = $this->svc()->syncAccount($this->tenantB, $account, 'manual');

        $this->assertSame('error', $r['status']);
        $this->assertSame(0, $r['found']);
        $this->assertSame(1, SocialSyncRun::where('tenant_id', $this->tenantB->id)
            ->where('status', SocialSyncRun::STATUS_SKIPPED)
            ->count());
    }

    public function test_same_post_id_isolated_between_tenants(): void
    {
        $accountA = $this->makeAccount($this->tenantA);
        $accountB = $this->makeAccount($this->tenantB);

        Http::fake([
            'tt.local/v2/video/list*' => Http::response([
                'data' => ['videos' => [$this->video()], 'has_more' => false, 'cursor' => '0'],
            ]),
        ]);

        $rA = $this->svc()->syncAccount($this->tenantA, $accountA, 'manual');
        $rB = $this->svc()->syncAccount($this->tenantB, $accountB, 'manual');

        $this->assertSame(1, $rA['new']);
        $this->assertSame(1, $rB['new']);
        // Same platform_post_id, isolated per tenant.
        $this->assertSame(2, SocialContent::where('platform_post_id', '7100000000000000001')->count());
        $this->assertSame(1, SocialContent::where('tenant_id', $this->tenantA->id)
            ->where('platform_post_id', '7100000000000000001')->count());
        $this->assertSame(1, SocialContent::where('tenant_id', $this->tenantB->id)
            ->where('platform_post_id', '7100000000000000001')->count());
    }

    public function test_registry_resolves_tiktok(): void
    {
        $registry = app(SocialProviderRegistry::class);

        $this->assertTrue($registry->has('tiktok'));
        $this->assertTrue($registry->has('instagram'));
        $this->assertTrue($registry->has('facebook'));

        $provider = $registry->get('tiktok');
        $this->assertInstanceOf(TikTokSocialProvider::class, $provider);
        $this->assertInstanceOf(SocialMediaProviderInterface::class, $provider);
        $this->assertSame('tiktok', $provider->slug());
    }

    public function test_refresh_token_exchanges_via_vault(): void
    {
        $account = $this->makeAccount($this->tenantA, [
            'access_token_expire_at' => now()->addHour(), // inside the 24h refresh window
        ]);

        Http::fake([
            'open.tiktokapis.com*' => Http::response([
                'access_token' => 'tt-access-rotated',
                'expires_in' => 86400,
                'open_id' => 'ou_test_123',
                'refresh_expires_in' => 31536000,
                'refresh_token' => 'tt-refresh-rotated',
                'scope' => 'user.info.basic user.info.profile video.list',
                'token_type' => 'bearer',
            ]),
        ]);

        $fresh = $this->provider()->refreshToken($account);

        $this->assertSame('tt-access-rotated', $fresh->token);
        $this->assertSame('tt-refresh-rotated', $fresh->refresh_token);
        $this->assertTrue($fresh->access_token_expire_at->between(now()->addSeconds(86000), now()->addSeconds(87000)));
        $this->assertTrue($fresh->refresh_token_expire_at->between(now()->addSeconds(31535000), now()->addSeconds(31537000)));
        $this->assertSame('1', (string) $fresh->is_connected);

        Http::assertSent(function ($req) {
            return str_contains($req->url(), '/v2/oauth/token/')
                && $req['grant_type'] === 'refresh_token'
                && $req['refresh_token'] === 'tt-refresh'
                && $req['client_key'] === 'tt-test-key'
                && $req['client_secret'] === 'tt-test-secret';
        });
    }

    public function test_disconnect_revokes_and_marks_local(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake(['tt.local/v2/oauth/revoke*' => Http::response([])]);

        $this->provider()->disconnect($account);

        $this->assertSame('0', (string) $account->fresh()->is_connected);

        Http::assertSent(function ($req) {
            return str_contains($req->url(), '/v2/oauth/revoke/')
                && $req->method() === 'POST'
                && $req['token'] === 'tt-access'
                && $req['client_key'] === 'tt-test-key';
        });
    }

    public function test_disconnect_without_token_still_marks_local(): void
    {
        $account = $this->makeAccount($this->tenantA, ['token' => '']);

        Http::fake(['*' => Http::response('', 503)]);

        $this->provider()->disconnect($account);

        $this->assertSame('0', (string) $account->fresh()->is_connected);
        Http::assertNothingSent();
    }

    public function test_state_store_is_namespaced_from_other_platforms(): void
    {
        TikTokOAuthStateStore::put('shared-nonce', $this->userA->id, $this->tenantA->id, $this->platform->id);
        FacebookOAuthStateStore::put('shared-nonce', $this->userB->id, $this->tenantB->id, $this->platform->id);

        $tt = TikTokOAuthStateStore::pull('shared-nonce');
        $fb = FacebookOAuthStateStore::pull('shared-nonce');

        $this->assertNotNull($tt);
        $this->assertNotNull($fb);
        $this->assertSame((int) $this->userA->id, $tt['user_id']);
        $this->assertSame((int) $this->userB->id, $fb['user_id']);
    }

    public function test_supports_webhooks_is_false(): void
    {
        $this->assertInstanceOf(SocialMediaProviderInterface::class, $this->provider());
        $this->assertFalse($this->provider()->supportsWebhooks());
    }

    public function test_tiktok_routes_are_registered(): void
    {
        $this->assertTrue(Route::has('user.social.tiktok.connect.page'));
        $this->assertTrue(Route::has('user.social.tiktok.connect'));
        $this->assertTrue(Route::has('user.social.tiktok.callback'));
        $this->assertTrue(Route::has('user.social.tiktok.sync'));
        $this->assertTrue(Route::has('user.social.tiktok.disconnect'));
    }
}
