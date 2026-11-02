<?php

namespace App\Http\Controllers\Api\V1;

use App\Connectors\WebsiteConnectorFactory;
use App\Http\Controllers\Controller;
use App\Jobs\SyncJob;
use App\Models\ConnectedWebsite;
use Illuminate\Http\Request;

class WebsiteController extends Controller
{
    public function __construct(protected WebsiteConnectorFactory $factory) {}

    public function index(Request $request)
    {
        $tenant = app('tenant');

        $websites = $tenant->connectedWebsites()->latest()->paginate(20);

        return response()->json($websites);
    }

    public function store(Request $request)
    {
        $tenant = app('tenant');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'connector_type' => 'required|in:woocommerce,wordpress,shopify,rest_api,nazmart,vendora,hexacom',
            'website_url' => 'required|url',
            'api_credentials' => 'required|array',
        ]);

        $website = $tenant->connectedWebsites()->create($validated);

        return response()->json($website, 201);
    }

    public function show(ConnectedWebsite $website)
    {
        return response()->json($website);
    }

    public function update(Request $request, ConnectedWebsite $website)
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'website_url' => 'sometimes|url',
            'api_credentials' => 'sometimes|array',
            'settings' => 'sometimes|array',
        ]);

        $website->update($validated);

        return response()->json($website);
    }

    public function destroy(ConnectedWebsite $website)
    {
        $website->delete();

        return response()->json(['message' => 'Website disconnected']);
    }

    public function connect(ConnectedWebsite $website)
    {
        try {
            $connector = $this->factory->create($website);
            $success = $connector->connect();

            if ($success) {
                $website->update([
                    'status' => 'connected',
                    'last_sync_at' => now(),
                ]);

                return response()->json(['status' => 'connected']);
            }

            $website->update(['status' => 'error']);

            return response()->json(['status' => 'error'], 400);
        } catch (\Exception $e) {
            $website->update([
                'status' => 'error',
                'last_error_at' => now(),
                'last_error_message' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function sync(ConnectedWebsite $website)
    {
        // Dispatch sync job
        SyncJob::dispatch($website);

        return response()->json(['message' => 'Sync started', 'status' => 'pending']);
    }

    public function availableConnectors()
    {
        return response()->json($this->factory->getAvailableConnectors());
    }
}
