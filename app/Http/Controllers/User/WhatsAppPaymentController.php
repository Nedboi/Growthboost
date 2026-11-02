<?php

namespace App\Http\Controllers\User;

use App\Enums\DepositStatus;
use App\Http\Controllers\Controller;
use App\Http\Services\UserService;
use App\Models\Admin\PaymentMethod;
use App\Models\Package;
use App\Models\PaymentLog;
use App\Models\Tenant;
use App\Models\TenantWhatsappSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class WhatsAppPaymentController extends Controller
{
    protected $user, $userService;

    public function __construct()
    {
        $this->userService = new UserService();

        $this->middleware(function ($request, $next) {
            $this->user = auth_user('web');
            return $next($request);
        });
    }

    /**
     * Show WhatsApp payment method selection + package details form.
     */
    public function create(): View | RedirectResponse
    {
        if (!$this->user->tenant_id) {
            return back()->with(response_status(translate('A business workspace is required before connecting WhatsApp.'), 'error'));
        }

        $methods = PaymentMethod::with(['file', 'currency'])
            ->active()
            ->automatic()
            ->orderBy('serial_id', 'asc')
            ->get();

        $packages = Package::active()->where('price', '>', 0)->latest()->get();

        return view('user.whatsapp.payment.create', [
            'meta_data' => $this->metaData(['title' => translate('Pay for WhatsApp Connection')]),
            'methods'   => $methods,
            'packages'  => $packages,
        ]);
    }

    /**
     * Validate package selection, create a PaymentLog, redirect to gateway.
     */
    public function process(Request $request): View | RedirectResponse
    {
        $validated = $request->validate([
            'package_id' => ['required', 'exists:packages,id'],
            'method_id'  => ['required', 'exists:payment_methods,id'],
        ]);

        $method   = PaymentMethod::with(['currency'])->findOrFail($validated['method_id']);
        $package  = Package::active()->findOrFail($validated['package_id']);

        $amount = (float) $package->price;

        $request->merge([
            'amount'  => $amount,
            'remarks' => 'WhatsApp Connection: Yearly Subscription',
            'type'    => 'whatsapp_connection',
        ]);

        $depositResponse = $this->userService->createDepositLog(
            $request,
            $this->user,
            $method,
            DepositStatus::value('INITIATE', true)
        );

        $depositLog = Arr::get($depositResponse, 'log');

        $depositLog->custom_data = [
            'type'       => 'whatsapp_connection',
            'package_id' => $package->id,
            'package_name' => $package->title,
            'package_price' => $package->price,
            'duration' => $package->duration,
            'tenant_id'  => $this->user->tenant_id,
        ];
        $depositLog->save();

        return $this->whatsAppPaymentConfirm($depositLog);
    }

    /**
     * Render gateway payment page (flutterwave inline, manual, etc).
     */
    protected function whatsAppPaymentConfirm(PaymentLog $depositLog): mixed
    {
        $metaData = ['title' => 'Pay With ' . $depositLog->method->name];

        if ($depositLog->method->type == StatusEnum::false->status()) {
            session()->put('whatsapp_trx_code', $depositLog->trx_code);
            return view('user.whatsapp.payment.manual', [
                'meta_data' => $metaData,
                'depositLog' => $depositLog,
            ]);
        }

        return view('user.whatsapp.payment.flutterwave', [
            'meta_data' => $metaData,
            'depositLog' => $depositLog,
        ]);
    }

    /**
     * Gateway IPN callback for WhatsApp connection payments.
     * On success: set whatsapp_subscription_expires_at on tenant_whatsapp_settings.
     */
    public function callback(Request $request, string $trxCode = null, string $status = null): RedirectResponse
    {
        $depositLog = PaymentLog::with(['user', 'method', 'currency'])
            ->where('trx_code', $trxCode)
            ->initiate()
            ->first();

        if (! $depositLog) {
            return redirect()->route('user.home')->with('error', translate('Invalid WhatsApp payment request.'));
        }

        $custom = (array) ($depositLog->custom_data ?? []);
        if (@$custom['type'] !== 'whatsapp_connection') {
            return redirect()->route('user.home')->with('error', translate('This payment is not for WhatsApp connection.'));
        }

        $gatewayService = 'App\\\\Http\\\\Services\\\\Gateway\\\\' . $depositLog->method->code . '\\\\Payment';
        $data           = $gatewayService::ipn($request, $depositLog, 'whatsapp_connection');

        if (isset($data['redirect'])) {
            return \Illuminate\Support\Facades\Redirect::to($data['redirect'])->with($data['status'], $data['message']);
        }

        if (@$data['status'] === 'success') {
            $this->activateWhatsAppSubscription($depositLog, $custom);
        }

        return redirect()->route('user.home')->with($data['status'], $data['message']);
    }

    /**
     * Activate WhatsApp subscription after successful payment.
     */
    protected function activateWhatsAppSubscription(PaymentLog $log, array $custom): void
    {
        $tenantId = $custom['tenant_id'] ?? $this->user->tenant_id;
        $packageId = $custom['package_id'] ?? null;
        $duration = $custom['duration'] ?? 12; // Default 12 months

        $tenant = Tenant::find($tenantId);
        if (! $tenant) {
            Log::warning('[whatsapp-payment] Tenant not found', ['tenant_id' => $tenantId]);
            return;
        }

        $package = Package::find($packageId);
        $expiresAt = now()->addMonths($duration);

        // Upsert WhatsApp settings with subscription expiry
        TenantWhatsappSettings::updateOrCreate(
            ['tenant_id' => $tenantId],
            [
                'phone_id'                => null,
                'waba_id'                 => null,
                'access_token'            => null,
                'business_number'         => null,
                'display_name'            => $tenant->company_name,
                'is_connected'            => false,
                'verification_status'     => 'pending',
                'webhook_status'          => 'unknown',
                'onboarding_mode'         => 'manual',
                'whatsapp_subscription_expires_at' => $expiresAt,
            ]
        );

        Log::info('[whatsapp-payment] WhatsApp subscription activated', [
            'tenant_id' => $tenantId,
            'package_id' => $packageId,
            'expires_at' => $expiresAt,
        ]);
    }
}