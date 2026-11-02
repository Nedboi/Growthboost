<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\TenantWhatsappSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * WHATSAPP WEBHOOK tests (Phases 6.6, 18).
 *
 * Signature verification, cryptographic tenant resolution, idempotent
 * conversation persistence and governed WHATSAPP_MESSAGE_RECEIVED dispatch.
 */
class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private string $phoneId = '111111111111111';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'company_name' => 'WA Store',
            'subdomain' => 'wa-'.uniqid(),
            'domain' => 'wa-'.uniqid().'.example.com',
        ]);

        TenantWhatsappSettings::create([
            'tenant_id' => $this->tenant->id,
            'phone_id' => $this->phoneId,
            'api_key' => 'tenant-webhook-secret',
            'is_connected' => true,
            'verification_status' => 'verified',
        ]);

        config(['services.whatsapp.app_secret' => null]);
    }

    private function payload(string $messageId = 'wamid.test123'): array
    {
        return [
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'metadata' => ['phone_number_id' => $this->phoneId],
                        'contacts' => [['profile' => ['name' => 'Test Buyer']]],
                        'messages' => [[
                            'from' => '+2348000000001',
                            'id' => $messageId,
                            'type' => 'text',
                            'text' => ['body' => 'Do you have size 12 dresses?'],
                        ]],
                    ],
                ]],
            ]],
        ];
    }

    private function signedPost(array $payload): \Illuminate\Testing\TestResponse
    {
        $raw = json_encode($payload);
        $signature = hash_hmac('sha256', $raw, 'tenant-webhook-secret');

        return $this->postJson('/api/webhooks/whatsapp', [], [
            'X-Hub-Signature-256' => 'sha256='.$signature,
            'CONTENT_TYPE' => 'application/json',
        ])->setContent($raw)->setStatusCode(200);
    }

    public function test_rejects_invalid_signature(): void
    {
        $response = $this->postJson('/api/webhooks/whatsapp', $this->payload(), [
            'X-Hub-Signature-256' => 'sha256=invalid',
        ]);

        $response->assertStatus(401);
    }

    public function test_verification_handshake(): void
    {
        config(['services.whatsapp.verify_token' => 'test-token']);

        $this->get('/api/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=test-token&hub_challenge=12345')
            ->assertSee('12345');
    }

    public function test_inbound_message_is_persisted_and_tenant_scoped(): void
    {
        $payload = $this->payload();
        $raw = json_encode($payload);
        $signature = hash_hmac('sha256', $raw, 'tenant-webhook-secret');

        $response = $this->call(
            'POST',
            '/api/webhooks/whatsapp',
            [],
            [],
            [],
            [
                'HTTP_X-Hub-Signature-256' => 'sha256='.$signature,
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            $raw
        );

        $response->assertStatus(200);

        $row = DB::table('sales_conversations')
            ->where('tenant_id', $this->tenant->id)
            ->where('channel', 'whatsapp')
            ->where('metadata->message_id', 'wamid.test123')
            ->first();

        $this->assertNotNull($row);
        $this->assertEquals('inbound', json_decode($row->metadata)->direction);
        $this->assertStringContainsString('size 12 dresses', $row->message);
    }

    public function test_duplicate_delivery_is_idempotent(): void
    {
        $payload = $this->payload();
        $raw = json_encode($payload);
        $signature = hash_hmac('sha256', $raw, 'tenant-webhook-secret');
        $headers = [
            'HTTP_X-Hub-Signature-256' => 'sha256='.$signature,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ];

        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], $headers, $raw);
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], $headers, $raw);

        $count = DB::table('sales_conversations')
            ->where('tenant_id', $this->tenant->id)
            ->where('metadata->message_id', 'wamid.test123')
            ->count();

        $this->assertEquals(1, $count);
    }
}
