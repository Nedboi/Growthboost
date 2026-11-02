<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Jobs\TikTokMediaSyncJob;
use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Services\SocialSync\Contracts\ProviderException;
use App\Services\SocialSync\Providers\TikTokSocialProvider;
use App\Services\SocialSync\SocialProviderRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * TikTokConnectController
 *
 * Tenant-safe TikTok OAuth connect flow for INBOUND media sync — the same
 * registry/provider/job architecture as InstagramConnectController and
 * FacebookConnectController. Tenant/user are taken from the authenticated
 * session — never from input. Outbound TikTok posting (CoreController
 * /account/tiktok/*, Account\tiktok::send) is untouched.
 */
class TikTokConnectController extends Controller
{
    public function __construct(
        protected SocialProviderRegistry $registry,
    ) {}

    /**
     * Step 1: redirect the merchant to TikTok OAuth (PKCE, Login Kit).
     */
    public function connect(): RedirectResponse
    {
        $user = auth_user('web');
        $platform = MediaPlatform::where('slug', 'tiktok')->active()->integrated()->firstOrFail();

        try {
            /** @var TikTokSocialProvider $provider */
            $provider = $this->registry->get('tiktok');
            $url = $provider->connect($platform, $user);
        } catch (ProviderException $e) {
            return redirect()->route('user.social.account.list', ['platform' => 'tiktok'])
                ->with('error', $e->getMessage());
        }

        return redirect()->away($url);
    }

    /**
     * Step 2: TikTok redirects back here. Exchange the code (PKCE), resolve
     * the viewer identity, persist encrypted credentials, queue the first sync.
     */
    public function callback(Request $request): RedirectResponse
    {
        $user = auth_user('web');
        $platform = MediaPlatform::where('slug', 'tiktok')->firstOrFail();

        try {
            /** @var TikTokSocialProvider $provider */
            $provider = $this->registry->get('tiktok');
            $account = $provider->callback($platform, $user, $request->query());

            // Queue the first sync for this account (queued per tenant/
            // account, incremental after).
            TikTokMediaSyncJob::dispatch($user->tenant, (int) $account->id, 'manual');
        } catch (ProviderException $e) {
            return redirect()->route('user.social.account.list', ['platform' => 'tiktok'])
                ->with('error', $e->getMessage());
        }

        return redirect()->route('user.social.account.list', ['platform' => 'tiktok'])
            ->with(response_status('TikTok connected — first media sync queued.'));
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

        TikTokMediaSyncJob::dispatch($user->tenant, (int) $account->id, 'manual');

        return back()->with(response_status('TikTok media sync queued.'));
    }

    /**
     * Disconnect one tenant-owned account (local state authoritative;
     * provider revokes the granted token best-effort via /v2/oauth/revoke/).
     */
    public function disconnect(SocialAccount $account): RedirectResponse
    {
        $user = auth_user('web');

        if ((int) $account->tenant_id !== (int) $user->tenant_id) {
            abort(404);
        }

        /** @var TikTokSocialProvider $provider */
        $provider = $this->registry->get('tiktok');
        $provider->disconnect($account);

        return redirect()->route('user.social.account.list', ['platform' => 'tiktok'])
            ->with(response_status('TikTok account disconnected.'));
    }

    public function showConnect(): View
    {
        $platform = MediaPlatform::where('slug', 'tiktok')->firstOrFail();

        return view('user.social.account.tiktok-connect', [
            'meta_data' => ['title' => translate('Connect TikTok')],
            'platform' => $platform,
        ]);
    }
}