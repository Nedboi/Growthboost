<?php

namespace Tests\Feature;

use App\Jobs\AI\ProcessWhatsAppInbound;
use App\Models\AI\AiExecutionLog;
use App\Models\AI\ProactiveMessage;
use App\Models\ConnectedWebsite;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\TenantWhatsappSettings;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappWebhookEvent;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\AI\Workforce\WorkerSettingsService;
use App\Services\WhatsApp\WhatsAppConversationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * WhatsApp SaaS — Phases 2, 4, 5, 6, 8 (thread states, replay claims,
 * governed auto-respond, handoff gating, merchant endpoints, encryption).
 *
 * AI: FakeAiProvider (empty keys per phpunit.xml). Egress: Http::fake for
 * graph.facebook.com. Everything tenant-scoped, proven on BOTH tenants.
 */
class WhatsAppSaaSTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private TenantWhatsappSettings $connA;

    private TenantWhatsappSettings $connB;

    private User $merchantA;

    private User $merchantB;

    private string $phoneA = '111111111111111';

    private string $phoneB = '222222222222222';

    private string $customer = '2348099990001';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.whatsapp.app_secret' => null]);

        $this->tenantA = Tenant::create([
            'company_name' => 'SaaS Store A',
            'subdomain' => 'saas-a-'.uniqid(),
            'domain' => 'saas-a-'.uniqid().'.example.com',
        ]);
        $this->tenantB = Tenant::create([
            'company_name' => 'SaaS Store B',
            'subdomain' => 'saas-b-'.uniqid(),
            'domain' => 'saas-b-'.uniqid().'.example.com',
        ]);

        $this->connA = TenantWhatsappSettings::create([
            'tenant_id' => $this->tenantA->id,
            'phone_id' => $this->phoneA,
            'api_key' => 'tenant-a-webhook-secret',
            'is_connected' => true,
            'verification_status' => 'verified',
            'display_name' => 'Store A WhatsApp',
        ]);
        $this->connB = TenantWhatsappSettings::create([
            'tenant_id' => $this->tenantB->id,
            'phone_id' => $this->phoneB,
            'api_key' => 'tenant-b-webhook-secret',
            'is_connected' => true,
            'verification_status' => 'verified',
            'display_name' => 'Store B WhatsApp',
        ]);

        $this->merchantA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Merchant A',
            'email' => 'wa-merchant-a-'.uniqid().'@example.com',
            'phone' => '+23480'.random_int(10000000, 99999999),
            'password' => bcrypt('secret'),
        ]);
        $this->merchantB = User::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'Merchant B',
            'email' => 'wa-merchant-b-'.uniqid().'@example.com',
            'phone' => '+23481'.random_int(10000000, 99999999),
            'password' => bcrypt('secret'),
        ]);

        // Outbound credentials for tenant A only (WhatsAppSender needs them).
        ConnectedWebsite::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Store A Site',
            'connector_type' => 'woocommerce',
            'website_url' => 'https://store-a.example.com',
            'status' => 'connected',
            'whatsapp_api_key' => 'site-a-wa-key',
            'whatsapp_phone_number' => '+15550001111',
            'whatsapp_access_token' => 'site-a-token',
            'whatsapp_business_account_id' => 'WABA-A',
        ]);

        // Merchant explicitly opts the AI in (mirrors the settings screen).
        app(WorkerSettingsService::class)
            ->setMode($this->tenantA, 'whatsapp-commerce-worker', WorkerSettingsService::MODE_AUTO);

        // No live keys in tests — the tool loop must resolve the deterministic
        // FakeAiProvider (the manager captures config at construction, so a
        // fresh one is bound, same pattern as AiM6ToolLoopTest).
        config(['ai-providers.default_provider' => 'fake']);
        app()->instance(\App\Services\AI\Providers\AiProviderManager::class, new \App\Services\AI\Providers\AiProviderManager((array) config('ai-providers')));

        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messages' => [['id' => 'wamid.OUTBOUND_TEST']],
            ], 200),
        ]);
    }

    private function payload(
        string $messageId = 'wamid.IN1',
        ?string $from = null,
        ?string $phoneId = null,
        string $text = 'Do you have size 12 shoes?'
    ): array {
        return [
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'metadata' => ['phone_number_id' => $phoneId ?? $this->phoneA],
                        'contacts' => [['profile' => ['name' => 'Test Buyer']]],
                        'messages' => [[
                            'from' => $from ?? $this->customer,
                            'id' => $messageId,
                            'type' => 'text',
                            'text' => ['body' => $text],
                        ]],
                    ],
                ]],
            ]],
        ];
    }

    private function signedPost(array $payload, ?string $secret = null): \Illuminate\Testing\TestResponse
    {
        $raw = json_encode($payload);

        return $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'HTTP_X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $raw, $secret ?? 'tenant-a-webhook-secret'),
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $raw);
    }

    private function aiExecutionCount(): int
    {
        return AiExecutionLog::where('tenant_id', $this->tenantA->id)
            ->where('worker_type', 'whatsapp-commerce-worker')
            ->count();
    }

    // ------------------------------------------------------------------
    // Threads + replay claims
    // ------------------------------------------------------------------

    public function test_inbound_message_creates_tenant_scoped_thread(): void
    {
        $this->signedPost($this->payload())->assertStatus(200);

        $thread = WhatsappConversation::where('tenant_id', $this->tenantA->id)
            ->where('tenant_whatsapp_settings_id', $this->connA->id)
            ->where('external_customer_phone', $this->customer)
            ->first();

        $this->assertNotNull($thread);
        $this->assertEquals(WhatsappConversation::STATUS_AI_ACTIVE, $thread->status);
        $this->assertNotNull($thread->last_inbound_at);
        $this->assertEquals('wamid.IN1', $thread->last_inbound_message_id);

        // Tenant B untouched by account A's webhook.
        $this->assertSame(0, WhatsappConversation::where('tenant_id', $this->tenantB->id)->count());

        $event = WhatsappWebhookEvent::where('phone_id', $this->phoneA)
            ->where('external_message_id', 'wamid.IN1')
            ->first();
        $this->assertNotNull($event);
        $this->assertEquals($this->tenantA->id, $event->tenant_id);
    }

    public function test_same_phone_creates_isolated_threads_per_tenant(): void
    {
        // Tenant B's number receives a message from the SAME customer phone.
        $this->signedPost($this->payload('wamid.SHARED-A', phoneId: $this->phoneA))->assertStatus(200);
        $this->signedPost(
            $this->payload('wamid.SHARED-B', phoneId: $this->phoneB),
            'tenant-b-webhook-secret'
        )->assertStatus(200);

        $this->assertSame(1, WhatsappConversation::where('tenant_id', $this->tenantA->id)
            ->where('external_customer_phone', $this->customer)->count());
        $this->assertSame(1, WhatsappConversation::where('tenant_id', $this->tenantB->id)
            ->where('external_customer_phone', $this->customer)->count());
    }

    public function test_duplicate_webhook_is_claimed_once(): void
    {
        $payload = $this->payload('wamid.DUP1');

        $this->signedPost($payload)->assertStatus(200);
        $this->signedPost($payload)->assertStatus(200);

        $this->assertSame(1, WhatsappWebhookEvent::where('external_message_id', 'wamid.DUP1')->count());
        $this->assertSame(1, WhatsappConversation::where('tenant_id', $this->tenantA->id)->count());
        $this->assertSame(
            1,
            DB::table('sales_conversations')
                ->where('tenant_id', $this->tenantA->id)
                ->where('metadata->message_id', 'wamid.DUP1')
                ->count()
        );
    }

    public function test_unknown_phone_id_is_claimed_but_processes_nothing(): void
    {
        config(['services.whatsapp.app_secret' => 'platform-secret']);

        $payload = $this->payload('wamid.UNKNOWN', phoneId: '999999999999999');
        $this->signedPost($payload, 'platform-secret')->assertStatus(200);

        $event = WhatsappWebhookEvent::where('external_message_id', 'wamid.UNKNOWN')->first();
        $this->assertNotNull($event);
        $this->assertNull($event->tenant_id);
        $this->assertSame(0, WhatsappConversation::count());
        $this->assertSame(0, DB::table('sales_conversations')->count());
    }

    // ------------------------------------------------------------------
    // Governed auto-respond (draft → governance → outbound row only on send)
    // ------------------------------------------------------------------

    public function test_ai_autorespond_runs_and_delivers_for_ai_active_thread(): void
    {
        $this->signedPost($this->payload('wamid.OUT1'))->assertStatus(200);

        // The governed commerce worker executed.
        $this->assertGreaterThan(0, $this->aiExecutionCount());

        // Outbound row exists ONLY because governance confirmed the send.
        $outbound = DB::table('sales_conversations')
            ->where('tenant_id', $this->tenantA->id)
            ->where('channel', 'whatsapp')
            ->orderByDesc('id')
            ->first();

        $meta = json_decode($outbound->metadata, true);
        $this->assertEquals('outbound', $meta['direction']);
        $this->assertEquals('wamid.OUT1', $meta['in_reply_to']);
        $this->assertEquals('wamid.OUTBOUND_TEST', $meta['provider_message_id']);

        // Governance ledger recorded a real send + HTTP actually hit Meta fake.
        $this->assertSame(1, ProactiveMessage::where('tenant_id', $this->tenantA->id)
            ->where('state', ProactiveMessage::STATE_SENT)->count());
        Http::assertSent(fn ($request) => str_contains($request->url(), 'graph.facebook.com'));

        // Thread reflects the outbound touch.
        $thread = WhatsappConversation::where('tenant_id', $this->tenantA->id)->first();
        $this->assertNotNull($thread->last_outbound_at);
    }

    public function test_delivery_failure_is_not_reported_as_sent(): void
    {
        // Outbound credentials unavailable (deleted) — the governed send must
        // fail WITHOUT any fake-delivery side effects.
        ConnectedWebsite::where('tenant_id', $this->tenantA->id)->delete();

        $this->signedPost($this->payload('wamid.FAIL1'))->assertStatus(200);

        // AI ran, but NO outbound row and NO 'sent' ledger entry faked.
        $this->assertGreaterThan(0, $this->aiExecutionCount());
        $this->assertSame(0, DB::table('sales_conversations')
            ->where('tenant_id', $this->tenantA->id)
            ->where('channel', 'whatsapp')
            ->where('metadata->direction', 'outbound')
            ->count());
        $this->assertSame(0, ProactiveMessage::where('tenant_id', $this->tenantA->id)
            ->where('state', ProactiveMessage::STATE_SENT)->count());
        $this->assertSame(1, ProactiveMessage::where('tenant_id', $this->tenantA->id)
            ->where('state', ProactiveMessage::STATE_FAILED)->count());
    }

    // ------------------------------------------------------------------
    // Human takeover / AI resume
    // ------------------------------------------------------------------

    public function test_human_takeover_suspends_ai_replies(): void
    {
        $this->signedPost($this->payload('wamid.HT1'))->assertStatus(200);

        $thread = WhatsappConversation::where('tenant_id', $this->tenantA->id)->first();
        $before = $this->aiExecutionCount();
        $this->assertGreaterThan(0, $before);

        $this->actingAs($this->merchantA, 'web')
            ->postJson('/user/whatsapp/conversations/'.$thread->id.'/takeover')
            ->assertStatus(200)
            ->assertJsonPath('status', 'HUMAN_ACTIVE');

        // Next customer message is recorded but NO AI reply is dispatched.
        $this->signedPost($this->payload('wamid.HT2', text: 'Hello? Anyone there?'))->assertStatus(200);

        $this->assertSame($before, $this->aiExecutionCount());
        $this->assertSame(2, DB::table('sales_conversations')
            ->where('tenant_id', $this->tenantA->id)
            ->where('channel', 'whatsapp')
            ->where('metadata->direction', 'inbound')
            ->count());
        $this->assertEquals('HUMAN_ACTIVE', $thread->refresh()->status);
        $this->assertEquals($this->merchantA->id, $thread->human_user_id);
    }

    public function test_resume_ai_reallows_replies(): void
    {
        $this->signedPost($this->payload('wamid.RS1'))->assertStatus(200);

        $thread = WhatsappConversation::where('tenant_id', $this->tenantA->id)->first();
        app(WhatsAppConversationService::class)->takeOver($thread, $this->merchantA);

        $suspended = $this->aiExecutionCount();
        $this->signedPost($this->payload('wamid.RS2'))->assertStatus(200);
        $this->assertSame($suspended, $this->aiExecutionCount()); // still suspended

        $this->actingAs($this->merchantA, 'web')
            ->postJson('/user/whatsapp/conversations/'.$thread->id.'/resume')
            ->assertStatus(200)
            ->assertJsonPath('status', 'AI_RESUMED');

        $this->signedPost($this->payload('wamid.RS3'))->assertStatus(200);
        $this->assertGreaterThan($suspended, $this->aiExecutionCount()); // AI back
    }

    public function test_handoff_tool_suspends_future_ai_replies(): void
    {
        $this->signedPost($this->payload('wamid.HO1'))->assertStatus(200);

        $thread = WhatsappConversation::where('tenant_id', $this->tenantA->id)->first();
        $before = $this->aiExecutionCount();

        $result = app(ToolRegistry::class)->execute(
            new ToolContext($this->tenantA, 'whatsapp-commerce-worker'),
            'request_human_handoff',
            ['phone' => $this->customer, 'reason' => 'Customer asked for a human.']
        );

        $this->assertTrue($result['success']);
        $this->assertEquals(WhatsappConversation::STATUS_HUMAN_REQUESTED, $thread->refresh()->status);

        // Next inbound message: recorded, but no AI execution.
        $this->signedPost($this->payload('wamid.HO2', text: 'Still waiting...'))->assertStatus(200);
        $this->assertSame($before, $this->aiExecutionCount());
    }

    // ------------------------------------------------------------------
    // Merchant endpoints — tenant isolation + safe projections
    // ------------------------------------------------------------------

    public function test_conversation_endpoints_are_tenant_scoped(): void
    {
        $this->signedPost($this->payload('wamid.ISO1'))->assertStatus(200);
        $threadA = WhatsappConversation::where('tenant_id', $this->tenantA->id)->first();

        // Tenant B merchant cannot see tenant A's thread or take it over.
        $this->actingAs($this->merchantB, 'web')
            ->postJson('/user/whatsapp/conversations/'.$threadA->id.'/takeover')
            ->assertStatus(404);

        $this->actingAs($this->merchantB, 'web')
            ->getJson('/user/whatsapp/conversations')
            ->assertStatus(200)
            ->assertJsonMissing(['external_customer_phone' => $this->customer]);

        // Settings index shows only the caller's own connection (masked).
        $index = $this->actingAs($this->merchantB, 'web')
            ->getJson('/user/whatsapp')
            ->assertStatus(200)
            ->json();

        $this->assertCount(1, $index['connections']);
        $this->assertEquals($this->phoneB, $index['connections'][0]['phone_id']);
        $this->assertStringNotContainsString('tenant-b-webhook-secret', json_encode($index));

        // Tenant A merchant can take over their own thread.
        $this->actingAs($this->merchantA, 'web')
            ->postJson('/user/whatsapp/conversations/'.$threadA->id.'/takeover')
            ->assertStatus(200);
    }

    public function test_whatsapp_secrets_are_encrypted_at_rest(): void
    {
        $rawKey = DB::table('tenant_whatsapp_settings')->where('id', $this->connA->id)->value('api_key');
        $this->assertStringStartsWith('enc2:', (string) $rawKey);
        $this->assertStringNotContainsString('tenant-a-webhook-secret', (string) $rawKey);
        // Model accessor decrypts transparently (webhook HMAC relies on it).
        $this->assertEquals('tenant-a-webhook-secret', $this->connA->fresh()->api_key);

        $rawToken = DB::table('connected_websites')
            ->where('tenant_id', $this->tenantA->id)
            ->value('whatsapp_access_token');
        $this->assertStringStartsWith('enc2:', (string) $rawToken);
        $this->assertStringNotContainsString('site-a-token', (string) $rawToken);
    }

    public function test_connect_disconnect_and_ai_preferences_endpoints(): void
    {
        // Connect updates the connection and encrypts the new secret.
        $this->actingAs($this->merchantA, 'web')->postJson('/user/whatsapp/connect', [
            'phone_id' => $this->phoneA,
            'api_key' => 'rotated-secret-value',
            'waba_id' => 'WABA-NEW',
        ])->assertStatus(200);

        $fresh = $this->connA->fresh();
        $this->assertEquals('rotated-secret-value', $fresh->api_key);
        $this->assertTrue($fresh->is_connected);
        $this->assertStringStartsWith('enc2:', (string) DB::table('tenant_whatsapp_settings')
            ->where('id', $fresh->id)->value('api_key'));

        // AI preference off disables the worker for this tenant.
        $this->actingAs($this->merchantA, 'web')->postJson('/user/whatsapp/ai', [
            'ai_enabled' => false,
            'handoff_policy' => 'human_only',
        ])->assertStatus(200);

        $fresh = $fresh->refresh();
        $this->assertFalse((bool) $fresh->ai_enabled);
        $this->assertEquals('human_only', $fresh->handoff_policy);
        $this->assertEquals(
            WorkerSettingsService::MODE_DISABLED,
            app(WorkerSettingsService::class)->modeFor($this->tenantA, 'whatsapp-commerce-worker')
        );

        // Disconnect wipes secrets; the webhook then refuses the delivery.
        $this->actingAs($this->merchantA, 'web')->postJson('/user/whatsapp/disconnect')
            ->assertStatus(200);

        $fresh = $fresh->refresh();
        $this->assertFalse((bool) $fresh->is_connected);
        $this->assertNull($fresh->api_key);
        $this->assertNull($fresh->access_token);
        $this->assertEquals('unsubscribed', $fresh->webhook_status);

        config(['services.whatsapp.app_secret' => null]);
        $this->signedPost($this->payload('wamid.AFTER-DISCONNECT'))->assertStatus(401);
        $this->assertSame(0, WhatsappConversation::count());
    }

    // ------------------------------------------------------------------
    // Queued dispatch, checkout states, summaries, multi-number
    // ------------------------------------------------------------------

    public function test_ai_dispatch_goes_through_the_queue_job(): void
    {
        Bus::fake();

        $this->signedPost($this->payload('wamid.Q1'))->assertStatus(200);

        Bus::assertDispatched(ProcessWhatsAppInbound::class, function ($job) {
            return $job->tenant->id === $this->tenantA->id
                && $job->payload['message_id'] === 'wamid.Q1'
                && $job->payload['action'] === 'auto-respond';
        });

        // Persistence still happens synchronously in the webhook request.
        $this->assertSame(1, WhatsappConversation::where('tenant_id', $this->tenantA->id)->count());
        $this->assertSame(
            1,
            DB::table('sales_conversations')->where('metadata->message_id', 'wamid.Q1')->count()
        );
    }

    public function test_checkout_states_flow_through_thread(): void
    {
        $customer = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'WA Buyer',
            'email' => 'wa-buyer-'.uniqid().'@example.com',
            'phone' => $this->customer,
            'password' => bcrypt('secret'),
        ]);

        $product = Product::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'SaaS Sneakers',
            'slug' => 'saas-sneakers-'.uniqid(),
            'price' => 150,
            'stock' => 5,
            'in_stock' => true,
            'status' => 'active',
        ]);

        // Establish the thread for this customer.
        $this->signedPost($this->payload('wamid.CK1'))->assertStatus(200);
        $thread = WhatsappConversation::where('tenant_id', $this->tenantA->id)->first();
        $this->assertEquals(WhatsappConversation::STATUS_AI_ACTIVE, $thread->status);

        // Conversation identity comes from the server (ToolContext), never args.
        $ctx = new ToolContext($this->tenantA, 'whatsapp-commerce-worker', null, 'corr-ck', null, $this->customer);
        $registry = app(ToolRegistry::class);

        $add = $registry->execute($ctx, 'add_to_cart', [
            'user_id' => $customer->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);
        $this->assertTrue($add['success'], json_encode($add));

        $checkout = $registry->execute($ctx, 'create_checkout', ['user_id' => $customer->id]);
        $this->assertTrue($checkout['success'], json_encode($checkout));
        $this->assertEquals(WhatsappConversation::STATUS_CHECKOUT_PENDING, $thread->refresh()->status);

        $confirm = $registry->execute($ctx, 'confirm_checkout', [
            'checkout_id' => $checkout['data']['checkout_id'],
            'customer_confirmed' => true,
        ]);
        $this->assertTrue($confirm['success'], json_encode($confirm));
        $this->assertEquals(WhatsappConversation::STATUS_ORDER_COMPLETED, $thread->refresh()->status);

        // Commerce remains authoritative + single order: a duplicate confirm
        // creates NO second order and the thread stays ORDER_COMPLETED.
        $second = $registry->execute($ctx, 'confirm_checkout', [
            'checkout_id' => $checkout['data']['checkout_id'],
            'customer_confirmed' => true,
        ]);
        $this->assertTrue($second['success']);
        $this->assertSame(1, DB::table('orders')->where('tenant_id', $this->tenantA->id)->count());
        $this->assertEquals(WhatsappConversation::STATUS_ORDER_COMPLETED, $thread->refresh()->status);
    }

    public function test_summary_is_generated_after_inbound_threshold(): void
    {
        config(['ai-workforce.whatsapp.summary_min_new_inbound' => 5]);

        // Establish the thread, then seed 4 historical inbound messages.
        $this->signedPost($this->payload('wamid.SUM0'))->assertStatus(200);
        $thread = WhatsappConversation::where('tenant_id', $this->tenantA->id)->first();

        for ($i = 1; $i <= 4; $i++) {
            DB::table('sales_conversations')->insert([
                'conversation_id' => 'wa_sum_'.$i,
                'tenant_id' => $this->tenantA->id,
                'channel' => 'whatsapp',
                'message' => 'Historical customer message '.$i,
                'metadata' => json_encode([
                    'direction' => 'inbound',
                    'phone' => $this->customer,
                    'message_id' => 'wamid.SUM'.$i,
                ]),
                'created_at' => now()->subMinutes(10 - $i),
            ]);
        }

        $this->assertNull($thread->summary);

        // 5th inbound (the webhook's own message) crosses the threshold —
        // the worker refreshes the summary after the governed reply.
        $this->signedPost($this->payload('wamid.SUM5', text: 'And one more question...'))->assertStatus(200);

        $thread->refresh();
        $this->assertNotNull($thread->summary);
        $this->assertNotSame('', $thread->summary);
        $this->assertNotNull($thread->summary_generated_at);
    }

    public function test_multi_number_connect_route_and_scoped_disconnect(): void
    {
        // A second number for tenant A becomes its own connection row.
        $this->actingAs($this->merchantA, 'web')->postJson('/user/whatsapp/connect', [
            'phone_id' => '333333333333333',
            'api_key' => 'second-number-secret',
            'display_name' => 'Second Number',
        ])->assertStatus(200);

        $this->assertSame(2, $this->tenantA->whatsappConnections()->count());
        $second = $this->tenantA->whatsappConnections()->where('phone_id', '333333333333333')->first();
        $this->assertNotNull($second);

        // Webhook for the second number routes to ITS connection.
        $this->signedPost($this->payload('wamid.MN1', phoneId: '333333333333333'), 'second-number-secret')
            ->assertStatus(200);
        $thread2 = WhatsappConversation::where('tenant_id', $this->tenantA->id)
            ->where('tenant_whatsapp_settings_id', $second->id)
            ->first();
        $this->assertNotNull($thread2);

        // Disconnect ONLY the first connection, by id (tenant-scoped).
        $this->actingAs($this->merchantA, 'web')
            ->postJson('/user/whatsapp/disconnect/'.$this->connA->id)
            ->assertStatus(200);

        $this->assertFalse((bool) $this->connA->fresh()->is_connected);
        $this->assertTrue((bool) $second->fresh()->is_connected);

        // The disconnected number's webhook is now refused (secrets wiped)…
        $this->signedPost($this->payload('wamid.MN2'))->assertStatus(401);
        // …while the second number keeps working.
        $this->signedPost($this->payload('wamid.MN3', phoneId: '333333333333333'), 'second-number-secret')
            ->assertStatus(200);

        // Tenant B cannot disconnect tenant A's second connection.
        $this->actingAs($this->merchantB, 'web')
            ->postJson('/user/whatsapp/disconnect/'.$second->id)
            ->assertStatus(404);
        $this->assertTrue((bool) $second->fresh()->is_connected);
    }
}
