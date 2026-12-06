<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Nazmart\NazmartStoreLink;
use App\Services\Nazmart\NazmartClientException;
use App\Services\Nazmart\NazmartIntegrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * GrowthBoost-side "Stores / Websites" area for the Nazmart integration.
 * All data comes from the Nazmart API (or its recorded state) — nothing is
 * fabricated locally. Ownership is enforced server-side on every action.
 */
class NazmartStoreController extends Controller
{
    protected $user;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->user = auth_user('web');

            return $next($request);
        });
    }

    public function index(NazmartIntegrationService $service): View|RedirectResponse
    {
        if (! $service->isConfigured()) {
            return back()->with(response_status(translate('Nazmart integration is not configured.'), 'error'));
        }

        $stores = NazmartStoreLink::where('tenant_id', $this->user->tenant_id)
            ->where('user_id', $this->user->id)
            ->latest()
            ->get();

        // Account-identity onboarding state (Phase 2 UX requirement).
        $identityLink = \App\Models\Nazmart\NazmartIdentityLink::where('user_id', $this->user->id)->first();

        return view('user.nazmart.stores', [
            'meta_data' => $this->metaData(['title' => translate('My Stores')]),
            'stores' => $stores,
            'identityLink' => $identityLink,
        ]);
    }

    public function create(NazmartIntegrationService $service): View|RedirectResponse
    {
        if (! $service->isConfigured()) {
            return back()->with(response_status(translate('Nazmart integration is not configured.'), 'error'));
        }

        if (! $this->user->tenant_id) {
            return back()->with(response_status(translate('A business workspace is required before creating a store.'), 'error'));
        }

        // Subscription gate: active subscription required before store creation.
        $tenant = $this->user->tenant;
        if (! $tenant || ! $tenant->hasActiveSubscription()) {
            return redirect()->route('plan')
                ->with('warning', translate('You need an active subscription before creating a store. Please choose a plan first.'));
        }

        // Store creation requires payment first — redirect to the payment page.
        return redirect()->route('store.payment.create');
    }

    public function store(Request $request, NazmartIntegrationService $service): RedirectResponse
    {
        // Guard: store creation must be preceded by a paid store_creation payment log.
        $paidStorePayment = \App\Models\PaymentLog::with(['method', 'currency'])
            ->where('user_id', $this->user->id)
            ->where('status', \App\Enums\DepositStatus::value('PAID', true))
            ->whereRaw("JSON_EXTRACT(custom_data, '$.type') = 'store_creation'")
            ->where('notes', 'like', '%Store Creation:%')
            ->latest()
            ->first();

        if (! $paidStorePayment) {
            return back()->with(response_status(translate('Please complete payment before creating a store.'), 'error'));
        }

        $validated = $request->validate([
            'store_name' => ['required', 'string', 'max:100'],
            'business_name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:64'],
            'business_category' => ['nullable', 'string', 'max:64'],
            'callback_url' => ['nullable', 'url', 'max:500'],
            'subdomain' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/'],
            'theme' => ['nullable', 'string', 'max:64'],
        ], [
            'subdomain.regex' => translate('Subdomain may contain lowercase letters, numbers and hyphens.'),
        ]);

        if (! $service->isConfigured()) {
            return back()->with(response_status(translate('Nazmart integration is not configured.'), 'error'));
        }

        if (! $this->user->tenant_id) {
            return back()->with(response_status(translate('A business workspace is required before creating a store.'), 'error'));
        }

        $service->requestStoreCreation(
            $this->user,
            $validated['store_name'],
            $validated['subdomain'],
            $validated['theme'] ?? null,
            (int) $this->user->tenant_id,
            $validated['phone'] ?? null,
            $validated['business_category'] ?? null,
            $validated['callback_url'] ?? null,
            $validated['business_name'],
        );

        return redirect()
            ->route('user.nazmart.store.index')
            ->with('success', translate('Store provisioning has started. This can take a few minutes while your website is prepared.'));
    }

    public function status(string $link, NazmartIntegrationService $service)
    {
        $store = $this->authorizedStore($link);

        // Refresh authoritative status in the background when linked.
        $service->dispatchSync($store);

        return response()->json([
            'status' => $store->status,
            'storefront_url' => $store->storefront_url,
            'last_error' => $store->last_error,
            'last_sync_at' => optional($store->last_sync_at)->toIso8601String(),
        ]);
    }

    public function retry(string $link): RedirectResponse
    {
        $store = $this->authorizedStore($link);

        if ($store->status !== NazmartStoreLink::STATUS_FAILED) {
            return back()->with(response_status(translate('This store is not in a failed state.'), 'error'));
        }

        $store->update(['status' => NazmartStoreLink::STATUS_PROVISIONING, 'last_error' => null]);
        \App\Jobs\Nazmart\ProvisionNazmartStoreJob::dispatch($store->id);

        return back()->with(response_status(translate('Store provisioning retried.'), 'success'));
    }

    /**
     * Retry a failed/pending Nazmart identity provisioning (onboarding state).
     */
    public function retryIdentity(NazmartIntegrationService $service): RedirectResponse
    {
        $service->queueIdentityProvisioning($this->user, forceRetry: true);

        return back()->with(response_status(translate('Account connection will be retried shortly.'), 'success'));
    }

    /**
     * Unified store overview: orders, products and analytics straight from
     * the Nazmart API with explicit loading/error/empty states.
     */
    public function show(string $link, NazmartIntegrationService $service): View
    {
        $store = $this->authorizedStore($link);

        $orders = null;
        $products = null;
        $analytics = null;
        $error = null;

        if ($store->isActive()) {
            try {
                $client = $service->client();
                $orders = $client->listOrders($this->user->id, $store->nazmart_tenant_id, ['per_page' => 10]);
                $products = $client->listProducts($this->user->id, $store->nazmart_tenant_id, ['per_page' => 10]);
                $analytics = $client->analytics($this->user->id, $store->nazmart_tenant_id);
            } catch (NazmartClientException $e) {
                $error = translate('Could not load live store data from Nazmart. Please try again shortly.');
            }
        }

        return view('user.nazmart.show', [
            'meta_data' => $this->metaData(['title' => $store->store_name]),
            'store' => $store,
            'orders' => $orders,
            'products' => $products,
            'analytics' => $analytics,
            'error' => $error,
        ]);
    }

    /**
     * Secure SSO deep link into the Nazmart management panel.
     */
    public function open(string $link, NazmartIntegrationService $service): RedirectResponse
    {
        $store = $this->authorizedStore($link);

        if (! $store->isActive()) {
            return back()->with(response_status(translate('This store is not active yet.'), 'error'));
        }

        try {
            $url = $service->ssoUrl($this->user, $store->nazmart_tenant_id);
        } catch (NazmartClientException $e) {
            return back()->with(response_status(translate('Could not start a secure session with Nazmart. Please retry.'), 'error'));
        }

        return redirect()->away($url);
    }

    public function storefront(string $link): RedirectResponse
    {
        $store = $this->authorizedStore($link);

        if (! $store->storefront_url) {
            return back()->with(response_status(translate('Storefront URL is not available yet.'), 'error'));
        }

        return redirect()->away($store->storefront_url);
    }

    protected function authorizedStore(string $uid): NazmartStoreLink
    {
        return NazmartStoreLink::where('uid', $uid)
            ->where('user_id', $this->user->id)
            ->where('tenant_id', $this->user->tenant_id)
            ->firstOrFail();
    }
}

