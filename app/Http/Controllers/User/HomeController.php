<?php

namespace App\Http\Controllers\User;

use App\Enums\FileKey;
use App\Enums\PostStatus;
use App\Enums\StatusEnum;
use App\Http\Controllers\Controller;
use App\Models\CreditLog;
use App\Models\Growth\GrowthExchangeRequest;
use App\Models\Growth\GrowthPod;
use App\Models\Growth\JointCampaign;
use App\Models\Growth\JointCampaignMember;
use App\Models\Growth\MerchantProfile;
use App\Models\Growth\TrustScore;
use App\Models\Growth\MerchantMatch;
use App\Models\MediaPlatform;
use App\Models\Notification;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Rules\General\FileExtentionCheckRule;
use App\Traits\Fileable;
use App\Traits\ModelAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class HomeController extends Controller
{
    protected $user;

    protected $subscription;

    protected $accessPlatforms;

    protected $webhookAccess;

    use Fileable , ModelAction;

    public function __construct()
    {

        $this->middleware(function ($request, $next) {
            $this->user = auth_user('web');
            $this->subscription = $this->user->runningSubscription;
            $this->accessPlatforms = (array) ($this->subscription ? @$this->subscription->package->social_access->platform_access : []);
            $this->webhookAccess = @optional($this->subscription->package->social_access)
                ->webhook_access;

            return $next($request);
        });
    }

    /**
     * User Dashboard — mobile-first Home screen.
     *
     * All KPIs are range-aware and tenant-scoped; data comes from real
     * orders, analytics and catalogue records (see MobileDashboardService).
     */
    public function home(Request $request): View
    {
        $range = \App\Services\Mobile\MobileDashboardService::normalizeRange($request->input('range'));
        $days = \App\Services\Mobile\MobileDashboardService::RANGES[$range];

        $data = ['range' => $range, 'days' => $days];

        $tenant = $this->user->tenant;
        if (! $tenant && app()->bound('tenant')) {
            $tenant = app('tenant');
        }

        if ($tenant) {
            try {
                $dashboard = new \App\Services\Mobile\MobileDashboardService($tenant, $days);
                $data = array_merge($data, $dashboard->build());
            } catch (\Throwable $e) {
                $data['dashboard_error'] = true;
            }

            try {
                $aiDashboard = new \App\Services\AI\AiDashboardService($tenant);
                $data['ai_dashboard'] = $aiDashboard->dashboard();
            } catch (\Throwable $e) {
                $data['ai_dashboard'] = null;
            }
        } else {
            $data['no_tenant'] = true;
        }

        $data['connected_accounts'] = SocialAccount::where('user_id', $this->user->id)->active()->count();
        $data['total_accounts'] = SocialAccount::where('user_id', $this->user->id)->count();

        return view('user.app.home', [
            'meta_data' => $this->metaData(['title' => trans('default.user_dashboard')]),
            'data' => $data,
        ]);
    }


    /**
     * counter dashboard data
     */
    public function dashboardCounter(): array
    {

        $data['account_report'] = [

            'total_account' => SocialAccount::where('user_id', $this->user->id)->count(),
            'active_account' => SocialAccount::where('user_id', $this->user->id)->active()->count(),
            'inactive_account' => SocialAccount::where('user_id', $this->user->id)->inactive()->count(),
            'accounts_by_platform' => MediaPlatform::withCount(['accounts' => function ($q) {
                $q->where('user_id', $this->user->id);
            }])
                ->integrated()
                ->get(),
        ];

        $data['latest_post'] = SocialPost::with(['file', 'account', 'account.platform'])
            ->where('user_id', $this->user->id)
            ->latest()
            ->take(10)
            ->get();

        $data['latest_activities'] = CreditLog::with(['user'])
            ->where('user_id', $this->user->id)
            ->search(['remark', 'trx_code'])
            ->filter(['type'])
            ->date()
            ->latest()
            ->take(10)
            ->get();

        $data['latest_transactiions'] = Transaction::with(['user', 'admin', 'currency'])
            ->search(['remarks', 'trx_code'])
            ->filter(['user:username', 'trx_type'])
            ->where('user_id', $this->user->id)
            ->date()
            ->latest()
            ->take(5)
            ->get();

        $data['total_post'] = SocialPost::where('user_id', $this->user->id)
            ->date()
            ->count();

        $data['pending_post'] = SocialPost::where('user_id', $this->user->id)
            ->pending()
            ->date()
            ->count();
        $data['schedule_post'] = SocialPost::where('user_id', $this->user->id)
            ->schedule()
            ->date()
            ->count();
        $data['success_post'] = SocialPost::where('user_id', $this->user->id)
            ->success()
            ->date()
            ->count();
        $data['failed_post'] = SocialPost::where('user_id', $this->user->id)->failed()->date()->count();

        $data['affiliate_earnings'] = $this->user->affiliates->sum('commission_amount');

        $data['opportunity_badge'] = translate('Recommended Action');
        $data['opportunity_title'] = $this->generateOpportunityTitle($data);
        $data['opportunity_reason'] = $this->generateOpportunityReason($data);
        $data['estimated_reach'] = $this->calculateEstimatedReach($data);
        $data['sales_lift'] = '+15%';
        $data['total_revenue'] = $this->calculateRevenue();
        $data['today_orders'] = SocialPost::where('user_id', $this->user->id)->where('status', strval(PostStatus::SUCCESS->value))->whereDate('created_at', today())->count();
        $data['new_customers'] = CreditLog::where('user_id', $this->user->id)->where('remarks', 'customer_signup')->whereDate('created_at', today())->count();

        $data['monthly_post_graph'] = sortByMonth(SocialPost::filter(['platform:slug'])
            ->date()
            ->selectRaw('MONTHNAME(created_at) as months, COUNT(*) as total')
            ->whereYear('created_at', '=', date('Y'))
            ->groupBy('months')
            ->where('user_id', $this->user->id)
            ->pluck('total', 'months')
            ->toArray(), true);

        $data['monthly_pending_post'] = sortByMonth(SocialPost::filter(['platform:slug'])
            ->date()
            ->selectRaw('MONTHNAME(created_at) as months, COUNT(*) as total')
            ->whereYear('created_at', '=', date('Y'))
            ->pending()
            ->where('user_id', $this->user->id)
            ->groupBy('months')
            ->pluck('total', 'months')
            ->toArray(), true);

        $data['monthly_schedule_post'] = sortByMonth(SocialPost::filter(['platform:slug'])
            ->date()
            ->selectRaw('MONTHNAME(created_at) as months, COUNT(*) as total')
            ->whereYear('created_at', '=', date('Y'))
            ->schedule()
            ->where('user_id', $this->user->id)
            ->groupBy('months')
            ->pluck('total', 'months')
            ->toArray(), true);

        $data['monthly_success_post'] = sortByMonth(SocialPost::filter(['platform:slug'])
            ->date()
            ->selectRaw('MONTHNAME(created_at) as months, COUNT(*) as total')
            ->whereYear('created_at', '=', date('Y'))
            ->success()
            ->where('user_id', $this->user->id)
            ->groupBy('months')
            ->pluck('total', 'months')
            ->toArray(), true);

        $data['monthly_failed_post'] = sortByMonth(SocialPost::filter(['platform:slug'])
            ->date()
            ->selectRaw('MONTHNAME(created_at) as months, COUNT(*) as total')
            ->whereYear('created_at', '=', date('Y'))
            ->failed()
            ->where('user_id', $this->user->id)
            ->groupBy('months')
            ->pluck('total', 'months')
            ->toArray(), true);

        $data['subscription_log'] = Subscription::with(['user', 'package', 'oldPackage'])
            ->where('user_id', $this->user->id)
            ->date()
            ->latest()
            ->take(8)
            ->get();

        $tenantId = $this->user->tenant_id;

        $data['growthNetwork'] = [
            'suggestedPartners' => MerchantMatch::where(function ($q) use ($tenantId) {
                $q->where('tenant_one', $tenantId)
                    ->orWhere('tenant_two', $tenantId);
            })
                ->where('status', 'pending')
                ->where('match_score', '>=', 70)
                ->orderBy('match_score', 'desc')
                ->limit(3)
                ->with(['tenantOne', 'tenantTwo'])
                ->get(),
            'partnerPods' => GrowthPod::where('tenant_id', '!=', $tenantId)
                ->where('visibility', 'public')
                ->whereHas('members')
                ->withCount('members')
                ->latest()
                ->limit(1)
                ->get(),
            'activeCampaigns' => JointCampaign::where('campaign_status', 'running')
                ->withCount('members')
                ->latest()
                ->limit(1)
                ->get(),
            'growthExchanges' => GrowthExchangeRequest::where('status', 'pending')
                ->where(function ($q) use ($tenantId) {
                    $q->where('tenant_one', $tenantId)
                        ->orWhere('tenant_two', $tenantId);
                })
                ->with(['tenantOne', 'tenantTwo'])
                ->latest()
                ->limit(1)
                ->get(),
            'trendingMerchants' => TrustScore::byScore(75)
                ->byRank(50)
                ->byScore(75)
                ->with('tenant')
                ->addSelect([
                    'followers' => MerchantProfile::select('followers')
                        ->whereColumn('merchant_profiles.tenant_id', 'trust_scores.tenant_id')
                        ->limit(1),
                    'store_category' => MerchantProfile::select('store_category')
                        ->whereColumn('merchant_profiles.tenant_id', 'trust_scores.tenant_id')
                        ->limit(1),
                ])
                ->orderBy('overall_score', 'desc')
                ->limit(1)
                ->get(),
            'partnerPodCount' => $tenantId ? GrowthPod::whereHas('members', fn ($q) => $q->where('tenant_id', $tenantId))->count() : 0,
            'joinedCampaigns' => $tenantId ? JointCampaignMember::where('tenant_id', $tenantId)->count() : 0,
            'exchangeCount' => $tenantId ? GrowthExchangeRequest::where('tenant_one', $tenantId)->where('status', 'pending')->count() : 0,
        ];

        $data['merchantProfile'] = $tenantId ? MerchantProfile::where('tenant_id', $tenantId)->first() : null;

        return $data;

    }

    /**
     * Profile / More screen (mobile shell).
     */
    public function profile(Request $request): View
    {
        $user = $this->user->load(['file', 'runningSubscription.package', 'communityProfile']);

        $connectedAccounts = SocialAccount::where('user_id', $user->id)->with('platform')->get();
        $stores = \App\Models\ConnectedWebsite::where('tenant_id', $user->tenant_id)->get();

        return view('user.app.more', [
            'meta_data' => $this->metaData(['title' => translate('Profile')]),
            'user' => $user,
            'connectedAccounts' => $connectedAccounts,
            'stores' => $stores,
        ]);
    }


    /**
     * profile Update
     */
    public function profileUpdate(Request $request): RedirectResponse
    {

        $user = $this->user;

        if ($user->email == 'demo@cartuser.test') {
            if ($request->expectsJson() || $request->isXmlHttpRequest()) {
                return back()->with(response_status('This Function Is Not Available For Website Demo Mode'));
            }
        }

        $request->validate([
            'name' => ['required', 'max:100', 'string'],
            'username' => ['required', 'string', 'max:155', 'alpha_dash', 'unique:users,username,'.$this->user->id],
            'country_id' => ['nullable', 'exists:countries,id'],
            'phone' => ['unique:users,phone,'.$this->user->id, 'max:191'],
            'email' => ['email', 'required', 'unique:users,email,'.$this->user->id],
            'auto_subscription' => ['nullable', Rule::in(StatusEnum::toArray())],
            'address' => ['nullable', 'array'],
            'address.*' => ['nullable', 'max:191'],
            'image' => ['nullable', 'image', new FileExtentionCheckRule(json_decode(site_settings('mime_types'), true))],
        ]);

        $user->name = $request->input('name');
        $user->username = $request->input('username');
        $user->phone = $request->input('phone');
        $user->email = $request->input('email');
        $user->address = $request->input('address', []);
        $user->country_id = $request->input('country_id');

        $user->auto_subscription = $request->input('auto_subscription') ?? StatusEnum::false->status();

        $user->save();

        if ($request->hasFile('image')) {
            $oldFile = $user->file()->where('type', FileKey::AVATAR->value)->first();
            $this->saveFile($user, $this->storeFile(
                file       : $request->file('image'),
                location   : config('settings')['file_path']['profile']['user']['path'],
                removeFile : @$oldFile
            ), FileKey::AVATAR->value);

        }

        return back()->with(response_status('Profile Updated'));
    }

    /**
     * update password
     */
    public function passwordUpdate(Request $request): RedirectResponse
    {
        $user = $this->user;

        if ($user->email == 'demo@cartuser.test') {
            if ($request->expectsJson() || $request->isXmlHttpRequest()) {
                return back()->with(response_status('This Function Is Not Available For Website Demo Mode'));
            }
        }

        $rules = [
            'current_password' => 'required|max:100',
            'password' => 'required|confirmed|min:6',
        ];

        if (site_settings('strong_password') == StatusEnum::true->status()) {
            $rules['password'] = ['required', 'confirmed', Password::min(8)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised(),
            ];
        }

        $request->validate($rules);
        if ($this->user->password && ! Hash::check($request->input('current_password'), $this->user->password)) {
            return back()->with('error', translate('Your Current Password does not match !!'));
        }

        $user->password = $request->input('password');
        $user->save();

        return back()->with(response_status('Password Updated'));
    }

    /**
     * read a notifications
     */
    public function readNotification(Request $request): string
    {

        $notification = Notification::where('notificationable_type', 'App\Models\User')
            ->where('id', $request->input('id'))
            ->where('notificationable_id', $this->user->id)
            ->first();
        $status = false;
        $message = translate('Notification Not Found');
        if ($notification) {
            $notification->is_read = (StatusEnum::true)->status();
            $notification->save();
            $status = true;
            $message = translate('Notification Readed');
        }

        return json_encode([
            'status' => $status,
            'message' => $message,
        ]);

    }

    /**
     * view  all notifications
     */
    public function notification(Request $request): View
    {

        Notification::where('notificationable_type', 'App\Models\User')
            ->where('notificationable_id', $this->user->id)
            ->update([
                'is_read' => (StatusEnum::true)->status(),
            ]);

        return view('user.notifications', [
            'meta_data' => $this->metaData(['title' => translate('Notifications')]),
            'notifications' => Notification::where('notificationable_type', 'App\Models\User')
                ->where('notificationable_id', $this->user->id)
                ->latest()
                ->paginate(paginateNumber()),
        ]);

    }

    /**
     * Affiliate Config Update
     */
    public function affiliateUpdate(Request $request): RedirectResponse
    {

        $response = response_status('Affiliate System Is Currently Disabled');
        if (site_settings('affiliate_system') == StatusEnum::true->status()) {
            $response = response_status('Referral Code Updated');
            $request->validate([
                'referral_code' => ['required', 'unique:users,referral_code,'.$this->user->id, 'max:155'],
            ]);

            $user = $this->user;
            $user->referral_code = $request->input('referral_code');
            $user->save();

        }

        return back()->with($response);
    }

    /**
     * Webhook Config Update
     */
    public function webhookUpdate(Request $request): RedirectResponse
    {

        $response = response_status('You current plan doesnot have webhook access');
        if ($this->webhookAccess == StatusEnum::true->status()) {
            $response = response_status('Webhook Api Key Updated');
            $request->validate([
                'webhook_api_key' => ['required', 'unique:users,webhook_api_key,'.$this->user->id],
            ]);

            $user = $this->user;
            $user->webhook_api_key = $request->input('webhook_api_key');
            $user->save();

        }

        return back()->with($response);
    }

    protected function generateOpportunityTitle(array $data): string
    {
        $totalPost = Arr::get($data, 'total_post', 0);
        $successPost = Arr::get($data, 'success_post', 0);
        $pendingPost = Arr::get($data, 'pending_post', 0);

        if ($pendingPost > 0) {
            return translate('Unleash Pending Content');
        }

        if ($totalPost < 10) {
            return translate('New Account? Start Posting!');
        }

        if ($successPost > $totalPost * 0.8) {
            return translate('Double Your Posting Frequency');
        }

        return translate('Boost Engagement with Targeted Posts');
    }

    protected function generateOpportunityReason(array $data): string
    {
        $totalPost = Arr::get($data, 'total_post', 0);
        $successPost = Arr::get($data, 'success_post', 0);
        $pendingPost = Arr::get($data, 'pending_post', 0);

        if ($pendingPost > 0) {
            return translate('Your scheduled posts are ready to publish. Focus on peak engagement times for maximum reach.');
        }

        if ($totalPost < 5) {
            return translate('Early stage accounts benefit most from consistent posting. Create and schedule content today.');
        }

        if ($successPost > $totalPost * 0.8) {
            return translate('Excellent success rate! Try increasing your posting frequency to grow faster. Add seasonal and trend-based content.');
        }

        return translate('Use AI to generate high-performing, platform-optimized content. Your audience is waiting!');
    }

    protected function calculateEstimatedReach(array $data): string
    {
        $totalPost = Arr::get($data, 'total_post', 0);
        $successPost = Arr::get($data, 'success_post', 0);

        $baseReach = 500;
        $reachMultiplier = max(1, $totalPost / 10);
        $estimatedReach = $baseReach * $reachMultiplier;

        return number_format($estimatedReach).'+';
    }

    protected function calculateRevenue(): int
    {
        $balance = $this->user->balance ?? 0;

        $todayTransactions = Transaction::where('user_id', $this->user->id)
            ->whereDate('created_at', today())
            ->sum('amount');

        return $balance + $todayTransactions;
    }
}
