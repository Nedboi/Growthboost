<?php

namespace App\Http\Controllers\User\Auth;

use App\Enums\StatusEnum;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;

class SocialAuthController extends Controller
{
    public $oauthCreds ;
    public function __construct(){

        $this->oauthCreds = json_decode(site_settings('social_login_with'),true);
    }


    public function redirectToOauth(Request $request, string $service)
    {
        $this->setConfig($service);
        return Socialite::driver($service)->redirect();
    }


    public function setConfig(string $service) :void{

        $credential               = Arr::get($this->oauthCreds ,$service."_oauth",[]);

        // Fall back to the .env / config/services.php credentials when the
        // admin has not saved social credentials in the site settings yet.
        if (empty(Arr::get($credential, 'client_id')) || empty(Arr::get($credential, 'client_secret'))) {
            $credential = array_merge(Config::get('services.'.$service, []), $credential);
        }

        $credential["redirect"]   = url('login/'.$service.'/callback');
        Arr::forget($credential, 'status');
        Config::set('services.'.$service, $credential);

    }

    public function handleOauthCallback(string $service) : \Illuminate\Http\RedirectResponse
    {

        $this->setConfig($service);

        try {
            $userOauth = Socialite::driver($service)->stateless()->user();

        } catch (\Exception $e) {
            return back()->with('error',translate('Setup Your Social Credentail!! Then Try Agian'));
        }

        $user = User::where('email',$userOauth->email)->first();
        if(!$user){
            $user                    = new User();
            $user->name              = Arr::get($userOauth->user,"name", null) ;
            $user->email             = $userOauth->email ;
            $user->o_auth_id         = $userOauth->id;
            $user->email_verified_at = Carbon::now();
            $user->status            = StatusEnum::true->status();
            $user->tenant_id         = null;
            $user->password          = null;
            $user->save();
        }

        Auth::guard('web')->login($user);

        // GrowthBoost ↔ Nazmart: queue identity provisioning (non-blocking).
        app(\App\Services\Nazmart\NazmartIntegrationService::class)
            ->queueIdentityProvisioning($user);

        return redirect()->route('user.home')->with(response_status("Login Success"));
    }

    public function googleSignup(Request $request)
    {
        $this->setConfig('google');

        return Socialite::driver('google')->redirect();
    }

    public function googleCallback(Request $request)
    {
        $this->setConfig('google');

        try {
            $userOauth = Socialite::driver('google')->stateless()->user();
        } catch (\Exception $e) {
            return redirect()->route('auth.login')->with('error', translate('Google authentication failed. Please try again.'));
        }

        $user = User::where('email', $userOauth->email)->first();

        if (!$user) {
            $tenantName = Str::slug(Arr::get($userOauth->user, 'name', 'Company') . ' Tenant', '-');
            $tenant = \App\Models\Tenant::create([
                'company_name' => Arr::get($userOauth->user, 'name', 'New Company'),
                'subdomain' => $tenantName,
                'settings' => [],
                'trial_ends_at' => now()->addDays(14),
            ]);

            $user = User::create([
                'name' => Arr::get($userOauth->user, 'name', 'User'),
                'email' => $userOauth->email,
                'o_auth_id' => $userOauth->id,
                'email_verified_at' => Carbon::now(),
                'status' => StatusEnum::true->status(),
                'tenant_id' => $tenant->id,
                'password' => null,
            ]);

            $defaultPlan = \App\Models\TenantPlan::where('is_default', StatusEnum::true->status())->first();
            if ($defaultPlan) {
                \App\Models\TenantSubscription::create([
                    'tenant_id' => $tenant->id,
                    'tenant_plan_id' => $defaultPlan->id,
                    'starts_at' => now(),
                    'status' => 'active',
                ]);
            }
        }

        Auth::guard('web')->login($user);

        // GrowthBoost ↔ Nazmart: queue identity provisioning (non-blocking).
        app(\App\Services\Nazmart\NazmartIntegrationService::class)
            ->queueIdentityProvisioning($user);

        return redirect()->route('user.home')->with(response_status("Login Success"));
    }

    /**
     * Google sign-in via Firebase Authentication.
     *
     * Accepts a Firebase ID token produced by the client-side Firebase SDK,
     * verifies it against the Firebase Identity Toolkit REST API (which
     * validates the token belongs to THIS Firebase project), then logs the
     * user in — creating the account (and tenant) on first sign-in.
     */
    public function firebaseGoogleLogin(Request $request): JsonResponse
    {
        $request->validate([
            'id_token' => 'required|string',
        ]);

        $firebaseApiKey = site_settings('firebase_api_key');

        if (!$firebaseApiKey) {
            return response()->json([
                'status'  => false,
                'message' => translate('Firebase is not configured. Add your Firebase API key in admin settings.'),
            ], 422);
        }

        try {
            $response = Http::timeout(15)
                ->asJson()
                ->post("https://identitytoolkit.googleapis.com/v1/accounts:lookup?key={$firebaseApiKey}", [
                    'idToken' => $request->input('id_token'),
                ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => translate('Could not verify your Google sign-in. Please try again.'),
            ], 502);
        }

        $fbUser = Arr::get($response->json(), 'users.0');

        if (!$response->successful() || !$fbUser) {
            return response()->json([
                'status'  => false,
                'message' => translate('Invalid or expired Google sign-in token.'),
            ], 401);
        }

        $email = Arr::get($fbUser, 'email');

        if (!$email || Arr::get($fbUser, 'emailVerified') === false) {
            return response()->json([
                'status'  => false,
                'message' => translate('Your Google account email is not verified.'),
            ], 403);
        }

        $name     = Arr::get($fbUser, 'displayName', 'User');
        $oauthUid = Arr::get($fbUser, 'localId');

        $user = User::where('email', $email)->first();

        if (!$user) {
            $tenantName = Str::slug($name . ' Tenant', '-');

            $tenant = \App\Models\Tenant::create([
                'company_name'  => $name,
                'subdomain'     => $tenantName,
                'settings'      => [],
                'trial_ends_at' => now()->addDays(14),
            ]);

            $user = User::create([
                'name'              => $name,
                'email'             => $email,
                'o_auth_id'         => $oauthUid,
                'email_verified_at' => Carbon::now(),
                'status'            => StatusEnum::true->status(),
                'tenant_id'         => $tenant->id,
                'password'          => null,
            ]);

            $defaultPlan = \App\Models\TenantPlan::where('is_default', StatusEnum::true->status())->first();
            if ($defaultPlan) {
                \App\Models\TenantSubscription::create([
                    'tenant_id'      => $tenant->id,
                    'tenant_plan_id' => $defaultPlan->id,
                    'starts_at'      => now(),
                    'status'         => 'active',
                ]);
            }
        } elseif (!$user->o_auth_id && $oauthUid) {
            $user->o_auth_id = $oauthUid;
            $user->save();
        }

        Auth::guard('web')->login($user);

        // GrowthBoost ↔ Nazmart: queue identity provisioning (non-blocking).
        app(\App\Services\Nazmart\NazmartIntegrationService::class)
            ->queueIdentityProvisioning($user);

        return response()->json([
            'status'   => true,
            'message'  => translate('Login Success'),
            'redirect' => route('user.home'),
        ]);
    }
}
