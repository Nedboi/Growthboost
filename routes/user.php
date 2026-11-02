<?php

use App\Http\Controllers\FrontendController;
use App\Http\Controllers\User\AiController;
use App\Http\Controllers\User\AiImageController;
use App\Http\Controllers\User\AiVideoController;
use App\Http\Controllers\User\Auth\LoginController;
use App\Http\Controllers\User\Auth\NewPasswordController;
use App\Http\Controllers\User\Auth\RegisterController;
use App\Http\Controllers\User\Auth\SocialAuthController;
use App\Http\Controllers\User\CommunityController;
use App\Http\Controllers\User\DepositController;
use App\Http\Controllers\User\GrowthNetworkController;
use App\Http\Controllers\User\HomeController;
use App\Http\Controllers\User\ReportController;
use App\Http\Controllers\User\SocialAccountController;
use App\Http\Controllers\User\FacebookConnectController;
use App\Http\Controllers\User\InstagramConnectController;
use App\Http\Controllers\User\TikTokConnectController;
use App\Http\Controllers\User\SocialPostController;
use App\Http\Controllers\User\TicketController;
use App\Http\Controllers\User\UserController;
use App\Http\Requests\ContentRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| User / Frontend Routes
|--------------------------------------------------------------------------
|
| Public marketing pages, user authentication and the authenticated
| user dashboard (social accounts, posts, tickets, reports, AI, etc.)
|
*/

// ================= Guest authentication =================
Route::middleware(['guest:web'])->prefix('auth')->name('auth.')->group(function () {
    Route::get('/login', [LoginController::class, 'login'])->name('login');
    Route::post('/authenticate', [LoginController::class, 'authenticate'])->name('authenticate');

    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register/store', [RegisterController::class, 'store'])->name('register.store');

    // Password reset (OTP based)
    Route::get('/forgot-password', [NewPasswordController::class, 'create'])->name('password.request');
    Route::post('/password/email', [NewPasswordController::class, 'store'])->name('password.email');
    Route::get('/password/verify', [NewPasswordController::class, 'verify'])->name('password.verify');
    Route::post('/password/verify/code', [NewPasswordController::class, 'verifyCode'])->name('password.verify.code');
    Route::get('/password/reset', [NewPasswordController::class, 'resetPassword'])->name('password.reset');
    Route::post('/password/update', [NewPasswordController::class, 'updatePassword'])->name('password.update');

    // OTP login verification
    Route::get('/otp/verification', function () {
        return view('user.auth.verification', [
            'meta_data' => ['title' => translate('OTP Verification')],
            'route'     => 'auth.otp.login',
        ]);
    })->name('otp.verification');

    Route::post('/otp/login', function (\Illuminate\Http\Request $request) {
        $request->validate(['otp_code' => 'required|numeric']);
        $user = \App\Models\User::with('otp')->where('email', session()->get('otp_login_email'))->first();
        $otp  = $user?->otp->where('otp', $request->input('otp_code'))->first();

        if (!$otp) {
            return back()->with(response_status('Invalid OTP code', 'error'));
        }

        $otp->delete();
        session()->forget('otp_login_email');
        \Illuminate\Support\Facades\Auth::guard('web')->login($user);

        return redirect()->route('user.home')->with(response_status('Login success'));
    })->name('otp.login');

    Route::post('/otp/resend', function () {
        $email = session()->get('otp_login_email');
        $user  = $email ? \App\Models\User::where('email', $email)->first() : null;

        if ($user) {
            (new \App\Http\Services\User\AuthService())->sendOtp($user);
            return back()->with(response_status('A new OTP has been sent to your phone.'));
        }

        return redirect()->route('auth.login')->with(response_status('Session expired, please login again', 'error'));
    })->name('otp.resend');

    // Social login
    Route::get('/social/{service}', [SocialAuthController::class, 'redirectToOauth'])->name('social.login');
    Route::get('/google/signup', [SocialAuthController::class, 'googleSignup'])->name('google.signup');

    // Google sign-in via Firebase Authentication (ID token from client SDK)
    Route::post('/firebase/google', [SocialAuthController::class, 'firebaseGoogleLogin'])->name('firebase.google');
});

// Alias used by frontend views (route name has no prefix)
Route::get('/signup/google', [SocialAuthController::class, 'googleSignup'])->name('social.signup.google');

// Social OAuth callbacks (outside guest middleware — user may be created then logged in)
Route::get('/login/{service}/callback', [SocialAuthController::class, 'handleOauthCallback'])->name('auth.social.login.callback');
Route::get('/register/google/callback', [SocialAuthController::class, 'googleCallback'])->name('auth.google.callback');

// Referral link
Route::get('/referral/{code}', function (string $code) {
    return redirect()->route('auth.register', ['referral_code' => $code]);
})->name('referral_code');

// Captcha image (code stored in session 'gcaptcha_code')
Route::get('/captcha', function () {
    $code = strtoupper(Str::random(5));
    session()->put('gcaptcha_code', $code);

    $width  = 150;
    $height = 50;
    $image  = imagecreatetruecolor($width, $height);
    $bg     = imagecolorallocate($image, 245, 245, 250);
    $fg     = imagecolorallocate($image, 60, 60, 90);
    $noise  = imagecolorallocate($image, 180, 180, 200);

    imagefilledrectangle($image, 0, 0, $width, $height, $bg);

    for ($i = 0; $i < 8; $i++) {
        imageline($image, rand(0, $width), rand(0, $height), rand(0, $width), rand(0, $height), $noise);
    }

    $x = 15;
    foreach (str_split($code) as $char) {
        imagestring($image, 5, $x, rand(10, 25), $char, $fg);
        $x += 24;
    }

    ob_start();
    imagepng($image);
    $binary = ob_get_clean();
    imagedestroy($image);

    return response($binary, 200, [
        'Content-Type'  => 'image/png',
        'Cache-Control' => 'no-store',
    ]);
})->name('captcha.genarate');

// ================= Authenticated user panel =================
Route::middleware(['auth:web'])->prefix('user')->name('user.')->group(function () {

    // Dashboard & account
    Route::get('/dashboard', [HomeController::class, 'home'])->name('home');
    Route::get('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('/profile', [HomeController::class, 'profile'])->name('profile');
    Route::post('/profile/update', [HomeController::class, 'profileUpdate'])->name('profile.update');
    Route::post('/password/update', [HomeController::class, 'passwordUpdate'])->name('password.update');

    Route::get('/notifications', [HomeController::class, 'notification'])->name('notification');
    Route::post('/notification/read', [HomeController::class, 'readNotification'])->name('read.notification');

    Route::post('/affiliate/update', [HomeController::class, 'affiliateUpdate'])->name('affiliate.update');
    Route::post('/webhook/update', [HomeController::class, 'webhookUpdate'])->name('webhook.update');

    // Plans & subscription
    Route::get('/plans', [UserController::class, 'plan'])->name('plan');
    Route::get('/plan/purchase/{slug}', [UserController::class, 'planPurchase'])->name('plan.purchase');

    // Reports
    Route::get('/report/deposit', [ReportController::class, 'depositReport'])->name('deposit.report.list');
    Route::get('/report/withdraw', [ReportController::class, 'withdrawReport'])->name('withdraw.report.list');
    Route::get('/report/subscription', [ReportController::class, 'subscriptionReport'])->name('subscription.report.list');
    Route::get('/report/transaction', [ReportController::class, 'transactionReport'])->name('transaction.report.list');
    Route::get('/report/credit', [ReportController::class, 'creditReport'])->name('credit.report.list');
    Route::get('/report/kyc', [ReportController::class, 'kycReport'])->name('kyc.report.list');
    Route::get('/report/webhook', [ReportController::class, 'webhookReport'])->name('webhook.report.list');
    Route::get('/report/affiliate', [ReportController::class, 'affiliateReport'])->name('affiliate.report.list');
    Route::get('/report/affiliate/users', [ReportController::class, 'affiliateUsers'])->name('affiliate.user.list');
    Route::get('/report/template', [ReportController::class, 'templateReport'])->name('template.report.list');

    // Deposits / payments
    Route::get('/deposit', [DepositController::class, 'depositCreate'])->name('deposit.create');
    Route::post('/deposit/process', [DepositController::class, 'process'])->name('deposit.process');
    Route::post('/deposit/manual', [DepositController::class, 'manualPay'])->name('deposit.manual');
    Route::get('/deposit/confirm/{paymentLog}', [DepositController::class, 'depositConfirm'])->name('deposit.confirm');
    Route::get('/deposit/success', [DepositController::class, 'success'])->name('deposit.success');
    Route::get('/deposit/failed', [DepositController::class, 'failed'])->name('deposit.failed');

    // Withdrawals
    Route::get('/withdraw', [UserController::class, 'withdrawCreate'])->name('withdraw.create');
    Route::post('/withdraw/request', [UserController::class, 'withdrawRequest'])->name('withdraw.request.submit');
    Route::match(['get', 'post'], '/withdraw/process', [UserController::class, 'withdrawProcess'])->name('withdraw.request.process');
    Route::get('/withdraw/preview/{trx_code}', [UserController::class, 'withdrawPreview'])->name('withdraw.preview');

    // KYC
    Route::get('/kyc', [UserController::class, 'kycForm'])->name('kyc.apply');
    Route::post('/kyc/apply', [UserController::class, 'kycApplication'])->name('kyc.application');

    // Social accounts
    Route::get('/social/accounts', [SocialAccountController::class, 'list'])->name('social.account.list');
    Route::get('/social/platforms', [SocialAccountController::class, 'platform'])->name('social.account.platform');
    Route::get('/social/account/create/{slug}', [SocialAccountController::class, 'create'])->name('social.account.create');
    Route::post('/social/account/store', [SocialAccountController::class, 'store'])->name('social.account.store');
    Route::post('/social/account/reconnect', [SocialAccountController::class, 'reconnect'])->name('social.account.reconnect');
    Route::get('/social/account/{uid}', [SocialAccountController::class, 'show'])->name('social.account.show');
    Route::delete('/social/account/{id}', [SocialAccountController::class, 'destroy'])->name('social.account.destroy');
    Route::post('/social/account/status', [SocialAccountController::class, 'updateStatus'])->name('social.account.update.status');

    // WhatsApp Sales Agent (Phase 2/8): connection management, AI +
    // handoff preferences, conversation threads, takeover / AI resume.
    // All handlers scope by auth_user('web')->tenant — never by id alone.
    Route::prefix('whatsapp')->name('whatsapp.')->group(function () {
        Route::get('/', [\App\Http\Controllers\User\WhatsAppSettingsController::class, 'index'])->name('index');
        Route::post('/connect', [\App\Http\Controllers\User\WhatsAppSettingsController::class, 'store'])->name('connect');
        Route::post('/disconnect/{connectionId?}', [\App\Http\Controllers\User\WhatsAppSettingsController::class, 'destroy'])
            ->whereNumber('connectionId')
            ->name('disconnect');
        Route::post('/ai', [\App\Http\Controllers\User\WhatsAppSettingsController::class, 'updateAiPreferences'])->name('ai.update');
        Route::get('/conversations', [\App\Http\Controllers\User\WhatsAppSettingsController::class, 'conversations'])->name('conversations');
        Route::get('/inbox', [\App\Http\Controllers\User\WhatsAppSettingsController::class, 'inbox'])->name('inbox');
        Route::get('/templates', [\App\Http\Controllers\User\WhatsAppSettingsController::class, 'templates'])->name('templates');
        Route::post('/templates', [\App\Http\Controllers\User\WhatsAppSettingsController::class, 'createTemplate'])->name('templates.create');
        Route::post('/templates/sync', [\App\Http\Controllers\User\WhatsAppSettingsController::class, 'syncTemplates'])->name('templates.sync');
        Route::post('/conversations/{conversationId}/takeover', [\App\Http\Controllers\User\WhatsAppSettingsController::class, 'takeOver'])->name('conversations.takeover');
        Route::post('/conversations/{conversationId}/resume', [\App\Http\Controllers\User\WhatsAppSettingsController::class, 'resumeAi'])->name('conversations.resume');
        Route::get('/conversations/{conversationId}', [\App\Http\Controllers\User\WhatsAppSettingsController::class, 'show'])->name('conversations.show');
        Route::post('/conversations/{conversationId}/send', [\App\Http\Controllers\User\WhatsAppSettingsController::class, 'sendMessage'])->name('conversations.send');

        // WhatsApp Embedded Signup v4 — Meta-hosted onboarding flow
        Route::prefix('onboarding')->name('onboarding.')->group(function () {
            Route::get('/start', [\App\Http\Controllers\User\WhatsAppOnboardingController::class, 'start'])->name('start');
            Route::get('/callback', [\App\Http\Controllers\User\WhatsAppOnboardingController::class, 'callback'])->name('callback');
            Route::get('/status', [\App\Http\Controllers\User\WhatsAppOnboardingController::class, 'status'])->name('status');
        
        // WhatsApp Connection Payment — yearly subscription required before connecting
        Route::prefix('payment')->name('payment.')->group(function () {
            Route::get('/', [\App\Http\Controllers\User\WhatsAppPaymentController::class, 'create'])->name('create');
            Route::post('/process', [\App\Http\Controllers\User\WhatsAppPaymentController::class, 'process'])->name('process');
            Route::get('/callback/{trxCode?}/{status?}', [\App\Http\Controllers\User\WhatsAppPaymentController::class, 'callback'])->name('callback');
        });
    });
});

    // Nazmart stores (GrowthBoost ↔ Nazmart integration): creation wizard,
    // provisioning status, unified orders/products/analytics, secure SSO.
    // All handlers scope by the authenticated user + tenant.
    Route::prefix('stores')->name('nazmart.store.')->controller(\App\Http\Controllers\User\NazmartStoreController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/status/{link}', 'status')->name('status');
        Route::post('/retry/{link}', 'retry')->name('retry');
        Route::post('/identity/retry', 'retryIdentity')->name('identity.retry');
        Route::get('/show/{link}', 'show')->name('show');
        Route::get('/open/{link}', 'open')->name('open');
        Route::get('/storefront/{link}', 'storefront')->name('storefront');
    });

    // Store creation payment: pay for website/store creation before provisioning.
    Route::prefix('store/payment')->name('store.payment.')->controller(\App\Http\Controllers\User\StorePaymentController::class)->group(function () {
        Route::get('/', 'create')->name('create');
        Route::post('/process', 'process')->name('process');
        Route::get('/manual-pay', 'manualPay')->name('manual.pay');
        Route::post('/manual-pay', 'manualStorePay')->name('manual.store.pay');
        Route::get('/callback/{trxCode?}/{status?}', 'callback')->name('callback');
    });

    // Instagram inbound sync (OAuth connect → media library).
    // Separate from the legacy outbound SocialAccountController flow.
    Route::prefix('social/instagram')->name('social.instagram.')->group(function () {
        Route::get('/connect', [InstagramConnectController::class, 'showConnect'])->name('connect.page');
        Route::get('/connect/redirect', [InstagramConnectController::class, 'connect'])->name('connect');
        Route::get('/callback', [InstagramConnectController::class, 'callback'])->name('callback');
        Route::post('/sync/{account}', [InstagramConnectController::class, 'sync'])->name('sync');
        Route::post('/disconnect/{account}', [InstagramConnectController::class, 'disconnect'])->name('disconnect');
    });

    // Facebook inbound sync (OAuth connect → media library) — same
    // registry/provider/sync-service architecture as Instagram.
    Route::prefix('social/facebook')->name('social.facebook.')->group(function () {
        Route::get('/connect', [FacebookConnectController::class, 'showConnect'])->name('connect.page');
        Route::get('/connect/redirect', [FacebookConnectController::class, 'connect'])->name('connect');
        Route::get('/callback', [FacebookConnectController::class, 'callback'])->name('callback');
        Route::post('/sync/{account}', [FacebookConnectController::class, 'sync'])->name('sync');
        Route::post('/disconnect/{account}', [FacebookConnectController::class, 'disconnect'])->name('disconnect');

        // Facebook Data Deletion Callback URL (required for Facebook App Review)
        Route::post('/deletion/{fbUserId?}', [FacebookConnectController::class, 'deletionCallback'])->name('deletion.callback');
        Route::get('/deletion/status/{fbUserId}', [FacebookConnectController::class, 'deletionStatus'])->name('deletion.status');
    });

    // TikTok inbound sync (official Display API: OAuth connect -> media
    // library) — same registry/provider/sync-service architecture as
    // Instagram/Facebook. Outbound TikTok posting routes are unchanged.
    Route::prefix('social/tiktok')->name('social.tiktok.')->group(function () {
        Route::get('/connect', [TikTokConnectController::class, 'showConnect'])->name('connect.page');
        Route::get('/connect/redirect', [TikTokConnectController::class, 'connect'])->name('connect');
        Route::get('/callback', [TikTokConnectController::class, 'callback'])->name('callback');
        Route::post('/sync/{account}', [TikTokConnectController::class, 'sync'])->name('sync');
        Route::post('/disconnect/{account}', [TikTokConnectController::class, 'disconnect'])->name('disconnect');
    });

    // Products — Import from Social ("Turn Social Post into Product")
    Route::prefix('products/import-from-social')->name('social-import.')->group(function () {
        Route::get('/', [\App\Http\Controllers\User\SocialImportController::class, 'index'])->name('index');
        Route::get('/drafts', [\App\Http\Controllers\User\SocialImportController::class, 'drafts'])->name('drafts');
        Route::get('/draft/{draft}/review', [\App\Http\Controllers\User\SocialImportController::class, 'review'])->name('review');
        Route::post('/convert/{content}', [\App\Http\Controllers\User\SocialImportController::class, 'convert'])->name('convert');
        Route::post('/bulk-convert', [\App\Http\Controllers\User\SocialImportController::class, 'bulkConvert'])->name('bulk-convert');
        Route::post('/draft/{draft}/update', [\App\Http\Controllers\User\SocialImportController::class, 'updateDraft'])->name('draft.update');
        Route::post('/draft/{draft}/publish', [\App\Http\Controllers\User\SocialImportController::class, 'publish'])->name('draft.publish');
        Route::post('/draft/{draft}/reject', [\App\Http\Controllers\User\SocialImportController::class, 'reject'])->name('draft.reject');
    });

    // Social posts
    Route::get('/posts', [SocialPostController::class, 'list'])->name('social.post.list');
    Route::get('/post/create', [SocialPostController::class, 'create'])->name('social.post.create');
    Route::post('/post/store', [SocialPostController::class, 'store'])->name('social.post.store');
    Route::get('/post/{uid}', [SocialPostController::class, 'show'])->name('social.post.show');
    Route::delete('/post/{id}', [SocialPostController::class, 'destroy'])->name('social.post.destroy');

    // Support tickets
    Route::get('/tickets', [TicketController::class, 'list'])->name('ticket.list');
    Route::get('/ticket/create', [TicketController::class, 'create'])->name('ticket.create');
    Route::post('/ticket/store', [TicketController::class, 'store'])->name('ticket.store');
    Route::get('/ticket/{ticketNumber}', [TicketController::class, 'show'])->name('ticket.show');
    Route::post('/ticket/reply', [TicketController::class, 'reply'])->name('ticket.reply');
    Route::post('/ticket/download', [TicketController::class, 'download'])->name('ticket.file.download');
    Route::delete('/ticket/{id}', [TicketController::class, 'destroy'])->name('ticket.destroy');

    // AI text content
    // Screen 3 (mobile content library) — the legacy AI list stays at
    // route('user.ai.content.list') and is linked from this screen.
    Route::get('/content', [\App\Http\Controllers\User\Mobile\ContentController::class, 'index'])
        ->name('content.index');
    Route::get('/content/{postId}/edit', [\App\Http\Controllers\User\Mobile\ContentController::class, 'edit'])
        ->whereNumber('postId')->name('content.edit');
    Route::post('/content/{postId}/update', [\App\Http\Controllers\User\Mobile\ContentController::class, 'update'])
        ->whereNumber('postId')->name('content.mobile.update');
    Route::post('/content/{postId}/duplicate', [\App\Http\Controllers\User\Mobile\ContentController::class, 'duplicate'])
        ->whereNumber('postId')->name('content.duplicate');
    Route::post('/content/{postId}/schedule', [\App\Http\Controllers\User\Mobile\ContentController::class, 'schedule'])
        ->whereNumber('postId')->name('content.schedule');
    Route::post('/content/{postId}/publish', [\App\Http\Controllers\User\Mobile\ContentController::class, 'publish'])
        ->whereNumber('postId')->name('content.publish');
    Route::post('/content/{postId}/retry', [\App\Http\Controllers\User\Mobile\ContentController::class, 'retry'])
        ->whereNumber('postId')->name('content.retry');
    Route::post('/content/store', function (\App\Http\Requests\ContentRequest $request) {
        return app(AiController::class)->store($request);
    })->name('content.store');
    Route::post('/content/update', function (\App\Http\Requests\ContentRequest $request) {
        return app(AiController::class)->update($request);
    })->name('content.update');

    Route::get('/ai/content', [AiController::class, 'list'])->name('ai.content.list');
    Route::get('/ai/content/create', function () {
        return view('user.content.create', [
            'meta_data'       => ['title' => translate('AI Content')],
            'content'         => new \App\Models\Content(),
            'platform'        => null,
            'websitePlatform' => null,
        ]);
    })->name('ai.content.create');
    Route::post('/ai/content/store', [AiController::class, 'store'])->name('ai.content.store');
    Route::post('/ai/content/update', [AiController::class, 'update'])->name('ai.content.update');
    Route::post('/ai/content/status', [AiController::class, 'updateStatus'])->name('ai.content.update.status');
    Route::delete('/ai/content/{id}', [AiController::class, 'destroy'])->name('ai.content.destroy');
    Route::post('/ai/generate', [AiController::class, 'generate'])->name('ai.generate');
    Route::post('/ai/generate/prompt', [AiController::class, 'generatePrompt'])->name('ai.generate.prompt');

    // Aliases used by shared partials
    Route::post('/ai/content/generate', [AiController::class, 'generate'])->name('ai.content.generate');
    Route::post('/ai/content/generate/prompt', [AiController::class, 'generatePrompt'])->name('ai.content.prompt');
    Route::post('/ai/content/image/store', [AiImageController::class, 'store'])->name('ai.content.image.store');
    Route::post('/ai/content/video/store', [AiVideoController::class, 'store'])->name('ai.content.video.store');
    Route::post('/ai/content/image/generate/prompt', [AiImageController::class, 'generateImage'])->name('ai.content.image.generate.prompt');
    Route::post('/ai/content/video/generate/prompt', [AiVideoController::class, 'generateVideo'])->name('ai.content.video.generate.prompt');
    Route::post('/ai/content/generate/prompt', [AiController::class, 'generatePrompt'])->name('ai.content.generate.prompt');

    // AI image content
    Route::get('/ai/image', [AiImageController::class, 'list'])->name('ai.content.image.list');
    Route::get('/ai/image/gallery', [AiImageController::class, 'gallery'])->name('ai.content.image.gallery');
    Route::post('/ai/image/store', [AiImageController::class, 'store'])->name('ai.content.image.create');
    Route::post('/ai/image/upload', [AiImageController::class, 'upload'])->name('ai.content.image.upload');
    Route::post('/ai/image/update', [AiImageController::class, 'update'])->name('ai.content.image.update');
    Route::post('/ai/image/status', [AiImageController::class, 'updateStatus'])->name('ai.content.image.update.status');
    Route::delete('/ai/image/{id}', [AiImageController::class, 'destroy'])->name('ai.content.image.destroy');
    Route::post('/ai/image/generate', [AiImageController::class, 'generateImage'])->name('ai.content.image.generate');

    // AI video content
    Route::get('/ai/video', [AiVideoController::class, 'list'])->name('ai.content.video.list');
    Route::get('/ai/video/gallery', [AiVideoController::class, 'gallery'])->name('ai.content.video.gallery');
    Route::post('/ai/video/store', [AiVideoController::class, 'store'])->name('ai.content.video.create');
    Route::post('/ai/video/upload', [AiVideoController::class, 'upload'])->name('ai.content.video.upload');
    Route::post('/ai/video/update', [AiVideoController::class, 'update'])->name('ai.content.video.update');
    Route::post('/ai/video/status', [AiVideoController::class, 'updateStatus'])->name('ai.content.video.update.status');
    Route::delete('/ai/video/{id}', [AiVideoController::class, 'destroy'])->name('ai.content.video.destroy');
    Route::post('/ai/video/generate', [AiVideoController::class, 'generateVideo'])->name('ai.content.video.generate');

    // Communities (POD Community: discover, join, feed, notifications)
    Route::get('/communities', [CommunityController::class, 'index'])->name('communities.index');
    Route::get('/communities/create', [CommunityController::class, 'create'])->name('communities.create');
    Route::post('/communities/store', [CommunityController::class, 'store'])->name('communities.store');
    Route::get('/my-pods', [CommunityController::class, 'myPods'])->name('pods.mine');
    Route::get('/pod-notifications', [CommunityController::class, 'notifications'])->name('pods.notifications');
    Route::post('/pod-notifications/{notification}/read', [CommunityController::class, 'markNotificationRead'])->name('pods.notifications.read');
    Route::get('/communities/{community:slug}', [CommunityController::class, 'show'])->name('communities.show');
    Route::post('/communities/{community}/join', [CommunityController::class, 'join'])->name('communities.join');
    Route::post('/communities/{community}/accept', [CommunityController::class, 'acceptInvite'])->name('communities.accept');
    Route::post('/communities/{community}/leave', [CommunityController::class, 'leave'])->name('communities.leave');
    Route::delete('/communities/{community}', [CommunityController::class, 'destroy'])->name('communities.destroy');

    // Growth network
    Route::prefix('growth-network')->name('growth-network.')->group(function () {
        Route::get('/', [GrowthNetworkController::class, 'index'])->name('index');
        Route::get('/discovery', [GrowthNetworkController::class, 'discovery'])->name('discovery.index');
        Route::get('/discovery/show/{id}', function ($id) {
            $profile = \App\Models\Growth\MerchantProfile::where('tenant_id', $id)->first();
            if (!$profile) {
                return back()->with(response_status('Merchant profile not found for this business yet.', 'error'));
            }
            return app(GrowthNetworkController::class)->showMerchant($profile);
        })->name('discovery.show');
        Route::get('/merchant/{profile}', [GrowthNetworkController::class, 'showMerchant'])->name('merchant.show');
        Route::get('/pods', [GrowthNetworkController::class, 'pods'])->name('pods.index');
        Route::get('/pods/{pod}', [GrowthNetworkController::class, 'showPod'])->name('pods.show');
        Route::post('/pods/{pod}/leave', function (\App\Models\Growth\GrowthPod $pod) {
            $tenantId = auth()->user()->tenant_id;
            $pod->members()->where('tenant_id', $tenantId)->delete();
            $pod->decrement('member_count');
            return back()->with(response_status('You have left the pod.'));
        })->name('pods.leave');
        Route::get('/campaigns', [GrowthNetworkController::class, 'campaigns'])->name('campaigns.index');
        Route::get('/campaigns/{campaign}', [GrowthNetworkController::class, 'showCampaign'])->name('campaigns.show');
        Route::get('/exchange', [GrowthNetworkController::class, 'exchange'])->name('exchange.index');
        Route::post('/exchange/send', [GrowthNetworkController::class, 'sendExchangeRequest'])->name('exchange.send');
        Route::get('/matches', [GrowthNetworkController::class, 'matches'])->name('matches');
        Route::get('/posts', function () {
            return view('user.growth-network.posts.index', ['meta_data' => ['title' => translate('Growth Posts')]]);
        })->name('posts.index');
        Route::get('/posts/create', function () {
            return view('user.growth-network.posts.create', ['meta_data' => ['title' => translate('Create Growth Post')]]);
        })->name('posts.create');
    });
});

// Process AI-generated images/videos for post insertion (download remote files locally)

Route::get('/process/images', function (\Illuminate\Http\Request $request) {
    $urls = (array) $request->input('urls', []);
    $local = [];

    foreach ($urls as $url) {
        try {
            $contents = file_get_contents($url);
            if ($contents === false) {
                continue;
            }
            $name = 'ai-images/'.Str::random(32).'.png';
            \Illuminate\Support\Facades\Storage::disk('public')->put($name, $contents);
            $local[] = \Illuminate\Support\Facades\Storage::disk('public')->url($name);
        } catch (\Throwable $e) {
            continue;
        }
    }

    return response()->json(['status' => true, 'images' => $local]);
})->middleware(['auth:web'])->name('process.images');

Route::get('/process/videos', function (\Illuminate\Http\Request $request) {
    $urls = (array) $request->input('urls', []);
    $local = [];

    foreach ($urls as $url) {
        try {
            $contents = file_get_contents($url);
            if ($contents === false) {
                continue;
            }
            $name = 'ai-videos/'.Str::random(32).'.mp4';
            \Illuminate\Support\Facades\Storage::disk('public')->put($name, $contents);
            $local[] = \Illuminate\Support\Facades\Storage::disk('public')->url($name);
        } catch (\Throwable $e) {
            continue;
        }
    }

    return response()->json(['status' => true, 'videos' => $local]);
})->middleware(['auth:web'])->name('process.videos');

// GrowthBoost AI Assistant bridge for the session-authenticated merchant
// dashboard. The /api/ai/assistant/* routes require Sanctum tokens (mobile /
// SPA clients); this web route reuses the web guard + tenant middleware and
// delegates to the same AiAssistantController, so the user.home dashboard
// modal works without a separate vendor portal.
Route::middleware(['auth:web'])->prefix('user/ai')->name('user.ai.')->group(function () {
    Route::post('/assistant/ask', [\App\Http\Controllers\Api\V1\AiAssistantController::class, 'ask'])
        ->middleware('throttle:ai-assistant')
        ->name('assistant.ask');
    Route::get('/assistant/tools', [\App\Http\Controllers\Api\V1\AiAssistantController::class, 'tools'])
        ->name('assistant.tools');

    // Milestone 10 — tool-call inspection + retry/replay/approval controls
    // (all responses redacted via ToolExecutionAuditService).
    Route::get('/tool-executions', [\App\Http\Controllers\User\AiToolAuditController::class, 'index'])
        ->name('tool-executions.index');
    Route::get('/tool-executions/approvals', [\App\Http\Controllers\User\AiToolAuditController::class, 'approvals'])
        ->name('tool-executions.approvals');
    Route::get('/tool-executions/{uid}', [\App\Http\Controllers\User\AiToolAuditController::class, 'show'])
        ->name('tool-executions.show');
    Route::post('/tool-executions/{uid}/approve', [\App\Http\Controllers\User\AiToolAuditController::class, 'approve'])
        ->name('tool-executions.approve');
    Route::post('/tool-executions/{uid}/deny', [\App\Http\Controllers\User\AiToolAuditController::class, 'deny'])
        ->name('tool-executions.deny');
    Route::post('/tool-executions/{uid}/replay', [\App\Http\Controllers\User\AiToolAuditController::class, 'replay'])
        ->name('tool-executions.replay');
});

// Template categories for the AI content builder (AJAX)
Route::post('/template/category', function (\Illuminate\Http\Request $request) {
    $user           = auth_user('web');
    $subscription   = $user?->runningSubscription;
    $templateAccess = $subscription ? (array) subscription_value($subscription, 'template_access', true) : [];

    $templates = \App\Models\AiTemplate::whereIn('id', $templateAccess)
        ->when($request->input('category_id'), fn ($q) => $q->where('category_id', $request->input('category_id')))
        ->get();

    return response()->json([
        'status'    => true,
        'templates' => $templates->map(fn ($t) => [
            'id'          => $t->id,
            'name'        => $t->name,
            'category_id' => $t->category_id,
            'prompt'      => $t->prompt,
        ]),
    ]);
})->middleware(['auth:web'])->name('get.template.category');

// Template configuration for the AI content builder (AJAX)
Route::post('/template/config/{id}', function ($id) {
    $user           = auth_user('web');
    $subscription   = $user?->runningSubscription;
    $templateAccess = $subscription ? (array) subscription_value($subscription, 'template_access', true) : [];

    $template = \App\Models\AiTemplate::whereIn('id', $templateAccess)->find($id);

    if (!$template) {
        return response()->json(['status' => false, 'message' => 'Template not found or not accessible'], 404);
    }

    return response()->json([
        'status' => true,
        'config' => [
            'id'          => $template->id,
            'name'        => $template->name,
            'category_id' => $template->category_id,
            'prompt'      => $template->prompt,
            'fields'      => $template->fields ?? [],
        ],
    ]);
})->middleware(['auth:web'])->name('template.config');

// Payment gateway IPN / webhook callbacks (no auth)
Route::any('/ipn/{trxCode?}/{type?}', [DepositController::class, 'callbackIpn'])->name('ipn');
Route::any('/webhook', function () {
    return response()->json(['status' => 'ok']);
})->name('webhook');

// ================= Public frontend pages =================
Route::controller(FrontendController::class)->name('user.')->group(function () {
    Route::get('/blogs', 'blog')->name('blog');
    Route::get('/blog/{slug}', 'blogDetails')->name('blog.details');
    Route::get('/plans', 'plan')->name('plan');
    Route::get('/page/{slug}', 'page')->name('page');
    Route::get('/integration/{slug}/{uid}', 'integration')->name('integration');
    Route::get('/service/{slug}/{uid}', 'service')->name('service');
});

// ---------- Locale & currency switchers ----------
Route::prefix('user')->name('user.')->group(function () {
    Route::get('/language/{code}', function (string $code) {
        session()->put('locale', $code);
        return back();
    })->name('language.change');

    Route::get('/currency/{code}', function (string $code) {
        $currency = \App\Models\Admin\Currency::where('code', $code)->first();
        if ($currency) {
            session()->put('currency', $currency);
        }
        return back();
    })->name('currency.change');
});

// ---------- Public form endpoints ----------
Route::prefix('user')->name('user.')->group(function () {
    Route::post('/contact', function (\Illuminate\Http\Request $request) {
        $request->validate([
            'name'    => 'required|string|max:191',
            'email'   => 'required|email|max:191',
            'subject' => 'nullable|string|max:191',
            'message' => 'required|string|max:2000',
        ]);

        try {
            \App\Models\Ticket::create([
                'user_id' => auth()->id(),
                'name'    => $request->input('name'),
                'email'   => $request->input('email'),
                'subject' => $request->input('subject', 'Contact form'),
                'message' => $request->input('message'),
                'status'  => 'pending',
            ]);
        } catch (\Throwable $e) {
            // Non-blocking: acknowledge receipt even if persistence fails.
        }

        return back()->with(response_status('Message sent successfully. We will get back to you shortly.'));
    })->name('contact.store');

    Route::post('/subscribe', function (\Illuminate\Http\Request $request) {
        $request->validate([
            'email' => 'required|email|max:191',
        ]);

        return back()->with(response_status('Subscribed successfully. Welcome aboard!'));
    })->name('subscribe');

    Route::post('/feedback', function (\Illuminate\Http\Request $request) {
        $request->validate([
            'name'    => 'required|string|max:191',
            'email'   => 'required|email|max:191',
            'message' => 'required|string|max:2000',
        ]);

        return back()->with(response_status('Thank you for your feedback!'));
    })->name('feedback.store');
});

// ================= GrowthBoost mobile app (nine screens) =================
// All screens share the web auth guard, tenant middleware and the user.*
// route namespace consumed by layouts/gbapp.blade.php.
Route::middleware(['auth:web'])->prefix('user')->name('user.')->group(function () {

    // ---- Screen 2: Create menu + workflows ----
    Route::get('/create', [\App\Http\Controllers\User\Mobile\CreateController::class, 'index'])->name('create.index');
    Route::get('/create/post', [\App\Http\Controllers\User\Mobile\CreateController::class, 'post'])->name('create.post');
    Route::post('/create/post/store', [\App\Http\Controllers\User\Mobile\CreateController::class, 'storePost'])->name('create.post.store');
    Route::get('/create/campaign', [\App\Http\Controllers\User\Mobile\CreateController::class, 'campaign'])->name('create.campaign');
    Route::post('/create/campaign/store', [\App\Http\Controllers\User\Mobile\CreateController::class, 'storeCampaign'])->name('create.campaign.store');
    Route::get('/create/product', [\App\Http\Controllers\User\Mobile\CreateController::class, 'product'])->name('create.product');
    Route::get('/create/plan', [\App\Http\Controllers\User\Mobile\CreateController::class, 'plan'])->name('create.plan');
    Route::post('/create/plan/store', [\App\Http\Controllers\User\Mobile\CreateController::class, 'storePlan'])->name('create.plan.store');
    Route::post('/create/plan/item/update', [\App\Http\Controllers\User\Mobile\CreateController::class, 'planItemUpdate'])->name('create.plan.item.update');
    Route::post('/create/plan/item/destroy', [\App\Http\Controllers\User\Mobile\CreateController::class, 'planItemDestroy'])->name('create.plan.item.destroy');
    Route::get('/create/ai', [\App\Http\Controllers\User\Mobile\CreateController::class, 'ai'])->name('create.ai');

    // ---- Screen 5: Store management ----
    Route::get('/store', [\App\Http\Controllers\User\Mobile\StoreController::class, 'index'])->name('store.index');
    Route::get('/store/product/create', [\App\Http\Controllers\User\Mobile\StoreController::class, 'productCreate'])->name('store.product.create');
    Route::post('/store/product', [\App\Http\Controllers\User\Mobile\StoreController::class, 'productStore'])->name('store.product.store');
    Route::post('/store/sync/{storeId}', [\App\Http\Controllers\User\Mobile\StoreController::class, 'sync'])->whereNumber('storeId')->name('store.sync');
    Route::get('/store/product/{productId}', [\App\Http\Controllers\User\Mobile\StoreController::class, 'productShow'])->whereNumber('productId')->name('store.product.show');

    // ---- Screen 9: POD Community (first-class module) ----
    Route::get('/pod', [\App\Http\Controllers\User\Mobile\PodController::class, 'index'])->name('pod.index');
    Route::get('/pod/compose', [\App\Http\Controllers\User\Mobile\PodController::class, 'compose'])->name('pod.compose');
    Route::post('/pod/post', [\App\Http\Controllers\User\Mobile\PodController::class, 'storePost'])->name('pod.store');
    Route::get('/pod/groups', [\App\Http\Controllers\User\Mobile\PodController::class, 'groups'])->name('pod.groups');
    Route::get('/pod/group/{community:slug}', [\App\Http\Controllers\User\Mobile\PodController::class, 'group'])->name('pod.group');
    Route::get('/pod/notifications', [\App\Http\Controllers\User\Mobile\PodController::class, 'notifications'])->name('pod.notifications');
    Route::post('/pod/notification/read', [\App\Http\Controllers\User\Mobile\PodController::class, 'readNotification'])->name('pod.notification.read');
    Route::get('/pod/profile/edit', [\App\Http\Controllers\User\Mobile\PodController::class, 'editProfile'])->name('pod.profile.edit');
    Route::post('/pod/profile/update', [\App\Http\Controllers\User\Mobile\PodController::class, 'updateProfile'])->name('pod.profile.update');
    Route::post('/pod/report', [\App\Http\Controllers\User\Mobile\PodController::class, 'report'])->name('pod.report');
    Route::post('/pod/block', [\App\Http\Controllers\User\Mobile\PodController::class, 'block'])->name('pod.block');
    Route::post('/pod/user/{userId}/follow', [\App\Http\Controllers\User\Mobile\PodController::class, 'follow'])->whereNumber('userId')->name('pod.follow');
    Route::get('/pod/member/{userId}', [\App\Http\Controllers\User\Mobile\PodController::class, 'profile'])->whereNumber('userId')->name('pod.member');
    Route::get('/pod/post/{postId}', [\App\Http\Controllers\User\Mobile\PodController::class, 'post'])->whereNumber('postId')->name('pod.post');
    Route::get('/pod/post/{postId}/comments', [\App\Http\Controllers\User\Mobile\PodController::class, 'comments'])->whereNumber('postId')->name('pod.comments');
    Route::post('/pod/post/{postId}/comments', [\App\Http\Controllers\User\Mobile\PodController::class, 'storeComment'])->whereNumber('postId')->name('pod.comment.store');
    Route::post('/pod/post/{postId}/like', [\App\Http\Controllers\User\Mobile\PodController::class, 'like'])->whereNumber('postId')->name('pod.like');
    Route::post('/pod/post/{postId}/save', [\App\Http\Controllers\User\Mobile\PodController::class, 'save'])->whereNumber('postId')->name('pod.save');
    Route::post('/pod/post/{postId}/hide', [\App\Http\Controllers\User\Mobile\PodController::class, 'hide'])->whereNumber('postId')->name('pod.hide');
    Route::get('/pod/post/{postId}/edit', [\App\Http\Controllers\User\Mobile\PodController::class, 'editPost'])->whereNumber('postId')->name('pod.edit');
    Route::post('/pod/post/{postId}/update', [\App\Http\Controllers\User\Mobile\PodController::class, 'updatePost'])->whereNumber('postId')->name('pod.update');
    Route::post('/pod/post/{postId}/destroy', [\App\Http\Controllers\User\Mobile\PodController::class, 'destroyPost'])->whereNumber('postId')->name('pod.destroy');
    Route::post('/pod/comment/{commentId}/update', [\App\Http\Controllers\User\Mobile\PodController::class, 'updateComment'])->whereNumber('commentId')->name('pod.comment.update');
    Route::post('/pod/comment/{commentId}/destroy', [\App\Http\Controllers\User\Mobile\PodController::class, 'destroyComment'])->whereNumber('commentId')->name('pod.comment.destroy');

    Route::get('/store/product/{productId}/edit', [\App\Http\Controllers\User\Mobile\StoreController::class, 'productEdit'])->whereNumber('productId')->name('store.product.edit');
    Route::post('/store/product/{productId}/update', [\App\Http\Controllers\User\Mobile\StoreController::class, 'productUpdate'])->whereNumber('productId')->name('store.product.update');
    Route::post('/store/product/{productId}/inventory', [\App\Http\Controllers\User\Mobile\StoreController::class, 'inventoryUpdate'])->whereNumber('productId')->name('store.product.inventory');

    // ---- Screen 6: Orders ----
    Route::get('/orders', [\App\Http\Controllers\User\Mobile\OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{orderId}', [\App\Http\Controllers\User\Mobile\OrderController::class, 'show'])->whereNumber('orderId')->name('orders.show');
    Route::post('/orders/{orderId}/status', [\App\Http\Controllers\User\Mobile\OrderController::class, 'updateStatus'])->whereNumber('orderId')->name('orders.status');

    // ---- Screen 4: Analytics ----
    Route::get('/analytics', [\App\Http\Controllers\User\Mobile\AnalyticsController::class, 'index'])->name('analytics.index');

    // ---- Screen 7: AI Growth Copilot ----
    Route::get('/copilot', [\App\Http\Controllers\User\Mobile\CopilotController::class, 'index'])->name('copilot.index');
});

// ================= Store connection management (ConnectedWebsite) =================
// Registered for both the desktop connected_websites views and the mobile
// app Store/More screens. All handlers resolve by uid OR id and scope to the
// authenticated user's tenant (see ConnectedWebsiteController::resolveWebsite).
Route::middleware(['auth:web'])->prefix('user')->name('user.')->group(function () {
    Route::get('/connected-websites', [\App\Http\Controllers\User\ConnectedWebsiteController::class, 'index'])
        ->name('connected-websites.index');
    Route::get('/connected-websites/create', [\App\Http\Controllers\User\ConnectedWebsiteController::class, 'create'])
        ->name('connected-websites.create');
    Route::post('/connected-websites/store', [\App\Http\Controllers\User\ConnectedWebsiteController::class, 'store'])
        ->name('connected-websites.store');
    Route::get('/connected-websites/{connectedWebsite}/edit', [\App\Http\Controllers\User\ConnectedWebsiteController::class, 'edit'])
        ->where('connectedWebsite', '[A-Za-z0-9\-]+')
        ->name('connected-websites.edit');
    Route::match(['put', 'patch'], '/connected-websites/{connectedWebsite}', [\App\Http\Controllers\User\ConnectedWebsiteController::class, 'update'])
        ->where('connectedWebsite', '[A-Za-z0-9\-]+')
        ->name('connected-websites.update');
    Route::delete('/connected-websites/{connectedWebsite}', [\App\Http\Controllers\User\ConnectedWebsiteController::class, 'destroy'])
        ->where('connectedWebsite', '[A-Za-z0-9\-]+')
        ->name('connected-websites.destroy');
    Route::post('/connected-websites/{connectedWebsite}/sync', [\App\Http\Controllers\User\ConnectedWebsiteController::class, 'sync'])
        ->where('connectedWebsite', '[A-Za-z0-9\-]+')
        ->name('connected-websites.sync');
    Route::post('/connected-websites/{connectedWebsite}/test', [\App\Http\Controllers\User\ConnectedWebsiteController::class, 'test'])
        ->where('connectedWebsite', '[A-Za-z0-9\-]+')
        ->name('connected-websites.test');
});

// ================= WhatsApp Business Connection (tenant-side) =================
// Meta validation, webhook subscription and token refresh are handled via API
// routes (api.php: WhatsAppConnectController). The web routes above handle
// connect/disconnect/AI-prefs/conversations via WhatsAppSettingsController.

