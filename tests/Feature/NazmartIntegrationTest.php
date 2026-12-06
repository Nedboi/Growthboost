<?php

namespace Tests\Feature;

use App\Models\Nazmart\NazmartIdentityLink;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Nazmart\NazmartClient;
use App\Services\Nazmart\NazmartClientException;
use App\Services\Nazmart\NazmartIntegrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NazmartIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'nazmart.enabled' => true,
            'nazmart.base_url' => 'http://nazmart.test',
            'nazmart.client_id' => 'growthboost',
            'nazmart.signing_secret' => 'test-secret',
            'nazmart.retries.max' => 0,
            'nazmart.product_post_enabled' => true,
        ]);
    }

    private function makeUser(string $email = 'merchant@example.com'): array
    {
        $tenant = Tenant::create([
            'company_name' => 'Naz Test Co',
            'subdomain' => 'naz-test-' . uniqid(),
        ]);

        $user = User::create([
            'name' => 'Naz Merchant',
            'email' => $email,
            'password' => 'secret-password',
            'tenant_id' => $tenant->id,
        ]);

        return [$user, $tenant];
    }

    // ---------------------------------------------------------------
    // Phase 1: boundary — signing, idempotency, structured errors
    // ---------------------------------------------------------------

    public function test_client_signs_requests_with_hmac_headers(): void
    {
        $captured = null;

        Http::fake(function ($request) use (&$captured) {
            $captured = $request;

            return Http::response(['success' => true, 'data' => ['nazmart_user_id' => 55, 'status' => 'linked', 'created' => true]], 201);
        });

        $client = app(NazmartClient::class);
        $client->provisionAccount(9, 'a@example.com', 'A', 'identity:9');

        $this->assertNotNull($captured);

        $timestamp = $captured->header('X-Gb-Timestamp')[0] ?? null;
        $nonce = $captured->header('X-Gb-Nonce')[0] ?? null;
        $signature = $captured->header('X-Gb-Signature')[0] ?? null;

        $this->assertSame('growthboost', $captured->header('X-Gb-Client-Id')[0] ?? null);
        $this->assertNotEmpty($timestamp);
        $this->assertNotEmpty($nonce);
        $this->assertNotEmpty($signature);

        $payload = "POST\n/api/integration/v1/accounts/provision\n{$timestamp}\n{$nonce}\n" . hash('sha256', $captured->body());
        $this->assertSame(hash_hmac('sha256', $payload, 'test-secret'), $signature);

        $this->assertNotEmpty($captured->header('X-Gb-Correlation-Id')[0] ?? null);
        $this->assertSame('identity:9', $captured->header('X-Gb-Idempotency-Key')[0] ?? null);
    }

    public function test_mutations_without_idempotency_key_are_rejected_client_side(): void
    {
        Http::fake();
        $client = app(NazmartClient::class);

        $this->expectException(NazmartClientException::class);
        $this->expectExceptionMessageMatches('/idempotency/i');

        $client->createStore(1, 1, 'a@example.com', 'A', null, 'Business Name', 'shop', null, null, '');
    }

    public function test_structured_error_is_raised_for_api_failures(): void
    {
        Http::fake([
            'http://nazmart.test/api/integration/v1/*' => Http::response([
                'success' => false,
                'error' => ['code' => 'subdomain_taken', 'message' => 'Conflict'],
            ], 409),
        ]);

        $client = app(NazmartClient::class);

        try {
            $client->provisionAccount(9, 'a@example.com', 'A', 'identity:9');
            $this->fail('Expected NazmartClientException');
        } catch (NazmartClientException $e) {
            $this->assertSame(409, $e->status);
        } catch (NazmartClientException $e) {
            $this->assertSame(409, $e->status);
            $this->assertSame('subdomain_taken', $e->errorCode);
            $this->assertFalse($e->isRetryable());
        }
    }

    // ---------------------------------------------------------------
    // Phase 2: identity provisioning + retry semantics
    // ---------------------------------------------------------------

    public function test_identity_provisioning_creates_and_persists_mapping(): void
    {
        [$user] = $this->makeUser();

        Http::fake([
            'http://nazmart.test/api/integration/v1/accounts/provision' => Http::response([
                'success' => true,
                'data' => ['nazmart_user_id' => 77, 'email' => $user->email, 'status' => 'linked', 'created' => true],
            ], 201),
        ]);

        $service = app(NazmartIntegrationService::class);
        $link = $service->provisionIdentityNow($user);

        $this->assertTrue($link->isLinked());
        $this->assertSame(77, (int) $link->nazmart_user_id);

        // Second call is a no-op (already linked) — no further HTTP traffic.
        Http::fake();
        $again = $service->provisionIdentityNow($user);
        $this->assertSame($link->id, $again->id);
        Http::assertNothingSent();
    }

    public function test_identity_provisioning_failure_marks_link_failed_and_is_retryable(): void
    {
        [$user] = $this->makeUser();

        // Sequence: first call fails with 500, retry succeeds with 200.
        Http::fake([
            'http://nazmart.test/api/integration/v1/accounts/provision' => Http::sequence()
                ->push(['success' => false, 'error' => ['code' => 'user_create_failed']], 500)
                ->push(['success' => true, 'data' => ['nazmart_user_id' => 88, 'status' => 'linked']], 200),
        ]);

        $service = app(NazmartIntegrationService::class);

        try {
            $service->provisionIdentityNow($user);
            $this->fail('Expected exception');
        } catch (NazmartClientException $e) {
            // expected
        }

        $link = NazmartIdentityLink::where('user_id', $user->id)->first();
        $this->assertSame(NazmartIdentityLink::STATUS_FAILED, $link->status);
        $this->assertSame('user_create_failed', $link->last_error);

        // Recoverable: a later retry succeeds and flips the state to linked.
        $retried = $service->provisionIdentityNow($user);
        $this->assertTrue($retried->isLinked());
    }
}

