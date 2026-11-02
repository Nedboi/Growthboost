<?php

namespace Tests\Feature;

use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Models\Tenant;
use App\Services\SocialSync\Exceptions\TokenRefreshException;
use App\Services\SocialSync\TikTokPkceStore;
use App\Services\SocialSync\TokenVault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// P1
class TokenVaultTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private MediaPlatform $platform;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'company_name' => 'Vault T',
            'subdomain' => 'vault-t',
            'domain' => 'vault-t.example.com',
        ]);

        $this->platform = MediaPlatform::create([
            'name' => 'TikTok',
            'slug' => 'tiktok',
            'configuration' => ['client_key' => 'k', 'client_secret' => 's'],
            'status' => '1',
            'is_integrated' => '1',
        ]);
    }

    private function makeAccount(array $overrides = []): SocialAccount
    {
        return SocialAccount::create(array_merge([
            'platform_id' => $this->platform->id,
            'tenant_id' => $this->tenant->id,
            'name' => 'vault-acct',
            'account_id' => 'open_id_123',
            'account_information' => ['name' => 'vault-acct'],
            'status' => '1',
            'is_connected' => '1',
            'is_official' => '1',
            'account_type' => '0',
            'token' => 'access_abc',
            'access_token_expire_at' => now()->addDays(5),
            'refresh_token' => 'refresh_xyz',
            'refresh_token_expire_at' => now()->addYear(),
        ], $overrides));
    }

    public function test_valid_token_returns_current_token_when_fresh(): void
    {
        $account = $this->makeAccount();
        $vault = app(TokenVault::class);

        $this->assertFalse($vault->shouldRefresh($account));
        $this->assertSame('access_abc', $vault->validToken($account));
    }

    public function test_valid_token_throws_reconnect_when_no_token(): void
    {
        $account = $this->makeAccount();
        // Unsaved null: stale local test schema has token NOT NULL;
        // production schema is nullable. Guard triggers before any HTTP.
        $account->token = null;

        try {
            app(TokenVault::class)->validToken($account);
            $this->fail('Expected TokenRefreshException');
        } catch (TokenRefreshException $e) {
            $this->assertTrue($e->needsReconnect());
        }
    }

    public function test_should_refresh_inside_window_and_when_expired(): void
    {
        $vault = app(TokenVault::class);

        $near = $this->makeAccount(['access_token_expire_at' => now()->addHours(5)]);
        $this->assertTrue($vault->shouldRefresh($near));

        $expired = $this->makeAccount(['access_token_expire_at' => now()->subHour()]);
        $this->assertTrue($vault->shouldRefresh($expired));

        $legacy = $this->makeAccount(['access_token_expire_at' => null]);
        $this->assertFalse($vault->shouldRefresh($legacy));
    }
// P2
    public function test_needs_refresh_does_not_mutate_model_timestamp(): void
    {
        $account = $this->makeAccount(['access_token_expire_at' => now()->addHours(5)]);
        $before = $account->access_token_expire_at->copy();

        $account->needsRefresh();
        $account->needsRefresh();

        $this->assertTrue($account->access_token_expire_at->equalTo($before));
    }

    public function test_tiktok_without_refresh_token_needs_reconnect(): void
    {
        // refresh_token is nullable in the schema — persist the NULL so the
        // TikTok-specific guard in TokenVault::performRefresh() fires on the
        // row reload inside refresh() (an unsaved null would not apply).
        $account = $this->makeAccount([
            'access_token_expire_at' => now()->subHour(),
            'refresh_token' => null,
        ]);

        try {
            app(TokenVault::class)->refresh($account);
            $this->fail('Expected TokenRefreshException');
        } catch (TokenRefreshException $e) {
            $this->assertTrue($e->needsReconnect());
        }
    }

    public function test_mark_needs_reconnect_flags_account(): void
    {
        $account = $this->makeAccount();
        $vault = app(TokenVault::class);

        $this->assertFalse($vault->markedNeedsReconnect($account));

        $vault->markNeedsReconnect($account, 'revoked by user');

        $fresh = $account->fresh();
        $this->assertTrue($vault->markedNeedsReconnect($fresh));
        $this->assertSame('0', (string) $fresh->is_connected);
        $info = (array) $fresh->account_information;
        $this->assertArrayNotHasKey('token', $info);
        $this->assertArrayNotHasKey('refresh_token', $info);
    }

    public function test_pkce_store_roundtrip_and_pull_once(): void
    {
        TikTokPkceStore::put('state123', 'verifier-abc');

        $this->assertSame('verifier-abc', TikTokPkceStore::peek('state123'));
        $this->assertSame('verifier-abc', TikTokPkceStore::pull('state123'));
        $this->assertNull(TikTokPkceStore::pull('state123'));
    }

    public function test_error_classifier_meta_190_and_tiktok_grant(): void
    {
        $vault = new class extends TokenVault {
            public function classify(string $slug, array $payload): bool
            {
                return $this->isNeedsReconnectError($slug, $payload);
            }
        };

        $this->assertTrue($vault->classify('facebook', [
            'error' => ['message' => 'Invalid OAuth access token.', 'code' => 190, 'error_subcode' => 463],
        ]));
        $this->assertFalse($vault->classify('facebook', [
            'error' => ['message' => 'Application request limit reached', 'code' => 4],
        ]));
        $this->assertTrue($vault->classify('tiktok', [
            'error' => ['code' => 'invalid_grant', 'message' => 'refresh token expired'],
        ]));
        $this->assertFalse($vault->classify('tiktok', [
            'error' => ['code' => 'rate_limit_exceeded', 'message' => 'try again'],
        ]));
    }
}


