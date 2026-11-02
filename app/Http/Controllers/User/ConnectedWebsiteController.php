<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\ConnectedWebsite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ConnectedWebsiteController extends Controller
{
    public function index()
    {
        $connectedWebsites = auth_user('web')->tenant->connectedWebsites()
            ->with('tenant')
            ->latest()
            ->paginate(10);

        return view('user.connected_websites.index', [
            'meta_data' => ['title' => translate('Connected Websites')],
            'connectedWebsites' => $connectedWebsites,
        ]);
    }

    public function create()
    {
        return view('user.connected_websites.create', [
            'meta_data' => ['title' => translate('Connect Website')],
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'connector_type' => 'required|string|max:100',
            'website_url' => 'required|url',
            'api_credentials' => 'nullable|array',
            'whatsapp_api_key' => 'nullable|string|max:255',
            'whatsapp_phone_number' => 'nullable|string|max:20',
            'whatsapp_access_token' => 'nullable|string|max:500',
            'whatsapp_business_account_id' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $tenant = auth_user('web')->tenant;

        $connectedWebsite = $tenant->connectedWebsites()->create([
            'name' => $request->name,
            'connector_type' => $request->connector_type,
            'website_url' => $request->website_url,
            'api_credentials' => $request->api_credentials ?? [],
            'whatsapp_api_key' => $request->whatsapp_api_key ?? null,
            'whatsapp_phone_number' => $request->whatsapp_phone_number ?? null,
            'whatsapp_access_token' => $request->whatsapp_access_token ?? null,
            'whatsapp_business_account_id' => $request->whatsapp_business_account_id ?? null,
            'status' => 'pending',
        ]);

        return redirect()->route('user.connected-websites.index')
            ->with('success', 'Website connected successfully. Please test the connection.');
    }

    public function edit(string $connectedWebsite)
    {
        $connectedWebsite = $this->resolveWebsite($connectedWebsite);
        $this->authorize('update', $connectedWebsite);

        return view('user.connected_websites.edit', [
            'meta_data' => ['title' => translate('Edit Website')],
            'connectedWebsite' => $connectedWebsite,
        ]);
    }

    public function update(Request $request, string $connectedWebsite)
    {
        $connectedWebsite = $this->resolveWebsite($connectedWebsite);
        $this->authorize('update', $connectedWebsite);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'settings' => 'nullable|array',
            'whatsapp_api_key' => 'nullable|string|max:255',
            'whatsapp_phone_number' => 'nullable|string|max:20',
            'whatsapp_access_token' => 'nullable|string|max:500',
            'whatsapp_business_account_id' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $connectedWebsite->update([
            'name' => $request->name,
            'settings' => $request->settings ?? [],
            'whatsapp_api_key' => $request->whatsapp_api_key ?? null,
            'whatsapp_phone_number' => $request->whatsapp_phone_number ?? null,
            'whatsapp_access_token' => $request->whatsapp_access_token ?? null,
            'whatsapp_business_account_id' => $request->whatsapp_business_account_id ?? null,
        ]);

        return redirect()->route('user.connected-websites.index')
            ->with('success', 'Website updated successfully.');
    }

    public function destroy(string $connectedWebsite)
    {
        $connectedWebsite = $this->resolveWebsite($connectedWebsite);
        $this->authorize('delete', $connectedWebsite);

        $connectedWebsite->delete();

        return redirect()->route('user.connected-websites.index')
            ->with('success', 'Website disconnected successfully.');
    }

    public function sync($id)
    {
        $connectedWebsite = $this->resolveWebsite($id);
        $this->authorize('sync', $connectedWebsite);

        $connector = app(\App\Contracts\WebsiteConnectorInterface::class, [
            'website' => $connectedWebsite,
        ]);

        $products = $connector->syncProducts();
        $categories = $connector->syncCategories();
        $media = $connector->syncMedia();

        $connectedWebsite->update([
            'last_sync_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Sync completed',
            'products_count' => $products->count(),
            'categories_count' => $categories->count(),
            'media_count' => $media->count(),
        ]);
    }

    public function test($id)
    {
        $connectedWebsite = $this->resolveWebsite($id);
        $this->authorize('test', $connectedWebsite);

        $connector = app(\App\Contracts\WebsiteConnectorInterface::class, [
            'website' => $connectedWebsite,
        ]);

        $connected = $connector->authenticate();

        if ($connected) {
            $connectedWebsite->markAsConnected();
            return response()->json([
                'success' => true,
                'message' => 'Connection successful',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Connection failed',
        ], 400);
    }

    /**
     * Resolve a store connection by uid OR numeric id, always scoped to the
     * authenticated user's tenant (never by identifier alone).
     */
    protected function resolveWebsite($value): ConnectedWebsite
    {
        $user = auth_user('web');
        abort_unless($user && $user->tenant_id, 403, 'No store context for this account.');

        return ConnectedWebsite::where('tenant_id', $user->tenant_id)
            ->where(function ($query) use ($value) {
                $query->where('uid', (string) $value)
                    ->orWhere('id', $value);
            })
            ->firstOrFail();
    }
}
