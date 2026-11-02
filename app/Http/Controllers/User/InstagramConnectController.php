<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Jobs\InstagramMediaSyncJob;
use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Services\SocialSync\Contracts\ProviderException;
use App\Services\SocialSync\Providers\InstagramSocialProvider;
use App\Services\SocialSync\SocialProviderRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * InstagramConnectController
 *
 * Tenant-safe Instagram OAuth connect flow for INBOUND media sync.
 * Tenant/user are taken from the authenticated session — never from input.
 * Outbound posting (SocialAccountController@store/reconnect) is untouched.
 */
class InstagramConnectController extends Controller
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
        $platform = MediaPlatform::where('slug', 'instagram')->active()->integrated()->firstOrFail();

        try {
            /** @var InstagramSocialProvider $provider */
            $provider = $this->registry->get('instagram');
            $url = $provider->connect($platform, $user);
        } catch (ProviderException $e) {
            return redirect()->route('user.social.account.list', ['platform' => 'instagram'])
                ->with('error', $e->getMessage());
        }

        return redirect()->away($url);
    }

    /**
     * Step 2: Meta redirects back here. Exchange, resolve identity,
     * persist encrypted credentials, queue the first sync.
     */
    public function callback(Request $request): RedirectResponse
    {
        $user = auth_user('web');
        $platform = MediaPlatform::where('slug', 'instagram')->firstOrFail();

        try {
            /** @var InstagramSocialProvider $provider */
            $provider = $this->registry->get('instagram');
            $account = $provider->callback($platform, $user, $request->query());

            // Queue the first sync (queued per tenant/account, incremental after).
            InstagramMediaSyncJob::dispatch($user->tenant, (int) $account->id, 'manual');
        } catch (ProviderException $e) {
            return redirect()->route('user.social.account.list', ['platform' => 'instagram'])
                ->with('error', $e->getMessage());
        }

        return redirect()->route('user.social.account.list', ['platform' => 'instagram'])
            ->with(response_status('Instagram connected — first media sync queued.'));
    }

    /**
     * Manual re-sync of one tenant-owned account.
     *
     * NOTE: no injected InstagramSyncService here — SocialMediaProviderInterface
     * has no container binding (the registry resolves providers), so the
     * parameter would fail to resolve and 500 the route. The job wires it.
     */
    public function sync(SocialAccount $account): RedirectResponse
    {
        $user = auth_user('web');

        if ((int) $account->tenant_id !== (int) $user->tenant_id) {
            abort(404);
        }

        InstagramMediaSyncJob::dispatch($user->tenant, (int) $account->id, 'manual');

        return back()->with(response_status('Instagram media sync queued.'));
    }

    /**
     * Disconnect one tenant-owned account (local state authoritative).
     */
    public function disconnect(SocialAccount $account): RedirectResponse
    {
        $user = auth_user('web');

        if ((int) $account->tenant_id !== (int) $user->tenant_id) {
            abort(404);
        }

        /** @var InstagramSocialProvider $provider */
        $provider = $this->registry->get('instagram');
        $provider->disconnect($account);

        return redirect()->route('user.social.account.list', ['platform' => 'instagram'])
            ->with(response_status('Instagram account disconnected.'));
    }

    public function showConnect(): View
    {
        $platform = MediaPlatform::where('slug', 'instagram')->firstOrFail();

        return view('user.social.account.instagram-connect', [
            'meta_data' => ['title' => translate('Connect Instagram')],
            'platform' => $platform,
        ]);
    }
}
