<?php

namespace Tests\Feature;

use App\Events\AI\GenericAiEvent;
use App\Models\AI\CustomerProfile;
use App\Models\AI\ProactiveMessage;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AI\AiOrchestrator;
use App\Services\AI\Workforce\AiGovernanceService;
use App\Services\AI\Workforce\CustomerIntelligenceService;
use App\Services\AI\Workforce\GrowthOpportunityService;
use App\Services\AI\Workforce\ProductRelationshipService;
use App\Services\AI\Workforce\WorkerSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * AI WORKFORCE end-to-end tests (Phase 34).
 *
 * TEST A — Back in stock: product unavailable -> customer bought it ->
 *          product available -> event -> matching customer found -> message
 *          gated by governance -> recorded in ledger.
 * TEST B — Customer intelligence: orders build Customer 360 with facts vs
 *          predictions separated; reorder-due detection works.
 * TEST C — Referral permission flow: no auto-messaging of contacts.
 * TEST D — Tenant isolation: Tenant A never sees Tenant B data.
 */
class AiWorkforceOrchestrationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;
    private Tenant $tenantB;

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

        // A4 (Milestone 10): pin the clock to mid-day so quiet hours
        // (21:00–08:00) can never flip governance outcomes between runs.
        // Explicit quiet-hours tests below override the pinned hour.
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::now()->setTime(12, 0));
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function makeCustomer(Tenant $tenant, string $name = 'Sarah Tester', ?string $phone = null): User
    {
        return User::create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).uniqid().'@example.com',
            // users.phone is globally unique — generate a unique number per customer.
            'phone' => $phone ?? ('+23480'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT)),
            'password' => bcrypt('secret'),
        ]);
    }

    private function makeProduct(Tenant $tenant, array $overrides = []): Product
    {
        return Product::create(array_merge([
            'tenant_id' => $tenant->id,
            'name' => 'Pink Satin Dress',
            'slug' => 'pink-satin-dress-'.uniqid(),
            'price' => 24000,
            'regular_price' => 32000,
            'stock' => 10,
            'in_stock' => true,
            'status' => 'active',
            'category' => 'dresses',
        ], $overrides));
    }

    private function addOrder(Tenant $tenant, User $user, Product $product, string $createdAt): void
    {
        $orderId = DB::table('orders')->insertGetId([
            'uid' => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'completed',
            'total_amount' => $product->price,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        DB::table('order_items')->insert([
            'uid' => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id' => $tenant->id,
            'order_id' => $orderId,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => $product->price,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function governanceInput(Tenant $tenant, User $user, array $overrides = []): array
    {
        return array_merge([
            'user_id' => $user->id,
            'phone' => $user->phone,
            'worker_type' => 'reengagement-worker',
            'trigger_event' => 'customer.reorder_due',
            'idempotency_key' => 'test:'.uniqid(),
            'confidence' => 0.9,
        ], $overrides);
    }

    // ------------------------------------------------------------------
    // TEST B — Customer Intelligence / Customer 360
    // ------------------------------------------------------------------

    public function test_customer_360_separates_facts_from_predictions(): void
    {
        $customer = $this->makeCustomer($this->tenantA);
        $product = $this->makeProduct($this->tenantA);

        // Orders every ~10 days.
        $this->addOrder($this->tenantA, $customer, $product, now()->subDays(30)->toDateTimeString());
        $this->addOrder($this->tenantA, $customer, $product, now()->subDays(20)->toDateTimeString());
        $this->addOrder($this->tenantA, $customer, $product, now()->subDays(10)->toDateTimeString());

        $profile = app(CustomerIntelligenceService::class)->buildProfile($this->tenantA, $customer->id);

        $this->assertNotNull($profile);
        $this->assertEquals(3, $profile->order_count);
        $this->assertEquals($product->price * 3, (float) $profile->lifetime_value);

        // FACTS observed from real orders.
        $this->assertNotEmpty(data_get($profile->facts, 'favourite_products'));

        // PREDICTION: reorder interval inferred (~10 days), clearly labelled.
        $this->assertNotNull($profile->avg_order_interval_days);
        $this->assertGreaterThanOrEqual(7, $profile->avg_order_interval_days);
        $this->assertLessThanOrEqual(14, $profile->avg_order_interval_days);
        $this->assertArrayHasKey('confidence_note', $profile->predictions);

        // Reorder due now (last order 10 days ago == interval).
        $this->assertTrue($profile->isReorderDue());
    }

    public function test_customer_intelligence_worker_emits_reorder_signal(): void
    {
        $customer = $this->makeCustomer($this->tenantA);
        $product = $this->makeProduct($this->tenantA);

        $this->addOrder($this->tenantA, $customer, $product, now()->subDays(20)->toDateTimeString());
        $this->addOrder($this->tenantA, $customer, $product, now()->subDays(10)->toDateTimeString());

        $worker = app(\App\Workers\AI\CustomerIntelligenceAiWorker::class);
        $result = $worker->handle(new GenericAiEvent($this->tenantA, 'customer-intelligence-worker', [
            'action' => 'update_customer_360',
            'user_id' => $customer->id,
        ]));

        $this->assertEquals('success', $result['status']);
        $this->assertContains('customer.reorder_due', $result['signals_emitted']);
    }

    // ------------------------------------------------------------------
    // TEST A — Back in stock orchestration
    // ------------------------------------------------------------------

    public function test_back_in_stock_finds_previous_buyer_and_gates_message(): void
    {
        $customer = $this->makeCustomer($this->tenantA);
        $product = $this->makeProduct($this->tenantA);

        // Customer previously bought this product.
        $this->addOrder($this->tenantA, $customer, $product, now()->subDays(40)->toDateTimeString());

        // Product was out of stock, now back in stock (already in_stock=true).
        $matches = app(CustomerIntelligenceService::class)
            ->findCustomersMatchingProduct($this->tenantA, $product);

        $this->assertContains($customer->id, $matches);

        // The worker verifies availability and matches customers.
        $worker = app(\App\Workers\AI\BackInStockAiWorker::class);
        $result = $worker->handle(new GenericAiEvent($this->tenantA, 'back-in-stock-worker', [
            'action' => 'notify_matching_customers',
            'product_id' => $product->id,
        ]));

        $this->assertEquals('success', $result['status']);
        $this->assertEquals(1, $result['customers_matched']);

        // Governance ledger recorded an attempt (sent or suppressed — both audited).
        $ledgerCount = ProactiveMessage::forTenant($this->tenantA->id)
            ->where('trigger_event', 'product.back_in_stock')
            ->count();
        $this->assertGreaterThanOrEqual(1, $ledgerCount);
    }

    public function test_back_in_stock_refuses_out_of_stock_product(): void
    {
        $product = $this->makeProduct($this->tenantA, ['stock' => 0, 'in_stock' => false]);

        $worker = app(\App\Workers\AI\BackInStockAiWorker::class);
        $result = $worker->handle(new GenericAiEvent($this->tenantA, 'back-in-stock-worker', [
            'action' => 'notify_matching_customers',
            'product_id' => $product->id,
        ]));

        $this->assertEquals('error', $result['status']);
    }

    // ------------------------------------------------------------------
    // Governance (Phase 28)
    // ------------------------------------------------------------------

    public function test_governance_suppresses_opted_out_customer(): void
    {
        $customer = $this->makeCustomer($this->tenantA);

        CustomerProfile::create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $customer->id,
            'marketing_opt_in' => false,
        ]);

        $decision = app(AiGovernanceService::class)->evaluate(
            $this->tenantA,
            $this->governanceInput($this->tenantA, $customer)
        );

        $this->assertEquals(AiGovernanceService::DECISION_SUPPRESS, $decision['decision']);
        $this->assertEquals('customer_opted_out', $decision['reason']);
    }

    public function test_governance_suppresses_duplicate_idempotency_key(): void
    {
        $customer = $this->makeCustomer($this->tenantA);
        $input = $this->governanceInput($this->tenantA, $customer, ['idempotency_key' => 'dup-key-123']);

        ProactiveMessage::create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $customer->id,
            'worker_type' => 'reengagement-worker',
            'trigger_event' => 'customer.reorder_due',
            'state' => ProactiveMessage::STATE_SENT,
            'idempotency_key' => 'dup-key-123',
        ]);

        $decision = app(AiGovernanceService::class)->evaluate($this->tenantA, $input);

        $this->assertEquals(AiGovernanceService::DECISION_SUPPRESS, $decision['decision']);
        $this->assertEquals('duplicate_message', $decision['reason']);
    }

    public function test_governance_enforces_frequency_cap(): void
    {
        $customer = $this->makeCustomer($this->tenantA);

        // Daily cap is 1 by default; one message already sent today.
        ProactiveMessage::create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $customer->id,
            'worker_type' => 'reengagement-worker',
            'trigger_event' => 'customer.inactive',
            'state' => ProactiveMessage::STATE_SENT,
            'idempotency_key' => uniqid(),
            'created_at' => now(),
        ]);

        $decision = app(AiGovernanceService::class)->evaluate(
            $this->tenantA,
            $this->governanceInput($this->tenantA, $customer, ['trigger_event' => 'customer.reorder_due'])
        );

        $this->assertEquals(AiGovernanceService::DECISION_SUPPRESS, $decision['decision']);
        $this->assertEquals('frequency_cap_reached', $decision['reason']);
    }

    public function test_governance_requires_approval_for_customer_facing_worker_by_default(): void
    {
        $customer = $this->makeCustomer($this->tenantA);

        // No WorkerSetting row exists yet -> customer-facing workers default
        // to APPROVAL_REQUIRED until the owner opts into automation.
        $decision = app(AiGovernanceService::class)->evaluate(
            $this->tenantA,
            $this->governanceInput($this->tenantA, $customer)
        );

        $this->assertEquals(AiGovernanceService::DECISION_APPROVAL_REQUIRED, $decision['decision']);
    }

    public function test_gate_and_send_records_suppression_with_reason(): void
    {
        $customer = $this->makeCustomer($this->tenantA);

        CustomerProfile::create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $customer->id,
            'marketing_opt_in' => false,
        ]);

        $outcome = app(AiGovernanceService::class)->gateAndSend(
            $this->tenantA,
            $this->governanceInput($this->tenantA, $customer),
            'Hi Sarah, we miss you!',
            fn () => ['success' => true]
        );

        $this->assertEquals('suppressed', $outcome['status']);

        $entry = ProactiveMessage::forTenant($this->tenantA->id)
            ->where('idempotency_key', $outcome['ledger_id'] ? ProactiveMessage::find($outcome['ledger_id'])->idempotency_key : '')
            ->first();

        $this->assertNotNull($entry);
        $this->assertEquals(ProactiveMessage::STATE_SUPPRESSED, $entry->state);
        $this->assertEquals('customer_opted_out', $entry->suppress_reason);
    }

    // ------------------------------------------------------------------
    // TEST C — Referral permission flow
    // ------------------------------------------------------------------

    public function test_referral_never_creates_code_without_permission(): void
    {
        $customer = $this->makeCustomer($this->tenantA);
        $product = $this->makeProduct($this->tenantA);

        $this->addOrder($this->tenantA, $customer, $product, now()->subDays(2)->toDateTimeString());

        $worker = app(\App\Workers\AI\ReferralAiWorker::class);
        $result = $worker->handle(new GenericAiEvent($this->tenantA, 'referral-worker', [
            'action' => 'referral_invitation',
            'user_id' => $customer->id,
        ]));

        $this->assertEquals('success', $result['status']);

        // Invitation sent/pending, but NO referral code generated yet —
        // codes are only created after the customer explicitly approves.
        $this->assertEquals(0, \App\Models\Referral::forTenant($this->tenantA->id)->count());
    }

    public function test_referral_code_created_on_explicit_approval(): void
    {
        $customer = $this->makeCustomer($this->tenantA);

        $worker = app(\App\Workers\AI\ReferralAiWorker::class);
        $result = $worker->handle(new GenericAiEvent($this->tenantA, 'referral-worker', [
            'action' => 'approve_referral',
            'user_id' => $customer->id,
        ]));

        $this->assertEquals('success', $result['status']);
        $this->assertNotEmpty($result['referral_code']);
        $this->assertNotEmpty($result['referral_link']);

        $referral = \App\Models\Referral::forTenant($this->tenantA->id)->first();
        $this->assertNotNull($referral);
        $this->assertEquals($customer->id, $referral->referrer_id);
    }

    // ------------------------------------------------------------------
    // TEST D — Tenant isolation
    // ------------------------------------------------------------------

    public function test_tenant_a_cannot_match_tenant_b_customers_or_products(): void
    {
        $customerB = $this->makeCustomer($this->tenantB, 'Bella Other');
        $productB = $this->makeProduct($this->tenantB, ['name' => 'Emerald Maxi Dress']);

        $this->addOrder($this->tenantB, $customerB, $productB, now()->subDays(5)->toDateTimeString());

        // Tenant A's intelligence service must not see Tenant B's customer.
        $profileForA = app(CustomerIntelligenceService::class)->buildProfile($this->tenantA, $customerB->id);
        $this->assertNull($profileForA);

        // Tenant A's product lookup must not see Tenant B's product.
        $worker = app(\App\Workers\AI\BackInStockAiWorker::class);
        $result = $worker->handle(new GenericAiEvent($this->tenantA, 'back-in-stock-worker', [
            'action' => 'notify_matching_customers',
            'product_id' => $productB->id, // belongs to Tenant B!
        ]));

        $this->assertEquals('error', $result['status']);

        // No cross-tenant messages in either ledger.
        $this->assertEquals(0, ProactiveMessage::forTenant($this->tenantA->id)->count());
    }

    public function test_market_basket_analysis_is_tenant_scoped(): void
    {
        $customerA = $this->makeCustomer($this->tenantA, 'Ada Luxe');
        $dressA = $this->makeProduct($this->tenantA, ['name' => 'Black Midi Dress']);
        $heelsA = $this->makeProduct($this->tenantA, ['name' => 'Nude Heels', 'category' => 'shoes']);

        $customerB = $this->makeCustomer($this->tenantB, 'Bea Other');
        $dressB = $this->makeProduct($this->tenantB, ['name' => 'Red Gown']);
        $bagB = $this->makeProduct($this->tenantB, ['name' => 'Gold Handbag', 'category' => 'bags']);

        // Tenant A: dress + heels bought together twice.
        foreach ([now()->subDays(20), now()->subDays(6)] as $when) {
            $orderId = DB::table('orders')->insertGetId([
                'uid' => (string) \Illuminate\Support\Str::uuid(),
                'tenant_id' => $this->tenantA->id,
                'user_id' => $customerA->id,
                'status' => 'completed',
                'total_amount' => $dressA->price + $heelsA->price,
                'created_at' => $when,
                'updated_at' => $when,
            ]);
            foreach ([$dressA, $heelsA] as $p) {
                DB::table('order_items')->insert([
                    'uid' => (string) \Illuminate\Support\Str::uuid(),
                    'tenant_id' => $this->tenantA->id,
                    'order_id' => $orderId,
                    'product_id' => $p->id,
                    'quantity' => 1,
                    'unit_price' => $p->price,
                    'created_at' => $when,
                    'updated_at' => $when,
                ]);
            }
        }

        // Tenant B: gown + bag bought together once.
        $orderIdB = DB::table('orders')->insertGetId([
            'uid' => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id' => $this->tenantB->id,
            'user_id' => $customerB->id,
            'status' => 'completed',
            'total_amount' => $dressB->price + $bagB->price,
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);
        foreach ([$dressB, $bagB] as $p) {
            DB::table('order_items')->insert([
                'uid' => (string) \Illuminate\Support\Str::uuid(),
                'tenant_id' => $this->tenantB->id,
                'order_id' => $orderIdB,
                'product_id' => $p->id,
                'quantity' => 1,
                'unit_price' => $p->price,
                'created_at' => now()->subDays(3),
                'updated_at' => now()->subDays(3),
            ]);
        }

        $fbtA = app(ProductRelationshipService::class)->frequentlyBoughtTogether($this->tenantA, $dressA->id);
        $fbtB = app(ProductRelationshipService::class)->frequentlyBoughtTogether($this->tenantB, $dressB->id);

        // Tenant A learns dress+heels ONLY from its own baskets.
        $this->assertCount(1, $fbtA);
        $this->assertEquals($heelsA->id, $fbtA[0]['product_id']);

        // Tenant B learns gown+bag ONLY from its own baskets.
        $this->assertCount(1, $fbtB);
        $this->assertEquals($bagB->id, $fbtB[0]['product_id']);

        // No leakage in either direction.
        $this->assertNotContains($bagB->id, array_column($fbtA, 'product_id'));
        $this->assertNotContains($heelsA->id, array_column($fbtB, 'product_id'));
    }

    // ------------------------------------------------------------------
    // Orchestrator interpretation + human control
    // ------------------------------------------------------------------

    public function test_orchestrator_interprets_event_and_respects_disabled_mode(): void
    {
        $orchestrator = app(AiOrchestrator::class);
        $settings = app(WorkerSettingsService::class);

        // Disable the referral worker for Tenant A.
        $settings->setMode($this->tenantA, 'referral-worker', WorkerSettingsService::MODE_DISABLED);

        $results = $orchestrator->interpretEvent('order.completed', $this->tenantA, [
            'user_id' => 999999, // non-existent user; workers should handle gracefully
        ]);

        // Registered workers ran or were skipped; disabled one skipped.
        $this->assertArrayHasKey('referral-worker', $results);
        $this->assertEquals('skipped', $results['referral-worker']['status']);
        $this->assertEquals('worker_disabled', $results['referral-worker']['reason']);
    }

    public function test_opportunity_service_deduplicates(): void
    {
        $service = app(GrowthOpportunityService::class);

        $first = $service->record($this->tenantA, [
            'type' => 'customer_reorder_due',
            'title' => 'Customer ready to reorder',
            'description' => 'Test description',
            'reason' => 'Test reason',
            'confidence' => 0.8,
            'recommended_action' => ['action' => 'send_reorder_nudge'],
            'target' => ['user_id' => 42],
        ]);

        $second = $service->record($this->tenantA, [
            'type' => 'customer_reorder_due',
            'title' => 'Customer ready to reorder (duplicate)',
            'description' => 'Should not create a second row',
            'reason' => 'Duplicate',
            'confidence' => 0.8,
            'recommended_action' => ['action' => 'send_reorder_nudge'],
            'target' => ['user_id' => 42],
        ]);

        $this->assertNotNull($first);
        $this->assertEquals($first->id, $second->id); // same open opportunity returned

        // Different subject -> new opportunity allowed.
        $third = $service->record($this->tenantA, [
            'type' => 'customer_reorder_due',
            'title' => 'Another customer',
            'description' => 'Different target',
            'reason' => 'Different subject',
            'confidence' => 0.8,
            'recommended_action' => ['action' => 'send_reorder_nudge'],
            'target' => ['user_id' => 77],
        ]);

        $this->assertNotEquals($first->id, $third->id);
    }

    // ------------------------------------------------------------------
    // A4 (Milestone 10) — time-dependent governance hardening
    // ------------------------------------------------------------------

    public function test_quiet_hours_suppress_first_send_deterministically(): void
    {
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::now()->setTime(22, 30));

        $evaluation = app(AiGovernanceService::class)->evaluate($this->tenantA, [
            'user_id' => null,
            'phone' => '+2348012345678',
            'trigger_event' => 'product.back_in_stock',
            'worker_type' => 'whatsapp-worker',
            'idempotency_key' => 'quiet-'.uniqid(),
            'product_id' => null,
        ]);

        $this->assertEquals('suppress', $evaluation['decision']);
        $this->assertEquals('quiet_hours', $evaluation['reason']);
    }

    public function test_quiet_hours_do_not_mask_dedupe_or_frequency_reasons(): void
    {
        // whatsapp-worker defaults to approval-required for customer contact;
        // explicit opt-in to AUTO (same as test_back_in_stock_message_sent).
        app(WorkerSettingsService::class)
            ->setMode($this->tenantA, 'whatsapp-worker', WorkerSettingsService::MODE_AUTO);

        // The daily frequency quota is the deterministic guard under test:
        // 3/day for this worker (quiet hours 21:00-08:00 come from config).
        app(WorkerSettingsService::class)
            ->setLimits($this->tenantA, 'whatsapp-worker', [
                'max_messages_per_customer_per_day' => 3,
            ]);

        $customer = $this->makeCustomer($this->tenantA, 'Cap Tester');

        $governance = app(AiGovernanceService::class);
        $input = fn (string $key) => [
            'user_id' => $customer->id,
            'phone' => $customer->phone,
            'trigger_event' => 'product.back_in_stock',
            'worker_type' => 'whatsapp-worker',
            'idempotency_key' => $key,
            'product_id' => null,
        ];

        // 12:00 — daytime sends fill the 3/day quota for this worker.
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::now()->setTime(12, 0));
        $sentKeys = [];
        foreach (range(1, 3) as $i) {
            $sentKeys[] = 'cap-'.uniqid();
            $sent = $governance->gateAndSend(
                $this->tenantA,
                $input($sentKeys[$i - 1]),
                "Back in stock {$i}",
                fn () => ['success' => true]
            );
            $this->assertEquals('sent', $sent['status']);
        }

        // 22:30 — quiet hours active, but deterministic reasons win (A4).
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::now()->setTime(22, 30));

        $duplicate = $governance->evaluate($this->tenantA, $input($sentKeys[0]));
        $this->assertEquals('duplicate_message', $duplicate['reason']);

        $capped = $governance->evaluate($this->tenantA, $input('fresh-'.uniqid()));
        $this->assertEquals('frequency_cap_reached', $capped['reason']);
    }
}