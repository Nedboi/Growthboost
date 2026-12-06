<?php

namespace App\Http\Controllers\User;

use App\Enums\DepositStatus;
use App\Enums\StatusEnum;
use App\Http\Controllers\Controller;
use App\Http\Services\UserService;
use App\Models\Admin\PaymentMethod;
use App\Models\Nazmart\NazmartStoreLink;
use App\Models\Package;
use App\Models\PaymentLog;
use App\Models\StoreCreationRequest;
use App\Services\Nazmart\NazmartIntegrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class StorePaymentController extends Controller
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
     * Show payment method selection + store details form.
     */
    public function create(): View | RedirectResponse
    {
        if (! $this->user->tenant_id) {
            return back()->with(response_status(translate('A business workspace is required before creating a store.'), 'error'));
        }

        $methods = PaymentMethod::with(['file', 'currency'])
            ->active()
            ->automatic()
            ->orderBy('serial_id', 'asc')
            ->get();

        return view('user.store.payment.create', [
            'meta_data' => $this->metaData(['title' => translate('Pay for Store Creation')]),
            'methods'   => $methods,
        ]);
    }

    /**
     * Validate store details, create a PaymentLog, redirect to gateway.
     */
    public function process(Request $request): View | RedirectResponse
    {
        $validated = $request->validate([
            'store_name' => ['required', 'string', 'max:100'],
            'subdomain'  => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/'],
            'theme'      => ['nullable', 'string', 'max:64'],
            'method_id'  => ['required', 'exists:payment_methods,id'],
            'package_id' => ['required', 'exists:packages,id'],
        ]);

        $method   = PaymentMethod::with(['currency'])->findOrFail($validated['method_id']);
        $package  = Package::active()->findOrFail($validated['package_id']);

        $amount = (float) $package->price;

        $request->merge([
            'amount'  => $amount,
            'remarks' => 'Store Creation (' . $package->title . '): ' . $validated['store_name'],
            'type'    => 'store_creation',
        ]);

        $depositResponse = $this->userService->createDepositLog(
            $request,
            $this->user,
            $method,
            DepositStatus::value('INITIATE', true)
        );

        $depositLog = Arr::get($depositResponse, 'log');

        $depositLog->custom_data = [
            'type'       => 'store_creation',
            'package_id' => $package->id,
            'package_name' => $package->title,
            'package_price' => $package->price,
            'duration'   => $package->duration,
            'store_name' => $validated['store_name'],
            'subdomain'  => $validated['subdomain'],
            'theme'      => $validated['theme'] ?? null,
            'tenant_id'  => $this->user->tenant_id,
        ];
        $depositLog->save();

        // Record the store creation request for admin tracking.
        StoreCreationRequest::create([
            'tenant_id'        => $this->user->tenant_id,
            'user_id'          => $this->user->id,
            'store_name'       => $validated['store_name'],
            'requested_subdomain' => $validated['subdomain'],
            'theme'            => $validated['theme'] ?? null,
            'status'           => StoreCreationRequest::STATUS_PENDING,
            'payment_trx_code' => $depositLog->trx_code,
        ]);

        return $this->storePaymentConfirm($depositLog);
    }

    /**
     * Render gateway payment page (flutterwave inline, manual, etc).
     */
    protected function storePaymentConfirm(PaymentLog $depositLog): mixed
    {
        $metaData = ['title' => 'Pay With ' . $depositLog->method->name];

        if ($depositLog->method->type == StatusEnum::false->status()) {
            session()->put('store_trx_code', $depositLog->trx_code);
            return view('user.store.payment.manual', [
                'log'        => $depositLog,
                'meta_data'  => $this->metaData($metaData),
            ]);
        }

        try {
            $gatewayService = 'App\\Http\\Services\\Gateway\\' . $depositLog->method->code . '\\Payment';
            $data           = $gatewayService::paymentData($depositLog);
            $data           = json_decode($data);

            // Store creation uses its own flutterwave view that posts to store.payment.callback
            if ($depositLog->method->code === 'flutterwave' && isset($data->view)) {
                $data->view = 'user.store.payment.flutterwave';
            }
        } catch (\Exception $exception) {
            return back()->with(response_status($exception->getMessage(), 'error'));
        }

        if (isset($data->redirect)) {
            return redirect($data->redirect_url);
        }

        if (isset($data->error)) {
            return back()->with(response_status($data->message, 'error'));
        }

        return view($data->view, [
            'log'       => $depositLog,
            'data'      => $data,
            'meta_data' => $this->metaData($metaData),
        ]);
    }

    /**
     * Manual payment page for store creation (offline/bank transfer etc).
     */
    public function manualPay(Request $request): View | RedirectResponse
    {
        $trxCode = session()->get('store_trx_code');

        $depositLog = PaymentLog::with(['user', 'method', 'currency'])
            ->where('trx_code', $trxCode)
            ->initiate()
            ->first();

        if (! $depositLog) {
            return redirect()->route('user.home')->with('error', translate('Invalid store creation payment request.'));
        }

        return view('user.store.payment.manual', [
            'log'        => $depositLog,
            'meta_data'  => $this->metaData(['title' => 'Pay With ' . $depositLog->method->name]),
        ]);
    }

    /**
     * Submit manual payment proof for store creation.
     */
    public function manualStorePay(Request $request): RedirectResponse
    {
        $trxCode = $request->input('trx_code');

        $depositLog = PaymentLog::with(['user', 'method', 'currency'])
            ->where('trx_code', $trxCode)
            ->initiate()
            ->first();

        if (! $depositLog) {
            return redirect()->route('user.home')->with('error', translate('Invalid store creation payment request.'));
        }

        $request->validate([
            'payment_proof' => ['nullable', 'file', 'image', 'max:2048'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if ($request->hasFile('payment_proof')) {
            $path = $request->file('payment_proof')->store('store-payment-proofs', 'public');
            $depositLog->custom_data = array_merge((array) $depositLog->custom_data, [
                'payment_proof_path' => $path,
                'manual_note' => $request->input('note'),
            ]);
        }

        $depositLog->status = DepositStatus::value('PENDING', true);
        $depositLog->save();

        return redirect()->route('user.home')
            ->with('success', translate('Your manual payment proof has been submitted for review. Your store will be provisioned once approved.'));
    }

    /**
     * Gateway IPN callback for store creation payments.
     * On success: create the Nazmart store link + dispatch provisioning.
     */
    public function callback(Request $request, string $trxCode = null, string $status = null): RedirectResponse
    {
        $depositLog = PaymentLog::with(['user', 'method', 'currency'])
            ->where('trx_code', $trxCode)
            ->initiate()
            ->first();

        if (! $depositLog) {
            return redirect()->route('user.home')->with('error', translate('Invalid store creation payment request.'));
        }

        $custom = (array) ($depositLog->custom_data ?? []);
        if (@$custom['type'] !== 'store_creation') {
            return redirect()->route('user.home')->with('error', translate('This payment is not for store creation.'));
        }

        $gatewayService = 'App\\Http\\Services\\Gateway\\' . $depositLog->method->code . '\\Payment';
        $data           = $gatewayService::ipn($request, $depositLog, 'store_creation');

        if (isset($data['redirect'])) {
            return \Illuminate\Support\Facades\Redirect::to($data['redirect'])->with($data['status'], $data['message']);
        }

        if (@$data['status'] === 'success') {
            $this->createStoreAfterPayment($depositLog, $custom);
        }

        return redirect()->route('user.home')->with($data['status'], $data['message']);
    }

    /**
     * Create the Nazmart store link after successful payment.
     */
    protected function createStoreAfterPayment(PaymentLog $log, array $custom): void
    {
        $tenant = auth_user('web')->tenant;

        if (! $tenant) {
            return;
        }

        $service = app(NazmartIntegrationService::class);

        if (! $service->isConfigured()) {
            \Log::warning('[store-payment] Nazmart not configured; marking payment paid but store not created', [
                'trx_code' => $log->trx_code,
            ]);
            return;
        }

        $existing = NazmartStoreLink::where('user_id', $this->user->id)
            ->where('tenant_id', $this->user->tenant_id)
            ->where('requested_subdomain', strtolower(trim($custom['subdomain'] ?? '')))
            ->first();

        if ($existing) {
            return;
        }

        $service->requestStoreCreation(
            $this->user,
            $custom['store_name'] ?? 'New Store',
            $custom['subdomain'] ?? '',
            $custom['theme'] ?? null,
        );

        // Set subscription expiry on tenant based on package duration
        $duration = $custom['duration'] ?? 12; // Default 12 months
        $tenant->update([
            'subscription_ends_at' => now()->addMonths($duration),
        ]);

        // Mark the store creation request as completed.
        StoreCreationRequest::where('user_id', $this->user->id)
            ->where('tenant_id', $this->user->tenant_id)
            ->where('status', StoreCreationRequest::STATUS_PENDING)
            ->update([
                'status'       => StoreCreationRequest::STATUS_COMPLETED,
                'reviewed_at'  => now(),
            ]);

        Log::info('[store-payment] Subscription activated for tenant', [
            'tenant_id' => $tenant->id,
            'package_id' => $custom['package_id'] ?? null,
            'expires_at' => $tenant->subscription_ends_at,
        ]);
    }
}
