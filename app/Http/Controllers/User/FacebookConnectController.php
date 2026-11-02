<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Jobs\FacebookMediaSyncJob;
use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Services\SocialSync\Contracts\ProviderException;
use App\Services\SocialSync\Providers\FacebookSocialProvider;
use App\Services\SocialSync\SocialProviderRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * FacebookConnectController
 *
 * Tenant-safe Facebook OAuth connect flow for INBOUND media sync — the
 * same registry/provider/job architecture as InstagramConnectController.
 * Tenant/user are taken from the authenticated session — never from input.
 * Outbound Facebook posting (SocialAccountController@store/reconnect,
 * Account\facebook) is untouched.
 */
class FacebookConnectController extends Controller
{
    public function __construct(
        protected SocialProviderRegistry $registry,
    ) {}

    /**
     * Step 1: redirect the merchant to Meta OAuth.
     */
    public function connect(): RedirectResponse
    {
        $user = auth_user('web');
        $platform = MediaPlatform::where('slug', 'facebook')->active()->integrated()->firstOrFail();

        try {
            /** @var FacebookSocialProvider $provider */
            $provider = $this->registry->get('facebook');
            $url = $provider->connect($platform, $user);
        } catch (ProviderException $e) {
            return redirect()->route('user.social.account.list', ['platform' => 'facebook'])
                ->with('error', $e->getMessage());
        }

        return redirect()->away($url);
    }

    /**
     * Step 2: Meta redirects back here. Exchange, resolve the authorized
     * Pages, persist encrypted credentials, queue the first syncs.
     */
    public function callback(Request $request): RedirectResponse
    {
        $user = auth_user('web');
        $platform = MediaPlatform::where('slug', 'facebook')->firstOrFail();

        try {
            /** @var FacebookSocialProvider $provider */
            $provider = $this->registry->get('facebook');
            $account = $provider->callback($platform, $user, $request->query());

            // Queue the first sync for the primary Page (queued per
            // tenant/account, incremental after).
            FacebookMediaSyncJob::dispatch($user->tenant, (int) $account->id, 'manual');

            // One handshake can authorize several Pages (one SocialAccount
            // each) — queue their first sync too.
            SocialAccount::query()
                ->where('id', '!=', $account->id)
                ->where('platform_id', $platform->id)
                ->where('user_id', $user->id)
                ->connected()
                ->whereNull('last_synced_at')
                ->get()
                ->each(fn (SocialAccount $extra) => FacebookMediaSyncJob::dispatch($user->tenant, (int) $extra->id, 'manual'));
        } catch (ProviderException $e) {
            return redirect()->route('user.social.account.list', ['platform' => 'facebook'])
                ->with('error', $e->getMessage());
        }

        return redirect()->route('user.social.account.list', ['platform' => 'facebook'])
            ->with(response_status('Facebook connected — first media sync queued.'));
    }

    /**
     * Manual re-sync of one tenant-owned account.
     */
    public function sync(SocialAccount $account): RedirectResponse
    {
        $user = auth_user('web');

        if ((int) $account->tenant_id !== (int) $user->tenant_id) {
            abort(404);
        }

        FacebookMediaSyncJob::dispatch($user->tenant, (int) $account->id, 'manual');

        return back()->with(response_status('Facebook media sync queued.'));
    }

    /**
     * Disconnect one tenant-owned account (local state authoritative;
     * provider revokes the granted permissions best-effort).
     */
    public function disconnect(SocialAccount $account): RedirectResponse
    {
        $user = auth_user('web');

        if ((int) $account->tenant_id !== (int) $user->tenant_id) {
            abort(404);
        }

        /** @var FacebookSocialProvider $provider */
        $provider = $this->registry->get('facebook');
        $provider->disconnect($account);

        return redirect()->route('user.social.account.list', ['platform' => 'facebook'])
            ->with(response_status('Facebook account disconnected.'));
    }

    public function showConnect(): View
    {
        $platform = MediaPlatform::where('slug', 'facebook')->firstOrFail();

        return view('user.social.account.facebook-connect', [
            'meta_data' => ['title' => translate('Connect Facebook')],
            'platform' => $platform,
        ]);
    }

    /**
     * Facebook Data Deletion Callback.
     * Required by Facebook App Review: when a user deletes their Facebook
     * account, Facebook POSTs a signed_request to this endpoint so the app
     * can erase the corresponding user data. Register the full URL in the
     * Facebook App Dashboard under Settings → Advanced →
     * "Data Deletion Callback URL".
     */
    public function deletionCallback(Request $request, ?string $fbUserId = null): JsonResponse
    {
        $signedRequest = $request->input('signed_request');
        $resolvedFbUserId = $fbUserId;

        if ($signedRequest && $request->has('signed_request')) {
            $resolvedFbUserId = $this->parseFacebookSignedRequest($signedRequest)['user_id'] ?? $fbUserId;
        }

        if ($resolvedFbUserId) {
            SocialAccount::where('platform_id', MediaPlatform::where('slug', 'facebook')->value('id'))
                ->where('account_id', $resolvedFbUserId)
                ->delete();
        }

        $checkUrl = route('user.social.facebook.deletion.status', ['fbUserId' => $resolvedFbUserId ?? '0']);

        return response()->json([
            'url' => $checkUrl,
            'confirmation_code' => now()->timestamp,
        ]);
    }

    public function deletionStatus(string $fbUserId): JsonResponse
    {
        $exists = SocialAccount::where('platform_id', MediaPlatform::where('slug', 'facebook')->value('id'))
            ->where('account_id', $fbUserId)
            ->exists();

        return response()->json([
            'alright' => !$exists,
        ]);
    }

    protected function parseFacebookSignedRequest(string $signedRequest): array
    {
        $parts = explode('.', $signedRequest);
        if (count($parts) < 2) {
            return [];
        }
        $data = json_decode(base64_decode(strtr($parts[0], '-_', '+/')), true);
        return is_array($data) ? $data : [];
    }
}
