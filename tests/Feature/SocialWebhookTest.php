<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Http\Controllers\Api\V1\MetaSocialWebhookController;
use App\Http\Controllers\Api\V1\TikTokSocialWebhookController;
use Illuminate\Http\Request;

// P1
/**
 * Phase 3 — webhook verification + signature + routing contract.
 *
 * Offline: unknown account ids exercise verify/signature/parse paths
 * without HTTP to Meta/TikTok or DB writes beyond the tenants created
 * by RefreshDatabase scaffolding.
 */
class SocialWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_meta_verify_handshake(): void
    {
        config(['services.social_webhook.instagram.verify_token' => 'tok123']);
        $c = new MetaSocialWebhookController();

        $ok = Request::create('/x?platform=instagram&hub_mode=subscribe&hub_verify_token=tok123&hub_challenge=CHAL', 'GET');
        $resp = $c->verify($ok);
        $this->assertSame(200, $resp->getStatusCode());
        $this->assertSame('CHAL', $resp->getContent());

        $bad = Request::create('/x?platform=instagram&hub_mode=subscribe&hub_verify_token=no&hub_challenge=CHAL', 'GET');
        $this->assertSame(403, $c->verify($bad)->getStatusCode());

        config(['services.social_webhook.instagram.verify_token' => '']);
        $unconf = Request::create('/x?platform=instagram&hub_mode=subscribe&hub_verify_token=x&hub_challenge=C', 'GET');
        $this->assertSame(503, $c->verify($unconf)->getStatusCode());
    }

    public function test_meta_receive_signature_and_dispatch_contract(): void
    {
        config(['services.social_webhook.instagram.app_secret' => 's3cret']);
        config(['services.whatsapp.app_secret' => 'other']);
        $c = new MetaSocialWebhookController();

        $raw = json_encode(['object' => 'instagram', 'entry' => [['id' => 'no_such_account_xyz']]]);
        $sig = 'sha256='.hash_hmac('sha256', $raw, 's3cret');
        $req = Request::create('/x', 'POST', [], [], [], ['HTTP_X-Hub-Signature-256' => $sig], $raw);
        $resp = $c->receive($req);
        $this->assertSame(200, $resp->getStatusCode());
        $this->assertSame(0, json_decode($resp->getContent(), true)['dispatched']);

        $bad = Request::create('/x', 'POST', [], [], [], ['HTTP_X-Hub-Signature-256' => 'sha256=deadbeef'], $raw);
        $this->assertSame(401, $c->receive($bad)->getStatusCode());
    }

    public function test_tiktok_receive_contract(): void
    {
        $c = new TikTokSocialWebhookController();

        config(['services.social_webhook.tiktok.client_secret' => '']);
        $req = Request::create('/x', 'POST', [], [], [], [], json_encode(['open_id' => 'no_such_creator']));
        $resp = $c->receive($req);
        $this->assertSame(200, $resp->getStatusCode());
        $this->assertSame(0, json_decode($resp->getContent(), true)['dispatched']);

        config(['services.social_webhook.tiktok.client_secret' => 'ttsecret']);
        $raw = json_encode(['open_id' => 'no_such_creator']);
        $ok = Request::create('/x', 'POST', [], [], [], ['HTTP_X-TikTok-Signature' => hash_hmac('sha256', $raw, 'ttsecret')], $raw);
        $this->assertSame(200, $c->receive($ok)->getStatusCode());

        $bad = Request::create('/x', 'POST', [], [], [], ['HTTP_X-TikTok-Signature' => 'nope'], $raw);
        $this->assertSame(401, $c->receive($bad)->getStatusCode());
    }
}

