<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TenantWhatsappSettings;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Admin review of tenant WhatsApp connection requests.
 *
 * Tenants submit their WhatsApp Business credentials (phone_id, access_token,
 * waba_id, etc.) as a pending request. The admin reviews, sets up the WABA on
 * Meta if needed, enters the confirmed WABA ID/token, then approves — which
 * marks the connection as connected and verified.
 */
class WhatsappRequestController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(TenantWhatsappSettings::class, 'request');
    }

    public function index(Request $request)
    {
        $query = TenantWhatsappSettings::with('tenant')
            ->where('verification_status', 'pending')
            ->orderByDesc('created_at');

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($q) use ($search) {
                $q->where('phone_id', 'like', "%{$search}%")
                  ->orWhere('business_number', 'like', "%{$search}%")
                  ->orWhere('display_name', 'like', "%{$search}%")
                  ->orWhereHas('tenant', function ($tq) use ($search) {
                      $tq->where('company_name', 'like', "%{$search}%");
                  });
            });
        }

        $requests = $query->paginate(25);

        if ($request->expectsJson()) {
            return response()->json([
                'requests' => $requests->items(),
                'pagination' => $requests->only(['current_page', 'last_page', 'per_page', 'total']),
            ]);
        }

        return view('admin.whatsapp-requests.list', [
            'requests' => $requests,
            'meta_data' => ['title' => translate('WhatsApp Connection Requests')],
        ]);
    }

    public function show(Request $request, TenantWhatsappSettings $requestModel)
    {
        $requestModel->load('tenant');

        if ($request->expectsJson()) {
            return response()->json([
                'request' => $requestModel,
                'tenant' => $requestModel->tenant ? [
                    'id' => $requestModel->tenant->id,
                    'company_name' => $requestModel->tenant->company_name,
                    'domain' => $requestModel->tenant->domain,
                ] : null,
            ]);
        }

        return view('admin.whatsapp-requests.show', [
            'request' => $requestModel,
            'meta_data' => ['title' => translate('WhatsApp Request') . ' - ' . $requestModel->display_name],
        ]);
    }

    public function approve(Request $request, TenantWhatsappSettings $requestModel)
    {
        $validator = Validator::make($request->all(), [
            'waba_id' => 'required|string|max:64',
            'access_token' => 'required|string|max:2000',
            'admin_notes' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return $request->expectsJson()
                ? response()->json(['errors' => $validator->errors()], 422)
                : back()->withErrors($validator)->withInput();
        }

        $requestModel->update([
            'waba_id'             => $request->string('waba_id'),
            'access_token'        => $request->string('access_token'),
            'is_connected'        => true,
            'verification_status' => 'verified',
            'webhook_status'      => 'active',
            'onboarding_state'    => 'ready',
            'connected_at'        => now(),
            'admin_notes'         => $request->input('admin_notes'),
        ]);

        Log::info('Admin approved WhatsApp connection request', [
            'admin_id' => auth('admin')->id(),
            'request_id' => $requestModel->id,
            'tenant_id' => $requestModel->tenant_id,
            'phone_id' => $requestModel->phone_id,
        ]);

        return $request->expectsJson()
            ? response()->json(['status' => 'approved'])
            : back()->with('success', translate('WhatsApp connection approved and activated.'));
    }

    public function reject(Request $request, TenantWhatsappSettings $requestModel)
    {
        $validator = Validator::make($request->all(), [
            'admin_notes' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return $request->expectsJson()
                ? response()->json(['errors' => $validator->errors()], 422)
                : back()->withErrors($validator)->withInput();
        }

        $requestModel->update([
            'verification_status' => 'failed',
            'onboarding_state'    => 'failed',
            'admin_notes'         => $request->input('admin_notes'),
        ]);

        Log::info('Admin rejected WhatsApp connection request', [
            'admin_id' => auth('admin')->id(),
            'request_id' => $requestModel->id,
            'tenant_id' => $requestModel->tenant_id,
        ]);

        return $request->expectsJson()
            ? response()->json(['status' => 'rejected'])
            : back()->with('success', translate('WhatsApp connection request rejected.'));
    }
}
