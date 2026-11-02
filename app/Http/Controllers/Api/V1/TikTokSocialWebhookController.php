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
 * TikTok social webhook — Phase 3.
 *
 * TikTok sends event callbacks (video publish status etc.) to the URL
 * registered in the app dashboard. Payloads are authenticated with the
 * client secret signature when configured; tenant is resolved server-side
 * from the creator open_id -> social_accounts.account_id (union-aware).
 * Same contract as Meta: fast ACK, targeted job per matched account,
 * hourly pull stays the fallback.
 */
class TikTokSocialWebhookController extends Controller
{
    public function receive(Request $request): JsonResponse
    {
        $raw = $request->getContent();
        $payload = json_decode($raw, true);

        if (! is_array($payload)) {
            return response()->json(['error' => 'Invalid payload'], 400);
        }

        if (! $this->signatureValid($request, $raw)) {
            Log::channel('ai')->warning('TikTok social webhook signature rejected', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['error' => 'Invalid signature'], 401);
        }

        $dispatched = 0;

        foreach ($this->extractOpenIds($payload) as $openId) {
            $accounts = SocialAccount::with(['platform', 'tenant'])
                ->where('is_connected', '1')
                ->whereHas('platform', fn ($q) => $q->where('slug', 'tiktok'))
                ->where(function ($q) use ($openId) {
                    $q->where('account_id', $openId)
                        ->orWhereJsonContains('account_information->open_id', $openId)
                        ->orWhereJsonContains('account_information->union_id', $openId);
                })
                ->get();

            foreach ($accounts as $account) {
                $tenant = $account->tenant;

                if (! $tenant instanceof Tenant) {
                    continue;
                }

                SyncSingleSocialAccountJob::dispatch($tenant, (int) $account->id, 'tiktok');
                $dispatched++;
            }

            if ($accounts->isEmpty()) {
                Log::channel('ai')->info('TikTok social webhook for unknown creator', [
                    'open_id' => mb_substr($openId, 0, 8).'…',
                ]);
            }
        }

        return response()->json(['status' => 'ok', 'dispatched' => $dispatched]);
    }

    /**
     * TikTok signs callbacks with the client secret. When no secret is
     * configured we accept-and-log (permissive) so merchants can still use
     * the hourly pull; with a secret configured, mismatch => 401.
     */
    protected function signatureValid(Request $request, string $raw): bool
    {
        $secret = (string) config('services.social_webhook.tiktok.client_secret', '');

        if ($secret === '') {
            return true;
        }

        $given = (string) ($request->header('X-TikTok-Signature', $request->header('Authorization', '')));

        if ($given === '' || $raw === '') {
            return false;
        }

        $given = preg_replace('/^(sha256=|Bearer\s+)/i', '', $given);

        return hash_equals(hash_hmac('sha256', $raw, $secret), strtolower(trim($given)));
    }

    /**
     * @return string[]
     */
    protected function extractOpenIds(array $payload): array
    {
        $ids = [];

        $candidates = [
            $payload['open_id'] ?? null,
            $payload['creator_open_id'] ?? null,
            $payload['data']['open_id'] ?? null,
            $payload['event']['open_id'] ?? null,
        ];

        foreach ($candidates as $id) {
            if (is_string($id) && $id !== '') {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }
}

