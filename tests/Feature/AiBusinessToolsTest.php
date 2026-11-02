<?php

namespace Tests\Feature;

use App\Jobs\AI\ProcessAiEvent;
use App\Models\BusinessProfile;
use App\Models\ConnectedWebsite;
use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Models\SocialContent;
use App\Models\Tenant;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Milestone 4 — business context + social read/sync tools (gaps B4/B6).
 *
 * Verifies: tenant isolation of every new read tool, credential
 * whitelisting on connected channels, honest empty contracts for
 * policies/FAQs, caption length-capping, ownership validation on sync,
 * and that sync only queues the EXISTING sync-worker event (never runs
 * platform APIs inline).
 */
class AiBusinessToolsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private MediaPlatform $platform;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'company_name' => 'Biz Store A',
            'subdomain' => 'biz-a-'.uniqid(),
            'domain' => 'biz-a-'.uniqid().'.example.com',
        ]);

        $this->tenantB = Tenant::create([
            'company_name' => 'Biz Store B',
            'subdomain' => 'biz-b-'.uniqid(),
            'domain' => 'biz-b-'.uniqid().'.example.com',
        ]);

        $this->platform = MediaPlatform::create([
            'name' => 'Instagram',
            'slug' => 'instagram',
            'status' => '1',
            'is_integrated' => '1',
        ]);
    }

    private function ctx(Tenant $tenant, string $worker = 'product-intelligence-worker'): ToolContext
    {
        return new ToolContext($tenant, $worker, null, 'm4-correlation');
    }

    private function makeAccount(Tenant $tenant, array $overrides = []): SocialAccount
    {
        return SocialAccount::create(array_merge([
            'platform_id' => $this->platform->id,
            'tenant_id' => $tenant->id,
            'name' => 'ig-acct',
            'account_id' => '99887766'.uniqid(),
            'status' => '1',
            'is_connected' => '1',
            'is_official' => '1',
            'account_type' => '0',
            'platform' => 'instagram',
            'token' => 'ig-test-token-'.uniqid(),
        ], $overrides));
    }

    private function makeContent(Tenant $tenant, string $caption, string $post): SocialContent
    {
        return SocialContent::create([
            'tenant_id' => $tenant->id,
            'platform' => 'instagram',
            'platform_post_id' => $post,
            'caption' => $caption,
            'sync_status' => 'synced',
            'conversion_status' => 'none',
        ]);
    }

    public function test_get_business_context_returns_profile_and_is_tenant_scoped(): void
    {
        BusinessProfile::create([
            'tenant_id' => $this->tenantA->id,
            'business_name' => 'Amber Tea Co',
            'business_type' => 'retail',
            'industry' => 'beverages',
            'brand_voice' => 'warm and inviting',
        ]);

        $registry = app(ToolRegistry::class);

        $a = $registry->execute($this->ctx($this->tenantA), 'get_business_context', []);
        $this->assertTrue($a['success']);
        $this->assertTrue($a['data']['configured']);
        $this->assertSame('Amber Tea Co', $a['data']['business_name']);
        $this->assertSame('warm and inviting', $a['data']['brand_voice']);

        // Tenant B has no profile — honest unconfigured state, never A's data.
        $b = $registry->execute($this->ctx($this->tenantB), 'get_business_context', []);
        $this->assertTrue($b['success']);
        $this->assertFalse($b['data']['configured']);
        $this->assertStringNotContainsString('Amber Tea', json_encode($b['data']));
    }

    public function test_get_connected_channels_never_exposes_credentials(): void
    {
        ConnectedWebsite::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Main Store',
            'connector_type' => 'woocommerce',
            'website_url' => 'https://shop-a.example.com',
            'status' => 'connected',
            'api_credentials' => ['consumer_key' => 'ck_secret', 'consumer_secret' => 'cs_secret'],
            'whatsapp_access_token' => 'wa-token-secret',
            'whatsapp_api_key' => 'wa-api-secret',
        ]);

        $registry = app(ToolRegistry::class);
        $result = $registry->execute($this->ctx($this->tenantA), 'get_connected_channels', []);

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['data']['count']);
        $this->assertSame('https://shop-a.example.com', $result['data']['channels'][0]['website_url']);

        $json = json_encode($result['data']);
        $this->assertStringNotContainsString('ck_secret', $json);
        $this->assertStringNotContainsString('cs_secret', $json);
        $this->assertStringNotContainsString('wa-token-secret', $json);
        $this->assertStringNotContainsString('consumer_key', $json);
        $this->assertArrayNotHasKey('api_credentials', $result['data']['channels'][0]);
    }

    public function test_get_connected_channels_is_tenant_scoped(): void
    {
        ConnectedWebsite::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'B Store',
            'connector_type' => 'shopify',
            'website_url' => 'https://shop-b.example.com',
            'status' => 'connected',
        ]);

        $result = app(ToolRegistry::class)->execute($this->ctx($this->tenantA), 'get_connected_channels', []);

        $this->assertTrue($result['success']);
        $this->assertSame(0, $result['data']['count']);
    }

    public function test_policies_and_faqs_return_honest_empty_contracts(): void
    {
        $registry = app(ToolRegistry::class);

        $policies = $registry->execute($this->ctx($this->tenantA), 'get_business_policies', []);
        $this->assertTrue($policies['success']);
        $this->assertFalse($policies['data']['configured']);
        $this->assertSame([], $policies['data']['policies']);

        $faqs = $registry->execute($this->ctx($this->tenantA), 'get_business_faqs', []);
        $this->assertTrue($faqs['success']);
        $this->assertFalse($faqs['data']['configured']);
        $this->assertSame([], $faqs['data']['faqs']);
    }

    public function test_get_imported_social_content_is_tenant_scoped_and_caps_captions(): void
    {
        $longCaption = str_repeat('BUY NOW ', 200); // 1600 chars of untrusted text
        $this->makeContent($this->tenantA, $longCaption, 'post-a1');
        $this->makeContent($this->tenantB, 'Tenant B secret caption', 'post-b1');

        $result = app(ToolRegistry::class)->execute(
            $this->ctx($this->tenantA, 'smo-worker'),
            'get_imported_social_content',
            ['limit' => 10]
        );

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['data']['count']);
        $this->assertStringNotContainsString('Tenant B secret caption', json_encode($result['data']));
        $this->assertLessThanOrEqual(503, strlen($result['data']['items'][0]['caption']));
    }

    public function test_imported_content_status_filter_is_enum_enforced(): void
    {
        $this->makeContent($this->tenantA, 'hello', 'post-a2');

        $result = app(ToolRegistry::class)->execute(
            $this->ctx($this->tenantA, 'smo-worker'),
            'get_imported_social_content',
            ['status' => 'not-a-status']
        );

        $this->assertFalse($result['success']);
        $this->assertSame('INVALID_INPUT', $result['error_code']);
    }

    public function test_sync_social_account_rejects_cross_tenant_account(): void
    {
        Queue::fake();
        $accountB = $this->makeAccount($this->tenantB);

        $result = app(ToolRegistry::class)->execute(
            $this->ctx($this->tenantA, 'smo-worker'),
            'sync_social_account',
            ['account_id' => $accountB->id]
        );

        $this->assertFalse($result['success']);
        $this->assertSame('SOCIAL_ACCOUNT_NOT_FOUND', $result['error_code']);
        Queue::assertNothingPushed();
    }

    public function test_sync_social_account_queues_existing_sync_worker(): void
    {
        Queue::fake();
        $account = $this->makeAccount($this->tenantA);

        $result = app(ToolRegistry::class)->execute(
            $this->ctx($this->tenantA, 'smo-worker'),
            'sync_social_account',
            ['account_id' => $account->id]
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['queued']);
        $this->assertSame('instagram', $result['data']['platform']);

        // Exactly one job, and it is the existing sync-worker wrapper —
        // never a bespoke sync implementation.
        Queue::assertPushed(ProcessAiEvent::class, 1);
    }

    public function test_sync_social_account_rejects_disconnected_account(): void
    {
        Queue::fake();
        $account = $this->makeAccount($this->tenantA, ['is_connected' => '0']);

        $result = app(ToolRegistry::class)->execute(
            $this->ctx($this->tenantA, 'smo-worker'),
            'sync_social_account',
            ['account_id' => $account->id]
        );

        $this->assertFalse($result['success']);
        $this->assertSame('SOCIAL_ACCOUNT_NOT_CONNECTED', $result['error_code']);
        Queue::assertNothingPushed();
    }

    public function test_sync_social_account_rejects_unsupported_platform(): void
    {
        Queue::fake();
        $account = $this->makeAccount($this->tenantA, ['platform' => 'snapchat']);

        $result = app(ToolRegistry::class)->execute(
            $this->ctx($this->tenantA, 'smo-worker'),
            'sync_social_account',
            ['account_id' => $account->id, 'platform' => 'snapchat']
        );

        $this->assertFalse($result['success']);
        $this->assertSame('UNSUPPORTED_PLATFORM', $result['error_code']);
        Queue::assertNothingPushed();
    }

    public function test_sync_social_media_queues_only_this_tenants_connected_accounts(): void
    {
        Queue::fake();
        $mine1 = $this->makeAccount($this->tenantA);
        $mine2 = $this->makeAccount($this->tenantA);
        $this->makeAccount($this->tenantB);                       // must NOT be queued
        $this->makeAccount($this->tenantA, ['is_connected' => '0']); // disconnected — not queued

        $result = app(ToolRegistry::class)->execute($this->ctx($this->tenantA, 'smo-worker'), 'sync_social_media', []);

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['data']['queued_count']);
        $this->assertEqualsCanonicalizing(
            [$mine1->id, $mine2->id],
            array_column($result['data']['queued'], 'account_id')
        );
        Queue::assertPushed(ProcessAiEvent::class, 2);
    }

    public function test_new_tools_respect_worker_permission_filtering(): void
    {
        $registry = app(ToolRegistry::class);

        // referral-worker holds only SEND_WHATSAPP — no read access at all.
        $names = array_column($registry->schemasForWorker('referral-worker'), 'name');

        $this->assertNotContains('get_business_context', $names);
        $this->assertNotContains('get_connected_channels', $names);
        $this->assertNotContains('get_imported_social_content', $names);
        $this->assertNotContains('sync_social_account', $names);
        $this->assertContains('send_whatsapp_message', $names);

        // product-intelligence-worker holds READ_PRODUCT but not READ_SOCIAL.
        $productNames = array_column($registry->schemasForWorker('product-intelligence-worker'), 'name');
        $this->assertContains('get_business_context', $productNames);
        $this->assertNotContains('sync_social_account', $productNames);

        // smo-worker holds READ_SOCIAL.
        $smoNames = array_column($registry->schemasForWorker('smo-worker'), 'name');
        $this->assertContains('get_imported_social_content', $smoNames);
        $this->assertContains('sync_social_media', $smoNames);
    }
}