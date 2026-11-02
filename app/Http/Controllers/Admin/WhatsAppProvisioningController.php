<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GrowthBoostWhatsappIntegration;
use App\Models\Tenant;
use App\Services\WhatsJet\IntegrationGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * WhatsApp Provisioning Centre — Super-admin dashboard.
 *
 * Admin actions are audited. Suspending/disconnecting an integration does
 * NOT delete the merchant's Meta business assets or WhatsJet message history.
 */
class WhatsAppProvisioningController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(GrowthBoostWhatsappIntegration::class, 'integration');
    }

    /**
     * List all WhatsApp integrations across tenants.
     */
    public function index(Request $request)
    {
        $query = GrowthBoostWhatsappIntegration::with('tenant')
            ->orderByDesc('created_at');

        // Filter by status
        if ($request->filled('status')) {
            $query->where('connection_status', $request->string('status'));
        }

        // Filter by provisioning status
        if ($request->filled('provisioning_status')) {
            $query->where('provisioning_status', $request->string('provisioning_status'));
        }

        $integrations = $query->paginate(25);

        $stats = [
            'total' => GrowthBoostWhatsappIntegration::count(),
            'active' => GrowthBoostWhatsappIntegration::where('connection_status', 'active')->count(),
            'suspended' => GrowthBoostWhatsappIntegration::where('connection_status', 'suspended')->count(),
            'disconnected' => GrowthBoostWhatsappIntegration::where('connection_status', 'disconnected')->count(),
            'failed' => GrowthBoostWhatsappIntegration::where('connection_status', 'failed')->count(),
            'pending' => GrowthBoostWhatsappIntegration::where('connection_status', 'pending')->count(),
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'integrations' => $integrations->items(),
                'stats' => $stats,
                'pagination' => $integrations->only(['current_page', 'last_page', 'per_page', 'total']),
            ]);
        }

        return view('admin.whatsapp.provisioning', [
            'integrations' => $integrations,
            'stats' => $stats,
            'meta_data' => ['title' => translate('WhatsApp Provisioning Centre')],
        ]);
    }

    /**
     * View details of a specific integration.
     */
    public function show(Request $request, GrowthBoostWhatsappIntegration $integration)
    {
        $integration->load('tenant');

        if ($request->expectsJson()) {
            return response()->json([
                'integration' => $integration->present(),
                'tenant' => $integration->tenant ? [
                    'id' => $integration->tenant->id,
                    'company_name' => $integration->tenant->company_name,
                    'domain' => $integration->tenant->domain,
                ] : null,
            ]);
        }

        return view('admin.whatsapp.show', [
            'integration' => $integration,
            'meta_data' => ['title' => translate('Integration Details')],
        ]);
    }

    /**
     * Activate a suspended/failed/pending account.
     */
    public function activate(Request $request, GrowthBoostWhatsappIntegration $integration)
    {
        $this->audit($request, $integration, 'activate');

        $gateway = app(IntegrationGateway::class);
        $tenant = $integration->tenant;

        if (! $tenant) {
            return $request->expectsJson()
                ? response()->json(['error' => 'Tenant not found'], 404)
                : back()->with('error', translate('Tenant not found.'));
        }

        $result = $gateway->updateAccountStatus($tenant, 'active');

        if ($result['success']) {
            Log::channel('ai')->info('Admin activated WhatsApp integration', [
                'admin_id' => auth('admin')->id() ?? null,
                'tenant_id' => $tenant->id,
                'integration_id' => $integration->id,
            ]);

            return $request->expectsJson()
                ? response()->json(['status' => 'activated'])
                : back()->with('success', translate('Account activated.'));
        }

        return $request->expectsJson()
            ? response()->json(['error' => $result['message']], 422)
            : back()->with('error', translate($result['message'] ?? 'Activation failed.'));
    }

    /**
     * Suspend an active account.
     */
    public function suspend(Request $request, GrowthBoostWhatsappIntegration $integration)
    {
        $this->audit($request, $integration, 'suspend');

        $tenant = $integration->tenant;

        if (! $tenant) {
            return $request->expectsJson()
                ? response()->json(['error' => 'Tenant not found'], 404)
                : back()->with('error', translate('Tenant not found.'));
        }

        $gateway = app(IntegrationGateway::class);
        $result = $gateway->updateAccountStatus($tenant, 'suspended');

        if ($result['success']) {
            Log::channel('ai')->info('Admin suspended WhatsApp integration', [
                'admin_id' => auth('admin')->id() ?? null,
                'tenant_id' => $tenant->id,
                'integration_id' => $integration->id,
            ]);

            return $request->expectsJson()
                ? response()->json(['status' => 'suspended'])
                : back()->with('success', translate('Account suspended.'));
        }

        return $request->expectsJson()
            ? response()->json(['error' => $result['message']], 422)
            : back()->with('error', translate($result['message'] ?? 'Suspension failed.'));
    }

    /**
     * Disconnect an integration (does not delete Meta assets or message history).
     */
    public function disconnect(Request $request, GrowthBoostWhatsappIntegration $integration)
    {
        $this->audit($request, $integration, 'disconnect');

        $tenant = $integration->tenant;

        if (! $tenant) {
            return $request->expectsJson()
                ? response()->json(['error' => 'Tenant not found'], 404)
                : back()->with('error', translate('Tenant not found.'));
        }

        $gateway = app(IntegrationGateway::class);
        $result = $gateway->disconnectAccount($tenant);

        if ($result['success']) {
            Log::channel('ai')->info('Admin disconnected WhatsApp integration', [
                'admin_id' => auth('admin')->id() ?? null,
                'tenant_id' => $tenant->id,
                'integration_id' => $integration->id,
            ]);

            return $request->expectsJson()
                ? response()->json(['status' => 'disconnected'])
                : back()->with('success', translate('Account disconnected.'));
        }

        return $request->expectsJson()
            ? response()->json(['error' => $result['message']], 422)
            : back()->with('error', translate($result['message'] ?? 'Disconnection failed.'));
    }

    /**
     * Retry a failed provisioning.
     */
    public function retry(Request $request, GrowthBoostWhatsappIntegration $integration)
    {
        $this->audit($request, $integration, 'retry_provisioning');

        $tenant = $integration->tenant;

        if (! $tenant) {
            return $request->expectsJson()
                ? response()->json(['error' => 'Tenant not found'], 404)
                : back()->with('error', translate('Tenant not found.'));
        }

        $gateway = app(IntegrationGateway::class);
        $result = $gateway->provisionAccount($tenant, [
            'waba_id' => $integration->waba_id,
            'phone_number_id' => $integration->phone_number_id,
            'display_phone_number' => $integration->display_phone_number,
            'business_email' => $integration->business_email,
            'meta_onboarding_status' => $integration->meta_onboarding_status,
        ]);

        if ($result['success']) {
            Log::channel('ai')->info('Admin retried WhatsApp provisioning', [
                'admin_id' => auth('admin')->id() ?? null,
                'tenant_id' => $tenant->id,
                'integration_id' => $integration->id,
            ]);

            return $request->expectsJson()
                ? response()->json(['status' => 'retried'])
                : back()->with('success', translate('Provisioning retried.'));
        }

        return $request->expectsJson()
            ? response()->json(['error' => $result['message']], 422)
            : back()->with('error', translate($result['message'] ?? 'Retry failed.'));
    }

    /**
     * Resynchronize conversation history from WhatsJet.
     */
    public function resync(Request $request, GrowthBoostWhatsappIntegration $integration)
    {
        $this->audit($request, $integration, 'resync_history');

        $tenant = $integration->tenant;

        if (! $tenant) {
            return $request->expectsJson()
                ? response()->json(['error' => 'Tenant not found'], 404)
                : back()->with('error', translate('Tenant not found.'));
        }

        $gateway = app(IntegrationGateway::class);
        $result = $gateway->getConversations($tenant, ['per_page' => 100]);

        if ($result['success']) {
            $integration->forceFill([
                'webhook_sync_status' => 'synced',
                'last_synced_at' => now(),
            ])->saveQuietly();

            Log::channel('ai')->info('Admin resynced WhatsApp history', [
                'admin_id' => auth('admin')->id() ?? null,
                'tenant_id' => $tenant->id,
                'integration_id' => $integration->id,
            ]);

            return $request->expectsJson()
                ? response()->json(['status' => 'resynced'])
                : back()->with('success', translate('History resynchronized.'));
        }

        return $request->expectsJson()
            ? response()->json(['error' => $result['message']], 422)
            : back()->with('error', translate($result['message'] ?? 'Resync failed.'));
    }

    /**
     * Health check for an integration.
     */
    public function health(Request $request, GrowthBoostWhatsappIntegration $integration)
    {
        $tenant = $integration->tenant;

        if (! $tenant) {
            return response()->json(['error' => 'Tenant not found'], 404);
        }

        $gateway = app(IntegrationGateway::class);
        $result = $gateway->health($tenant);

        return response()->json([
            'status' => $result['success'] ? 'healthy' : 'unhealthy',
            'message' => $result['message'],
            'data' => $result['data'],
        ]);
    }

    /**
     * Audit log for admin actions.
     */
    protected function audit(Request $request, GrowthBoostWhatsappIntegration $integration, string $action): void
    {
        Log::channel('ai')->info('WhatsApp admin action', [
            'admin_id' => auth('admin')->id() ?? null,
            'admin_ip' => $request->ip(),
            'action' => $action,
            'tenant_id' => $integration->tenant_id,
            'integration_id' => $integration->id,
            'provider_account_id' => $integration->provider_account_id,
            'phone_number_id' => $integration->phone_number_id,
        ]);
    }
}
