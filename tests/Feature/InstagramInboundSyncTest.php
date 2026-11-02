<?php

namespace Tests\Feature;

use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Models\SocialContent;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SocialSync\Contracts\ProviderException;
use App\Services\SocialSync\InstagramOAuthStateStore;
use App\Services\SocialSync\InstagramSyncService;
use App\Services\SocialSync\Providers\InstagramSocialProvider;
use App\Services\SocialSync\SocialProviderRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// P1: fixtures
class InstagramInboundSyncTest extends TestCase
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

        $this->tenantA = Tenant::create(['company_name' => 'IG A', 'subdomain' => 'ig-a', 'domain' => 'ig-a.example.com']);
        $this->tenantB = Tenant::create(['company_name' => 'IG B', 'subdomain' => 'ig-b', 'domain' => 'ig-b.example.com']);

        $this->userA = User::create(['tenant_id' => $this->tenantA->id, 'name' => 'User A', 'email' => 'ig-a@example.com', 'password' => bcrypt('password')]);
        $this->userB = User::create(['tenant_id' => $this->tenantB->id, 'name' => 'User B', 'email' => 'ig-b@example.com', 'password' => bcrypt('password')]);

        $this->platform = MediaPlatform::create([
            'name' => 'Instagram',
            'slug' => 'instagram',
            'configuration' => [
                'client_id' => 'test-client',
                'client_secret' => 'test-secret',
                'graph_api_url' => 'https://graph.local',
                'app_version' => 'v21.0',
            ],
            'status' => '1',
            'is_integrated' => '1',
        ]);
    }

    private function provider(): InstagramSocialProvider
    {
        return app(InstagramSocialProvider::class);
    }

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
            'name' => 'ig-acct',
            'account_id' => '17841400008460056',
            'account_information' => ['username' => 'shop'],
            'status' => '1',
            'is_connected' => '1',
            'is_official' => '1',
            'account_type' => '0',
            'token' => 'long_lived_token',
            'access_token_expire_at' => now()->addDays(50),
            'refresh_token' => 'long_lived_token',
            'refresh_token_expire_at' => now()->addDays(50),
        ], $overrides));
    }
// P2: oauth tests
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
            $this->provider()->callback($this->platform, $this->userA, ['code' => 'abc', 'state' => 'bogus']);
            $this->fail('Expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertTrue($e->isAuth());
        }
    }

    public function test_callback_state_bound_to_calling_user(): void
    {
        InstagramOAuthStateStore::put('state-other', $this->userB->id, $this->tenantB->id, $this->platform->id);

        try {
            $this->provider()->callback($this->platform, $this->userA, ['code' => 'x', 'state' => 'state-other']);
            $this->fail('Expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertTrue($e->isAuth());
        }
    }

    public function test_callback_full_flow_persists_encrypted_account(): void
    {
        InstagramOAuthStateStore::put('state-ok', $this->userA->id, $this->tenantA->id, $this->platform->id);

        Http::fake([
            'graph.local*' => Http::sequence()
                ->push(['access_token' => 'short_tok', 'expires_in' => 3600])
                ->push(['access_token' => 'long_tok', 'expires_in' => 5184000])
                ->push(['data' => [['id' => '111', 'name' => 'Page', 'instagram_business_account' => ['id' => '178414999', 'username' => 'shop', 'name' => 'Shop']]]]),
        ]);

        $account = $this->provider()->callback($this->platform, $this->userA, ['code' => 'authcode', 'state' => 'state-ok']);

        $this->assertSame('178414999', $account->account_id);
        $this->assertSame($this->tenantA->id, (int) $account->tenant_id);

        $raw = \DB::table('social_accounts')->where('id', $account->id)->value('token');
        $this->assertNotSame('long_tok', $raw);
        $this->assertSame('long_tok', $account->fresh()->token);
        $this->assertNull(InstagramOAuthStateStore::pull('state-ok'));
    }
// P3: normalize tests
    public function test_normalize_all_media_types(): void
    {
        $p = $this->provider();

        $img = $p->normalizeMedia(['id' => '1', 'media_type' => 'IMAGE', 'caption' => 'Hi', 'media_url' => 'http://img', 'permalink' => 'https://www.instagram.com/p/1/', 'timestamp' => '2024-01-02T03:04:05+0000']);
        $this->assertSame('image', $img['post_type']);

        $reel = $p->normalizeMedia(['id' => '2', 'media_type' => 'VIDEO', 'permalink' => 'https://www.instagram.com/reel/2/', 'thumbnail_url' => 'http://t']);
        $this->assertSame('reel', $reel['post_type']);

        $video = $p->normalizeMedia(['id' => '3', 'media_type' => 'VIDEO', 'media_url' => 'http://v.mp4', 'permalink' => 'https://www.instagram.com/p/3/']);
        $this->assertSame('video', $video['post_type']);

        $carousel = $p->normalizeMedia([
            'id' => '4', 'media_type' => 'CAROUSEL_ALBUM', 'caption' => 'Set',
            'permalink' => 'https://www.instagram.com/p/4/',
            'children' => ['data' => [
                ['id' => '4a', 'media_type' => 'IMAGE', 'media_url' => 'http://a'],
                ['id' => '4b', 'media_type' => 'IMAGE', 'media_url' => 'http://b'],
            ]],
        ]);
        $this->assertSame('carousel', $carousel['post_type']);
        $this->assertCount(2, $carousel['metadata']['children']);
    }
// P4: sync tests
    private function mediaItem(string $id, string $type = 'IMAGE', string $ts = '2024-05-01T10:00:00+0000'): array
    {
        return ['id' => $id, 'media_type' => $type, 'caption' => "Cap {$id}", 'media_url' => "http://cdn/{$id}", 'permalink' => "https://www.instagram.com/p/{$id}/", 'timestamp' => $ts, 'like_count' => 5, 'comments_count' => 1];
    }

    public function test_sync_persists_media_and_dedupes_on_rerun(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'graph.local*' => Http::response(['data' => [$this->mediaItem('m1'), $this->mediaItem('m2')], 'paging' => []], 200),
        ]);

        $r1 = $this->svc()->syncAccount($this->tenantA, $account, 'manual');
        $this->assertSame('success', $r1['status']);
        $this->assertSame(2, $r1['new']);

        $this->assertSame(2, SocialContent::forTenant($this->tenantA->id)->count());

        $r2 = $this->svc()->syncAccount($this->tenantA, $account, 'manual');
        $this->assertSame(0, $r2['new']);
        $this->assertSame(2, $r2['existing']);
        $this->assertSame(2, SocialContent::forTenant($this->tenantA->id)->count());
    }

    public function test_sync_pagination_walks_cursors(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'pagewalk.local*' => Http::sequence()
                ->push(['data' => [$this->mediaItem('p1')], 'paging' => ['next' => 'https://pagewalk.local/n2']])
                ->push(['data' => [$this->mediaItem('p2')], 'paging' => []]),
        ]);

        // Point the platform base at the fake host for this test.
        $this->platform->configuration = array_merge((array) $this->platform->configuration, ['graph_api_url' => 'https://pagewalk.local']);
        $this->platform->save();

        $r = $this->svc()->syncAccount($this->tenantA, $account->fresh('platform'), 'manual');
        $this->assertSame(2, $r['found']);
        $this->assertSame(2, $r['pages']);
    }

    public function test_sync_incremental_since_stops_early(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'graph.local*' => Http::response(['data' => [
                $this->mediaItem('new1', 'IMAGE', '2024-06-01T10:00:00+0000'),
                $this->mediaItem('old1', 'IMAGE', '2024-01-01T10:00:00+0000'),
            ], 'paging' => []], 200),
        ]);

        $r = $this->svc()->syncAccount($this->tenantA, $account, 'manual', '2024-05-15 00:00:00');
        $this->assertSame(1, $r['found']);
        $this->assertSame(1, $r['new']);
        $this->assertTrue(SocialContent::forTenant($this->tenantA->id)->where('platform_post_id', 'new1')->exists());
        $this->assertFalse(SocialContent::forTenant($this->tenantA->id)->where('platform_post_id', 'old1')->exists());
    }
// P5: error + isolation tests
    public function test_sync_rate_limit_records_error_run(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'graph.local*' => Http::response(['error' => ['message' => 'Application request limit reached', 'code' => 4]], 429),
        ]);

        $r = $this->svc()->syncAccount($this->tenantA, $account, 'hourly');
        $this->assertSame('error', $r['status']);
        $this->assertSame(0, SocialContent::forTenant($this->tenantA->id)->count());

        $run = \App\Models\SocialSyncRun::forTenant($this->tenantA->id)->first();
        $this->assertNotNull($run);
        $this->assertSame('error', $run->status);
    }

    public function test_sync_auth_failure_flags_reconnect(): void
    {
        $account = $this->makeAccount($this->tenantA);

        Http::fake([
            'graph.local*' => Http::response(['error' => ['message' => 'Invalid OAuth access token.', 'code' => 190]], 400),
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
        $accountB = $this->makeAccount($this->tenantB, ['account_id' => '17841400008460057']);

        Http::fake([
            'graph.local*' => Http::response(['data' => [$this->mediaItem('shared1')], 'paging' => []], 200),
        ]);

        $this->svc()->syncAccount($this->tenantA, $accountA, 'manual');
        $this->svc()->syncAccount($this->tenantB, $accountB, 'manual');

        $this->assertSame(1, SocialContent::forTenant($this->tenantA->id)->count());
        $this->assertSame(1, SocialContent::forTenant($this->tenantB->id)->count());
    }

    public function test_registry_resolves_instagram(): void
    {
        $registry = app(SocialProviderRegistry::class);
        $this->assertTrue($registry->has('instagram'));
        $this->assertInstanceOf(InstagramSocialProvider::class, $registry->get('instagram'));
        $this->assertContains('instagram', $registry->slugs());
    }

    public function test_provider_error_taxonomy(): void
    {
        $rate = new ProviderException('x', ProviderException::RATE_LIMIT);
        $this->assertTrue($rate->isRateLimit());
        $this->assertFalse($rate->isAuth());

        $auth = new ProviderException('y', ProviderException::AUTH);
        $this->assertTrue($auth->isAuth());
    }
}





