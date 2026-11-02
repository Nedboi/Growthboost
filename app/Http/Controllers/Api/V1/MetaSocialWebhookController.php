<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\SyncSingleSocialAccountJob;
use App\Models\SocialAccount;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Meta (Instagram + Facebook Page) webhook — Phase 3.
 *
 * Mirrors WhatsApp: NOT behind sanctum; every request authenticated by the
 * Meta handshake (GET hub.challenge + verify token) or HMAC signature
 * (POST X-Hub-Signature-256 over RAW body with app secret).
 * Tenant resolved server-side from social_accounts.account_id — never from
 * payload tenant identifiers. No AI work in-request: matches get a
 * targeted SyncSingleSocialAccountJob; hourly pull stays the fallback.
 */
class MetaSocialWebhookController extends Controller
{
    public function verify(Request $request): mixed
    {
        $platform = strtolower((string) $request->query('platform', 'instagram'));

        $verifyToken = (string) config("services.social_webhook.{$platform}.verify_token", '');

        if ($verifyToken === '') {
            return response()->json(['error' => 'Webhook not configured'], 503);
        }

        if ($request->query('hub_mode') === 'subscribe'
            && hash_equals($verifyToken, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)
                ->header('Content-Type', 'text/plain');
        }

        return response()->json(['error' => 'Verification failed'], 403);
    }

    public function receive(Request $request): JsonResponse
    {
        $raw = $request->getContent();

        $platform = $this->detectPlatform($raw);

        if (! $this->signatureValid($request, $raw, $platform)) {
            Log::channel('ai')->warning('Meta social webhook signature rejected', [
                'ip' => $request->ip(),
                'platform' => $platform,
            ]);

            return response()->json(['error' => 'Invalid signature'], 401);
        }

        $payload = json_decode($raw, true);

        if (! is_array($payload)) {
            return response()->json(['error' => 'Invalid payload'], 400);
        }

        $dispatched = $this->dispatchForEntries($payload, $platform);

        return response()->json(['status' => 'ok', 'dispatched' => $dispatched]);
    }

    protected function detectPlatform(string $raw): string
    {
        $object = strtolower((string) (json_decode($raw, true)['object'] ?? ''));

        return match ($object) {
            'page' => 'facebook',
            'instagram' => 'instagram',
            default => strtolower((string) request()->query('platform', 'instagram')),
        };
    }

    protected function signatureValid(Request $request, string $raw, string $platform): bool
    {
        $given = (string) $request->header('X-Hub-Signature-256', '');

        if ($given === '' || $raw === '') {
            return false;
        }

        $given = str_starts_with($given, 'sha256=') ? substr($given, 7) : $given;

        $secrets = array_filter([
            (string) config("services.social_webhook.{$platform}.app_secret", ''),
            (string) config('services.whatsapp.app_secret', ''),
        ]);

        foreach ($secrets as $secret) {
            if (hash_equals(hash_hmac('sha256', $raw, $secret), $given)) {
                return true;
            }
        }

        return false;
    }

    protected function dispatchForEntries(array $payload, string $platform): int
    {
        $count = 0;

        foreach ($payload['entry'] ?? [] as $entry) {
            $remoteId = (string) ($entry['id'] ?? '');

            if ($remoteId === '') {
                continue;
            }

            // IG events arrive per-IGSID while connect may store the page or
            // IG id; match account_id first, then known info keys.
            $accounts = SocialAccount::with(['platform', 'tenant'])
                ->where('is_connected', '1')
                ->whereHas('platform', fn ($q) => $q->where('slug', $platform))
                ->where(function ($q) use ($remoteId) {
                    $q->where('account_id', $remoteId)
                        ->orWhereJsonContains('account_information->ig_id', $remoteId)
                        ->orWhereJsonContains('account_information->page_id', $remoteId);
                })
                ->get();

            foreach ($accounts as $account) {
                $tenant = $account->tenant;

                if (! $tenant instanceof Tenant) {
                    continue;
                }

                SyncSingleSocialAccountJob::dispatch($tenant, (int) $account->id, $platform);
                $count++;

                Log::channel('ai')->info('Meta social webhook dispatched sync', [
                    'tenant_id' => $tenant->id,
                    'social_account_id' => $account->id,
                    'platform' => $platform,
                ]);
            }

            if ($accounts->isEmpty()) {
                Log::channel('ai')->info('Meta social webhook for unknown account', [
                    'remote_id' => $remoteId,
                    'platform' => $platform,
                ]);
            }
        }

        return $count;
    }
}


