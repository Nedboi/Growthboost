<?php

namespace Tests\Feature;

use App\Models\ProductDraft;
use App\Models\SocialAccount;
use App\Models\SocialContent;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Multi-tenant security (section 24):
 * Tenant A must NEVER see Tenant B's social posts, accounts, drafts,
 * products or tokens through the API.
 */
class SocialImportTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;
    private Tenant $tenantB;
    private User $userA;
    private User $userB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'company_name' => 'Iso A',
            'subdomain' => 'iso-a',
            'domain' => 'iso-a.example.com',
        ]);

        $this->tenantB = Tenant::create([
            'company_name' => 'Iso B',
            'subdomain' => 'iso-b',
            'domain' => 'iso-b.example.com',
        ]);

        $this->userA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'User A',
            'email' => 'iso-a@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->userB = User::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'User B',
            'email' => 'iso-b@example.com',
            'password' => bcrypt('password'),
        ]);
    }

    private function contentFor(Tenant $tenant): SocialContent
    {
        return SocialContent::create([
            'tenant_id' => $tenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_' . uniqid(),
            'caption' => "Post of {$tenant->company_name}",
            'sync_status' => SocialContent::STATUS_SYNCED,
        ]);
    }

    public function test_library_only_returns_own_tenant_posts(): void
    {
        $contentA = $this->contentFor($this->tenantA);
        $contentB = $this->contentFor($this->tenantB);

        $response = $this->actingAs($this->userA, 'sanctum')
            ->getJson('/api/social-content');

        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id');

        $this->assertContains($contentA->id, $ids);
        $this->assertNotContains($contentB->id, $ids);
    }

    public function test_cannot_read_other_tenants_post(): void
    {
        $contentB = $this->contentFor($this->tenantB);

        $this->actingAs($this->userA, 'sanctum')
            ->getJson("/api/social-content/{$contentB->id}")
            ->assertNotFound();
    }

    public function test_cannot_convert_other_tenants_post(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        $contentB = $this->contentFor($this->tenantB);

        $this->actingAs($this->userA, 'sanctum')
            ->postJson("/api/social-content/{$contentB->id}/convert-to-draft")
            ->assertNotFound();

        // No import record was created for tenant A.
        $this->assertEquals(0, \App\Models\SocialProductImport::where('tenant_id', $this->tenantA->id)->count());
    }

    public function test_drafts_are_tenant_scoped(): void
    {
        ProductDraft::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Draft A',
            'description' => 'd',
            'category' => 'c',
            'price' => 10,
            'status' => ProductDraft::STATUS_DRAFT,
        ]);

        ProductDraft::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'Draft B',
            'description' => 'd',
            'category' => 'c',
            'price' => 10,
            'status' => ProductDraft::STATUS_DRAFT,
        ]);

        $response = $this->actingAs($this->userA, 'sanctum')
            ->getJson('/api/product-drafts');

        $response->assertOk();
        $names = collect($response->json('data'))->pluck('name');

        $this->assertContains('Draft A', $names);
        $this->assertNotContains('Draft B', $names);
    }

    public function test_cannot_update_other_tenants_draft(): void
    {
        $draftB = ProductDraft::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'Foreign Draft',
            'description' => 'd',
            'category' => 'c',
            'price' => 10,
            'status' => ProductDraft::STATUS_DRAFT,
        ]);

        $this->actingAs($this->userA, 'sanctum')
            ->putJson("/api/product-drafts/{$draftB->id}", ['name' => 'Hacked'])
            ->assertNotFound();

        $this->assertEquals('Foreign Draft', $draftB->fresh()->name);
    }

    public function test_cannot_publish_other_tenants_draft(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        $draftB = ProductDraft::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'Foreign Draft',
            'description' => 'd',
            'category' => 'c',
            'price' => 10,
            'status' => ProductDraft::STATUS_APPROVED,
        ]);

        $this->actingAs($this->userA, 'sanctum')
            ->postJson("/api/product-drafts/{$draftB->id}/publish")
            ->assertNotFound();

        \Illuminate\Support\Facades\Queue::assertNothingPushed();
    }

    public function test_sync_rejects_account_of_other_tenant(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        $accountB = SocialAccount::create([
            'tenant_id' => $this->tenantB->id,
            'platform_id' => 1,
            'account_type' => '0', // Profile (enum stored as string)
            'account_id' => 'acc-b-' . uniqid(),
            'token' => 'secret-token-b',
            'is_connected' => 1,
        ]);

        $this->actingAs($this->userA, 'sanctum')
            ->postJson('/api/social-content/sync', [
                'platform' => 'instagram',
                'account_id' => $accountB->id,
            ])
            ->assertNotFound();

        \Illuminate\Support\Facades\Queue::assertNothingPushed();
    }

    public function test_tokens_are_never_exposed_in_api_responses(): void
    {
        SocialAccount::create([
            'tenant_id' => $this->tenantA->id,
            'platform_id' => 1,
            'account_type' => '0', // Profile (enum stored as string)
            'account_id' => 'acc-a-' . uniqid(),
            'token' => 'super-secret-token-value',
            'is_connected' => 1,
        ]);

        $response = $this->actingAs($this->userA, 'sanctum')
            ->getJson('/api/social-content/connected-accounts');

        $response->assertOk();

        $this->assertStringNotContainsString(
            'super-secret-token-value',
            $response->getContent()
        );
    }

    public function test_analytics_are_tenant_scoped(): void
    {
        \App\Models\SocialProductImport::create([
            'tenant_id' => $this->tenantB->id,
            'status' => \App\Models\SocialProductImport::STATUS_PUBLISHED,
        ]);

        $response = $this->actingAs($this->userA, 'sanctum')
            ->getJson('/api/social-content/analytics');

        $response->assertOk();

        // Tenant A sees zero published imports (Tenant B's record is invisible).
        $this->assertEquals(0, $response->json('data.published'));
    }
}