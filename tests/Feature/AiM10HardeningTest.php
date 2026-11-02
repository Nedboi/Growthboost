<?php

namespace Tests\Feature;

use App\Models\AI\AiToolExecution;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolExecutionAuditService;
use App\Services\AI\Tools\ToolExecutionLogger;
use App\Services\AI\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Milestone 10 — observability, hardening, regression.
 * Redaction on audit reads; approval deny/approve with once-only atomic
 * resolution; retry/replay through the full ToolRegistry gate; tenant
 * isolation; HTTP surface for inspection + controls. (A4 governance
 * time-dependence is covered in AiWorkforceOrchestrationTest.)
 */
class AiM10HardeningTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;
    private Tenant $tenantB;
    private User $merchantA;
    private User $merchantB;
    private ToolExecutionAuditService $audit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'company_name' => 'Luxe Boutique',
            'subdomain' => 'luxe-'.uniqid(),
            'domain' => 'luxe-'.uniqid().'.example.com',
        ]);
        $this->tenantB = Tenant::create([
            'company_name' => 'Other Store',
            'subdomain' => 'other-'.uniqid(),
            'domain' => 'other-'.uniqid().'.example.com',
        ]);

        $this->merchantA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Merchant A',
            'email' => 'merchant-a-'.uniqid().'@example.com',
            'phone' => '+23480'.random_int(10000000, 99999999),
            'password' => bcrypt('secret'),
        ]);
        $this->merchantB = User::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'Merchant B',
            'email' => 'merchant-b-'.uniqid().'@example.com',
            'phone' => '+23481'.random_int(10000000, 99999999),
            'password' => bcrypt('secret'),
        ]);

        $this->audit = app(ToolExecutionAuditService::class);
    }

    private function context(Tenant $tenant, string $worker = 'whatsapp-commerce-worker', ?int $userId = null): ToolContext
    {
        return new ToolContext($tenant, $worker, $userId, 'corr-'.uniqid());
    }

    private function makeProduct(Tenant $tenant): Product
    {
        return Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Pink Satin Dress',
            'slug' => 'pink-satin-dress-'.uniqid(),
            'price' => 24000,
            'regular_price' => 32000,
            'stock' => 10,
            'in_stock' => true,
            'status' => 'active',
            'category' => 'dresses',
        ]);
    }

    // ------------------------------------------------------------------
    // Redaction
    // ------------------------------------------------------------------

    public function test_audit_reads_redact_poisoned_argument_rows(): void
    {
        // Historic/poisoned row whose arguments_reference holds secrets —
        // reads must scrub them regardless of write-time whitelisting.
        $row = AiToolExecution::create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->merchantA->id,
            'worker' => 'whatsapp-commerce-worker',
            'tool_name' => 'search_products',
            'arguments_hash' => str_repeat('a', 64),
            'arguments_reference' => [
                'product_id' => 5,
                'api_token' => 'sk-live-ABCDEFGHIJK',
                'password' => 'hunter2secret',
                'query' => 'Bearer abcdefghijklmnop',
                'note' => 'jwt eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.payloadsig123456',
            ],
            'execution_status' => 'success',
            'duration_ms' => 12,
        ]);

        $presented = $this->audit->present($row);
        $json = json_encode($presented);

        $this->assertStringNotContainsString('sk-live-ABCDEFGHIJK', $json);
        $this->assertStringNotContainsString('hunter2secret', $json);
        $this->assertStringNotContainsString('abcdefghijklmnop', $json);
        $this->assertStringNotContainsString('eyJhbGciOiJIUzI1NiIs', $json);
        $this->assertStringContainsString('[redacted]', $json);
        // Non-secret whitelisted keys survive intact.
        $this->assertEquals(5, $presented['arguments']['product_id']);

        // The paginated list path redacts identically.
        $pageJson = json_encode($this->audit->list($this->tenantA)->items());
        $this->assertStringNotContainsString('sk-live-ABCDEFGHIJK', $pageJson);
        $this->assertStringNotContainsString('hunter2secret', $pageJson);
    }

    // ------------------------------------------------------------------
    // Approvals — deny / once-only resolution
    // ------------------------------------------------------------------

    public function test_deny_blocks_execution_and_resolves_exactly_once(): void
    {
        $logger = app(ToolExecutionLogger::class);
        $ctx = $this->context($this->tenantA, 'whatsapp-commerce-worker', $this->merchantA->id);

        $approvalId = $logger->recordApprovalPending(
            $ctx,
            'confirm_checkout',
            ['checkout_id' => 123, 'customer_confirmed' => true]
        );

        $pending = AiToolExecution::where('tenant_id', $this->tenantA->id)
            ->where('execution_status', AiToolExecution::STATUS_APPROVAL_PENDING)
            ->first();
        $this->assertNotNull($pending);
        $this->assertEquals($approvalId, (string) $pending->approval_id);

        // Appears in the merchant action queue — not in the other tenant's.
        $this->assertCount(1, $this->audit->approvals($this->tenantA));
        $this->assertCount(0, $this->audit->approvals($this->tenantB));

        $rowsBefore = AiToolExecution::count();

        $denied = $this->audit->deny($this->tenantA, $pending, $this->merchantA);
        $this->assertTrue($denied['ok']);

        $pending->refresh();
        $this->assertEquals(AiToolExecution::RESOLUTION_DENIED, $pending->resolution);
        $this->assertEquals($this->merchantA->id, $pending->resolved_by);
        $this->assertNotNull($pending->resolved_at);

        // Denied approval leaves the queue; NO execution row was created.
        $this->assertCount(0, $this->audit->approvals($this->tenantA));
        $this->assertEquals($rowsBefore, AiToolExecution::count());

        // Approve-after-deny refused atomically — still no execution.
        $again = $this->audit->approve($this->tenantA, $pending, $this->merchantA);
        $this->assertFalse($again['ok']);
        $this->assertEquals('already_resolved', $again['error']);
        $this->assertEquals($rowsBefore, AiToolExecution::count());
    }

    // ------------------------------------------------------------------
    // Approve — executes exactly once under re-run gates
    // ------------------------------------------------------------------

    public function test_approve_executes_handler_once_and_links_replay_row(): void
    {
        $this->makeProduct($this->tenantA);

        $logger = app(ToolExecutionLogger::class);
        $ctx = $this->context($this->tenantA, 'whatsapp-commerce-worker', $this->merchantA->id);
        $logger->recordApprovalPending($ctx, 'search_products', ['query' => 'dress']);

        $pending = AiToolExecution::where('tenant_id', $this->tenantA->id)
            ->where('execution_status', AiToolExecution::STATUS_APPROVAL_PENDING)
            ->first();

        $outcome = $this->audit->approve($this->tenantA, $pending->refresh(), $this->merchantA);
        $this->assertTrue($outcome['ok']);
        $this->assertTrue($outcome['result']['success']);

        // Pending row resolved; new execution row linked to its origin.
        $pending->refresh();
        $this->assertEquals(AiToolExecution::RESOLUTION_APPROVED, $pending->resolution);

        $fresh = AiToolExecution::where('tenant_id', $this->tenantA->id)
            ->where('correlation_id', 'approval:'.$pending->uid)
            ->first();
        $this->assertNotNull($fresh);
        $this->assertEquals($pending->id, $fresh->replayed_from_id);
        $this->assertEquals('success', $fresh->execution_status);

        // Second approve refused — handler ran exactly once.
        $rowsAfterFirst = AiToolExecution::count();
        $second = $this->audit->approve($this->tenantA, $pending, $this->merchantA);
        $this->assertFalse($second['ok']);
        $this->assertEquals('already_resolved', $second['error']);
        $this->assertEquals($rowsAfterFirst, AiToolExecution::count());
    }

    public function test_approve_still_enforces_worker_permissions(): void
    {
        // Pending row claims confirm_checkout for a worker WITHOUT MANAGE_CART.
        $logger = app(ToolExecutionLogger::class);
        $ctx = $this->context($this->tenantA, 'seo-worker', $this->merchantA->id);
        $logger->recordApprovalPending($ctx, 'confirm_checkout', ['checkout_id' => 7, 'customer_confirmed' => true]);

        $pending = AiToolExecution::where('tenant_id', $this->tenantA->id)
            ->where('execution_status', AiToolExecution::STATUS_APPROVAL_PENDING)
            ->first();

        $outcome = $this->audit->approve($this->tenantA, $pending->refresh(), $this->merchantA);

        // Claimed (resolution recorded) but the tool was NOT executed:
        // permission gate re-ran and denied.
        $pending->refresh();
        $this->assertEquals(AiToolExecution::RESOLUTION_APPROVED, $pending->resolution);
        $this->assertFalse($outcome['ok']);

        $fresh = AiToolExecution::where('correlation_id', 'approval:'.$pending->uid)->first();
        $this->assertNotNull($fresh);
        $this->assertEquals('denied', $fresh->execution_status);
        $this->assertEquals('PERMISSION_DENIED', $fresh->error_code);
        $this->assertEquals($pending->id, $fresh->replayed_from_id);
    }

    // ------------------------------------------------------------------
    // Retry / replay
    // ------------------------------------------------------------------

    public function test_replay_reruns_full_registry_gate_and_links_row(): void
    {
        // seo-worker lacks MANAGE_CART -> original call denied + logged.
        $originCtx = $this->context($this->tenantA, 'seo-worker', $this->merchantA->id);
        $payload = app(ToolRegistry::class)->execute($originCtx, 'confirm_checkout', [
            'checkout_id' => 1,
            'customer_confirmed' => true,
        ]);

        $this->assertFalse($payload['success']);
        $this->assertEquals('PERMISSION_DENIED', $payload['error_code']);

        $origin = AiToolExecution::where('correlation_id', $originCtx->correlationId)->first();
        $this->assertNotNull($origin);
        $this->assertEquals('denied', $origin->execution_status);

        $outcome = $this->audit->replay($this->tenantA, $origin, $this->merchantA);
        $this->assertTrue($outcome['ok']);
        $this->assertEquals('PERMISSION_DENIED', $outcome['result']['error_code']);

        // Replay created a NEW row, linked to the origin, with a fresh
        // correlation id — the gate re-ran rather than being bypassed.
        $fresh = AiToolExecution::where('replayed_from_id', $origin->id)->first();
        $this->assertNotNull($fresh);
        $this->assertEquals('denied', $fresh->execution_status);
        $this->assertStringStartsWith('replay:', (string) $fresh->correlation_id);
        $this->assertNotEquals($origin->id, $fresh->id);
    }

    public function test_replay_refuses_approval_pending_rows(): void
    {
        $logger = app(ToolExecutionLogger::class);
        $ctx = $this->context($this->tenantA, 'whatsapp-commerce-worker', $this->merchantA->id);
        $logger->recordApprovalPending($ctx, 'confirm_checkout', ['checkout_id' => 9, 'customer_confirmed' => true]);

        $pending = AiToolExecution::where('tenant_id', $this->tenantA->id)
            ->where('execution_status', AiToolExecution::STATUS_APPROVAL_PENDING)
            ->first();

        $rowsBefore = AiToolExecution::count();
        $outcome = $this->audit->replay($this->tenantA, $pending, $this->merchantA);

        $this->assertFalse($outcome['ok']);
        $this->assertEquals('use_approval_resolution', $outcome['error']);
        $this->assertEquals($rowsBefore, AiToolExecution::count());
    }

    // ------------------------------------------------------------------
    // Tenant isolation
    // ------------------------------------------------------------------

    public function test_audit_controls_are_tenant_scoped(): void
    {
        $logger = app(ToolExecutionLogger::class);
        $ctx = $this->context($this->tenantA, 'whatsapp-commerce-worker', $this->merchantA->id);
        $logger->recordApprovalPending($ctx, 'confirm_checkout', ['checkout_id' => 3, 'customer_confirmed' => true]);

        $pending = AiToolExecution::where('tenant_id', $this->tenantA->id)->first();

        // Tenant B cannot even locate the row — no existence leak, no control.
        $this->assertNull($this->audit->find($this->tenantB, $pending->uid));
        $this->assertCount(0, $this->audit->approvals($this->tenantB));
        $this->assertEquals(0, $this->audit->list($this->tenantB)->total());

        // Even with the row in hand, resolving under the wrong tenant
        // affects zero rows (claim is tenant-guarded).
        $wrongTenantAttempt = $this->audit->deny($this->tenantB, $pending, $this->merchantB);
        $this->assertFalse($wrongTenantAttempt['ok']);
        $pending->refresh();
        $this->assertNull($pending->resolution);
    }

    // ------------------------------------------------------------------
    // HTTP surface — inspection + controls endpoints
    // ------------------------------------------------------------------

    public function test_http_log_and_approvals_are_redacted_and_tenant_scoped(): void
    {
        AiToolExecution::create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->merchantA->id,
            'worker' => 'whatsapp-commerce-worker',
            'tool_name' => 'search_products',
            'arguments_hash' => str_repeat('b', 64),
            'arguments_reference' => ['query' => 'dress', 'api_token' => 'sk-live-SECRETVALUE1'],
            'execution_status' => 'success',
            'duration_ms' => 3,
        ]);
        $logger = app(ToolExecutionLogger::class);
        $ctx = $this->context($this->tenantA, 'whatsapp-commerce-worker', $this->merchantA->id);
        $logger->recordApprovalPending($ctx, 'confirm_checkout', ['checkout_id' => 11, 'customer_confirmed' => true]);
        $pending = AiToolExecution::where('execution_status', AiToolExecution::STATUS_APPROVAL_PENDING)->first();

        // Unauthenticated access is rejected outright (checked before any
        // actingAs — guard state persists for the rest of the test).
        $this->getJson('/user/ai/tool-executions')->assertStatus(401);

        $log = $this->actingAs($this->merchantA, 'web')->getJson('/user/ai/tool-executions');
        $log->assertOk();
        $this->assertTrue($log->json('status'));
        $this->assertStringNotContainsString('sk-live-SECRETVALUE1', json_encode($log->json()));

        $approvals = $this->actingAs($this->merchantA, 'web')->getJson('/user/ai/tool-executions/approvals');
        $approvals->assertOk();
        $this->assertCount(1, $approvals->json('approvals'));

        // Tenant B cannot see tenant A's execution (no existence leak).
        $this->actingAs($this->merchantB, 'web')
            ->getJson('/user/ai/tool-executions/'.$pending->uid)
            ->assertStatus(404);
    }

    public function test_http_approve_executes_once_then_conflicts(): void
    {
        $this->makeProduct($this->tenantA);
        $logger = app(ToolExecutionLogger::class);
        $ctx = $this->context($this->tenantA, 'whatsapp-commerce-worker', $this->merchantA->id);
        $logger->recordApprovalPending($ctx, 'search_products', ['query' => 'dress']);
        $pending = AiToolExecution::where('execution_status', AiToolExecution::STATUS_APPROVAL_PENDING)->first();

        $first = $this->actingAs($this->merchantA, 'web')
            ->postJson('/user/ai/tool-executions/'.$pending->uid.'/approve');
        $first->assertOk();
        $this->assertTrue($first->json('status'));

        // Exactly-once: the second approve conflicts (409), nothing re-runs.
        $rowsAfterFirst = AiToolExecution::count();
        $second = $this->actingAs($this->merchantA, 'web')
            ->postJson('/user/ai/tool-executions/'.$pending->uid.'/approve');
        $second->assertStatus(409);
        $this->assertEquals('already_resolved', $second->json('error'));
        $this->assertEquals($rowsAfterFirst, AiToolExecution::count());
    }

    public function test_http_deny_endpoint_records_resolution_without_execution(): void
    {
        $logger = app(ToolExecutionLogger::class);
        $ctx = $this->context($this->tenantA, 'whatsapp-commerce-worker', $this->merchantA->id);
        $logger->recordApprovalPending($ctx, 'confirm_checkout', ['checkout_id' => 13, 'customer_confirmed' => true]);
        $pending = AiToolExecution::where('execution_status', AiToolExecution::STATUS_APPROVAL_PENDING)->first();
        $rowsBefore = AiToolExecution::count();

        $response = $this->actingAs($this->merchantA, 'web')
            ->postJson('/user/ai/tool-executions/'.$pending->uid.'/deny');
        $response->assertOk();
        $this->assertTrue($response->json('status'));

        $pending->refresh();
        $this->assertEquals(AiToolExecution::RESOLUTION_DENIED, $pending->resolution);
        $this->assertEquals($rowsBefore, AiToolExecution::count());

        // Queue is now empty.
        $this->actingAs($this->merchantA, 'web')
            ->getJson('/user/ai/tool-executions/approvals')
            ->assertOk()
            ->assertJsonCount(0, 'approvals');
    }
}