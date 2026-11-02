<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantWhatsappSettings;
use App\Services\WhatsApp\WhatsAppCloudApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class WhatsAppConnectController extends Controller
{
    protected WhatsAppCloudApiService $service;

    public function __construct(WhatsAppCloudApiService $service)
    {
        $this->service = $service;
    }

    public function show(Request $request)
    {
        $tenant = $request->user('web')->tenant;
        $connection = $tenant->whatsappConnections()
            ->where('is_connected', true)
            ->first();

        return response()->json([
            'connection' => $connection ? [
                'id' => $connection->id,
                'phone_id' => $connection->phone_id,
                'waba_id' => $connection->waba_id,
                'business_number' => $connection->business_number,
                'display_name' => $connection->display_name,
                'is_connected' => (bool) $connection->is_connected,
                'verification_status' => $connection->verification_status,
                'webhook_status' => $connection->webhook_status,
            ] : null,
        ]);
    }

    public function connect(Request $request)
    {
        $tenant = $request->user('web')->tenant;

        $validator = Validator::make($request->all(), [
            'phone_id' => 'required|string',
            'access_token' => 'required|string',
            'waba_id' => 'required|string',
            'business_number' => 'nullable|string',
            'display_name' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $service = WhatsAppCloudApiService::forTenant($tenant);

        if (! $service) {
            return response()->json([
                'error' => 'No connected WhatsApp number found to validate against.',
            ], 400);
        }

        $validation = $service->validateCredentials();

        if (! $validation['success']) {
            return response()->json([
                'error' => $validation['error'] ?? 'Invalid WhatsApp credentials.',
            ], 400);
        }

        $connection = TenantWhatsappSettings::updateOrCreate(
            ['tenant_id' => $tenant->id, 'phone_id' => $request->input('phone_id')],
            [
                'waba_id' => $request->input('waba_id'),
                'business_number' => $request->input('business_number'),
                'display_name' => $request->input('display_name'),
                'access_token' => $request->input('access_token'),
                'token_expires_at' => now()->addDays(60),
                'is_connected' => true,
                'verification_status' => 'verified',
                'webhook_status' => 'pending',
                'connected_at' => now(),
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'WhatsApp Business connected successfully.',
            'connection' => [
                'id' => $connection->id,
                'phone_id' => $connection->phone_id,
                'waba_id' => $connection->waba_id,
                'business_number' => $connection->business_number,
                'display_name' => $connection->display_name,
                'is_connected' => true,
            ],
        ]);
    }

    public function test(Request $request)
    {
        $tenant = $request->user('web')->tenant;
        $connection = $tenant->whatsappConnections()
            ->where('is_connected', true)
            ->first();

        if (! $connection) {
            return response()->json(['error' => 'No connected WhatsApp number.'], 404);
        }

        $service = WhatsAppCloudApiService::forConnection($connection);
        $result = $service->validateCredentials();

        return response()->json($result);
    }

    public function webhook(Request $request, $connectionId)
    {
        $tenant = $request->user('web')->tenant;
        $connection = $tenant->whatsappConnections()->find($connectionId);

        if (! $connection) {
            return response()->json(['error' => 'Connection not found.'], 404);
        }

        $service = WhatsAppCloudApiService::forConnection($connection);
        $result = $service->subscribeWebhook($connection->phone_id);

        return response()->json($result);
    }

    public function disconnect(Request $request, int $connectionId)
    {
        $tenant = $request->user('web')->tenant;
        $connection = $tenant->whatsappConnections()->find($connectionId);

        if (! $connection) {
            return response()->json(['error' => 'Connection not found.'], 404);
        }

        $connection->update([
            'is_connected' => false,
            'verification_status' => 'pending',
            'webhook_status' => 'disconnected',
            'access_token' => null,
            'connected_at' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'WhatsApp Business disconnected.',
        ]);
    }

    public function refreshToken(Request $request, int $connectionId)
    {
        $tenant = $request->user('web')->tenant;
        $connection = $tenant->whatsappConnections()->find($connectionId);

        if (! $connection) {
            return response()->json(['error' => 'Connection not found.'], 404);
        }

        $validator = Validator::make($request->all(), [
            'short_lived_token' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $service = WhatsAppCloudApiService::forConnection($connection);
        $result = $service->refreshAccessToken($request->string('short_lived_token'));

        return response()->json($result);
    }
}

