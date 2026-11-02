<?php

use App\Http\Controllers\Api\V1\AiController;
use App\Http\Controllers\Api\V1\AiDashboardController;
use App\Http\Controllers\Api\V1\AnalyticsController;
use App\Http\Controllers\Api\V1\CommunityController;
use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\GrowthPodController;
use App\Http\Controllers\Api\V1\GrowthPostController;
use App\Http\Controllers\Api\V1\JointCampaignController;
use App\Http\Controllers\Api\V1\MerchantDiscoveryController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OnboardingController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProductIntelligenceController;
use App\Http\Controllers\Api\V1\PublishingController;
use App\Http\Controllers\Api\V1\RecommendationController;
use App\Http\Controllers\Api\V1\WebsiteController;
use App\Http\Controllers\Api\V1\SocialContentController;
use App\Http\Controllers\Api\V1\WorkforceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Public routes
Route::get('/ping', fn () => response()->json(['status' => 'ok']));

/*
|--------------------------------------------------------------------------
| WhatsApp Cloud API Webhook (Phases 6.6, 18)
|--------------------------------------------------------------------------
| Signature-verified inbound channel. NOT behind sanctum (Meta cannot send
| bearer tokens); instead the Meta HMAC signature is verified on every
| request inside the controller and tenant is resolved cryptographically
| from phone_number_id.
*/
Route::prefix('webhooks/whatsapp')->group(function () {
    Route::get('/', [\App\Http\Controllers\Api\V1\WhatsAppWebhookController::class, 'verify']);
    Route::post('/', [\App\Http\Controllers\Api\V1\WhatsAppWebhookController::class, 'receive']);
});

/*
|--------------------------------------------------------------------------
| Social inbound webhooks (Phase 3)
|--------------------------------------------------------------------------
| Meta handshake + HMAC per POST (see MetaSocialWebhookController);
| TikTok client-secret check (see TikTokSocialWebhookController).
| NOT behind sanctum. Controllers ACK fast and dispatch targeted sync
| jobs; the hourly SyncAllSocialContentJob stays the fallback.
*/
Route::prefix('webhooks/social')->group(function () {
    Route::get('/meta', [\App\Http\Controllers\Api\V1\MetaSocialWebhookController::class, 'verify']);
    Route::post('/meta', [\App\Http\Controllers\Api\V1\MetaSocialWebhookController::class, 'receive']);
    Route::post('/tiktok', [\App\Http\Controllers\Api\V1\TikTokSocialWebhookController::class, 'receive']);
});

// Protected routes with tenant middleware
Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    // User
    Route::get('/user', fn (Request $request) => $request->user());

    // Content Management - Publish Once
    Route::apiResource('contents', ContentController::class);
    Route::post('/contents/{content}/adapt', [ContentController::class, 'adapt']);
    Route::post('/contents/{content}/publish', [PublishingController::class, 'publish']);
    Route::post('/contents/{content}/schedule', [PublishingController::class, 'schedule']);

    // Website Connectors
    Route::get('/websites/available-connectors', [WebsiteController::class, 'availableConnectors']);
    Route::apiResource('websites', WebsiteController::class);
    Route::post('/websites/{website}/connect', [WebsiteController::class, 'connect']);
    Route::post('/websites/{website}/sync', [WebsiteController::class, 'sync']);

    // AI Engine
    Route::prefix('ai')->group(function () {
        Route::post('/seo-title', [AiController::class, 'seoTitle']);
        Route::post('/meta-description', [AiController::class, 'metaDescription']);
        Route::post('/product-description', [AiController::class, 'productDescription']);
        Route::post('/blog-content', [AiController::class, 'blogContent']);
        Route::post('/hashtags', [AiController::class, 'hashtags']);
        Route::post('/keywords', [AiController::class, 'keywords']);
        Route::post('/social-captions', [AiController::class, 'socialCaptions']);
        Route::post('/call-to-action', [AiController::class, 'callToAction']);
        Route::post('/posting-time', [AiController::class, 'postingTime']);
        Route::post('/translate', [AiController::class, 'translate']);
        Route::get('/usage', [AiController::class, 'usage']);
    });

    // SEO Optimization
    Route::prefix('seo')->group(function () {
        Route::post('/extract-keywords', [AiController::class, 'extractKeywords']);
        Route::post('/optimize-content', [AiController::class, 'optimizeContent']);
        Route::post('/generate-title', [AiController::class, 'generateSeoTitle']);
        Route::post('/generate-meta-description', [AiController::class, 'generateMetaDescription']);
        Route::post('/keyword-cluster', [AiController::class, 'generateKeywordCluster']);
        Route::post('/generate-faqs', [AiController::class, 'generateFAQs']);
        Route::post('/audit', [AiController::class, 'performSeoAudit']);
    });

    // Content Calendar
    Route::prefix('calendar')->group(function () {
        Route::post('/generate', [AiController::class, 'generateContentCalendar']);
        Route::post('/schedule', [AiController::class, 'scheduleContent']);
    });

    // Competitor Intelligence
    Route::prefix('competitors')->group(function () {
        Route::get('/analyze', [AiController::class, 'analyzeCompetitors']);
        Route::get('/report', [AiController::class, 'getCompetitiveReport']);
        Route::get('/content-gaps', [AiController::class, 'identifyContentGaps']);
    });

    // Content Performance
    Route::prefix('performance')->group(function () {
        Route::get('/analyze', [AiController::class, 'analyzeContentPerformance']);
    });

    // Growth Recommendations
    Route::prefix('growth')->group(function () {
        Route::get('/report', [AiController::class, 'generateGrowthReport']);
        Route::get('/score', [AiController::class, 'getGrowthScore']);
        Route::get('/daily-tasks', [AiController::class, 'getDailyTasks']);
        Route::get('/weekly-goals', [AiController::class, 'getWeeklyGoals']);
        Route::get('/monthly-targets', [AiController::class, 'getMonthlyTargets']);
    });

    // AI Optimization Engine
    Route::prefix('ai-optimization')->group(function () {
        Route::post('/optimize', [App\Http\Controllers\Api\V1\AIOptimizationController::class, 'optimizeContent']);
        Route::get('/recommendations', [App\Http\Controllers\Api\V1\AIOptimizationController::class, 'getRecommendations']);
        Route::get('/scores', [App\Http\Controllers\Api\V1\AIOptimizationController::class, 'getScores']);
        Route::get('/preferences', [App\Http\Controllers\Api\V1\AIOptimizationController::class, 'getPreferences']);
        Route::put('/preferences', [App\Http\Controllers\Api\V1\AIOptimizationController::class, 'updatePreferences']);
        Route::get('/campaign-performance', [App\Http\Controllers\Api\V1\AIOptimizationController::class, 'getCampaignPerformance']);
        Route::post('/generate-report', [App\Http\Controllers\Api\V1\AIOptimizationController::class, 'generateReport']);
    });

    // AI Dashboard & Activity Feed
    Route::prefix('ai-dashboard')->group(function () {
        Route::get('/', [AiDashboardController::class, 'dashboard']);
        Route::get('/activity', [AiDashboardController::class, 'activityFeed']);
        Route::get('/opportunities', [AiDashboardController::class, 'opportunities']);
        Route::get('/top-opportunity', [AiDashboardController::class, 'topOpportunity']);
        Route::post('/opportunities/{id}/approve', [AiDashboardController::class, 'approveOpportunity']);
        Route::post('/opportunities/{id}/dismiss', [AiDashboardController::class, 'dismissOpportunity']);
        Route::get('/performance', [AiDashboardController::class, 'performance']);
    });

    // AI Workforce — Remote Command Center (workers, opportunities, human control)
    Route::prefix('ai/workforce')->group(function () {
        Route::get('/', [WorkforceController::class, 'index']);
        Route::get('/workers', [WorkforceController::class, 'workers']);
        Route::post('/workers/{workerType}/mode', [WorkforceController::class, 'setMode']);
        Route::post('/workers/{workerType}/limits', [WorkforceController::class, 'setLimits']);
        Route::post('/workers/{workerType}/pause', [WorkforceController::class, 'pause']);
        Route::post('/workers/{workerType}/resume', [WorkforceController::class, 'resume']);
        Route::get('/opportunities', [WorkforceController::class, 'opportunities']);
        Route::get('/messages', [WorkforceController::class, 'messages']);
        Route::post('/messages/{id}/approve', [WorkforceController::class, 'approveMessage']);
        Route::post('/messages/{id}/reject', [WorkforceController::class, 'rejectMessage']);
        Route::post('/events/{eventType}', [WorkforceController::class, 'triggerEvent']);
        Route::get('/health', [WorkforceController::class, 'health']);
    });

    // Engagement Communities (POD Community unified feed + notifications)
    Route::apiResource('communities', CommunityController::class)->only(['index', 'store', 'show']);
    Route::get('/my-pods', [CommunityController::class, 'myPods']);
    Route::post('/communities/{community}/join', [CommunityController::class, 'join']);
    Route::post('/communities/{community}/leave', [CommunityController::class, 'leave']);
    Route::get('/communities/{community}/members', [CommunityController::class, 'members']);
    Route::get('/communities/{community}/posts', [CommunityController::class, 'posts']);
    Route::get('/communities/{community}/feed', [CommunityController::class, 'feed']);
    Route::get('/communities/{community}/notifications', [CommunityController::class, 'notifications']);
    Route::get('/pod-notifications', [CommunityController::class, 'allNotifications']);
    Route::get('/pod-notifications/unread-count', [CommunityController::class, 'unreadCount']);
    Route::post('/pod-notifications/{notification}/read', [CommunityController::class, 'markRead']);
    Route::post('/communities/{community}/share-post', [CommunityController::class, 'sharePost']);

    // Analytics Dashboard
    Route::prefix('analytics')->group(function () {
        Route::get('/dashboard', [AnalyticsController::class, 'dashboard']);
        Route::get('/posts', [AnalyticsController::class, 'posts']);
        Route::get('/engagement', [AnalyticsController::class, 'engagement']);
        Route::get('/followers', [AnalyticsController::class, 'followers']);
        Route::get('/top-content', [AnalyticsController::class, 'topContent']);
        Route::get('/best-posting-time', [AnalyticsController::class, 'bestPostingTime']);
    });

    // Onboarding
    Route::prefix('onboarding')->group(function () {
        Route::get('/progress', [OnboardingController::class, 'progress']);
        Route::post('/welcome', [OnboardingController::class, 'saveWelcome']);
        Route::get('/business-type', [OnboardingController::class, 'getBusinessTypes']);
        Route::post('/business-type', [OnboardingController::class, 'saveBusinessType']);
        Route::post('/business-info', [OnboardingController::class, 'saveBusinessInfo']);
        Route::get('/target-audience', [OnboardingController::class, 'getTargetAudiences']);
        Route::post('/target-audience', [OnboardingController::class, 'saveTargetAudience']);
        Route::post('/location', [OnboardingController::class, 'saveLocation']);
        Route::get('/goals', [OnboardingController::class, 'getGoals']);
        Route::post('/goals', [OnboardingController::class, 'saveGoals']);
        Route::get('/brand-personality', [OnboardingController::class, 'getBrandPersonalities']);
        Route::post('/brand-personality', [OnboardingController::class, 'saveBrandPersonality']);
        Route::post('/social-accounts', [OnboardingController::class, 'saveSocialAccounts']);
        Route::post('/whatsapp-setup', [OnboardingController::class, 'saveWhatsAppData']);
        Route::get('/ai-team', [OnboardingController::class, 'getAiTeam']);
        Route::post('/ai-learning', [OnboardingController::class, 'startAiLearning']);
        Route::get('/success', [OnboardingController::class, 'finalize']);
        Route::post('/reset', [OnboardingController::class, 'reset']);
    });

    // Business Profile
    Route::prefix('business-profile')->group(function () {
        Route::get('/show', [OnboardingController::class, 'showBusinessProfile']);
        Route::post('/update', [OnboardingController::class, 'updateBusinessProfile']);
        Route::get('/health', [OnboardingController::class, 'getHealthScore']);
        Route::get('/ai-profile', [OnboardingController::class, 'getAiProfile']);
        Route::post('/recalculate', [OnboardingController::class, 'recalculateProfile']);
    });

    // WhatsApp Business
    Route::prefix('whatsapp')->group(function () {
        Route::get('/status', [OnboardingController::class, 'getWhatsAppStatus']);
        Route::post('/initiate-verification', [OnboardingController::class, 'initiateWhatsAppVerification']);
        Route::post('/verify-otp', [OnboardingController::class, 'verifyWhatsAppOtp']);
    });

    // Recommendations
    Route::prefix('recommendations')->group(function () {
        Route::get('/frequently-bought/{product}', [RecommendationController::class, 'frequentlyBoughtTogether']);
        Route::get('/also-bought/{product}', [RecommendationController::class, 'customersAlsoBought']);
        Route::get('/for-you', [RecommendationController::class, 'recommendedForUser']);
        Route::get('/recently-viewed', [RecommendationController::class, 'recentlyViewed']);
        Route::get('/trending', [RecommendationController::class, 'trendingNearYou']);
        Route::get('/new-arrivals', [RecommendationController::class, 'newArrivals']);
        Route::get('/price-drops', [RecommendationController::class, 'priceDrops']);
        Route::get('/back-in-stock', [RecommendationController::class, 'backInStock']);
    });

    // Notification Preferences
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'recent']);
        Route::post('/{id}/read', [NotificationController::class, 'markRead']);
        Route::get('/preferences', [NotificationController::class, 'preferences']);
        Route::put('/preferences', [NotificationController::class, 'updatePreferences']);
        Route::post('/test', [NotificationController::class, 'test']);
    });

    // Admin Notifications
    Route::prefix('admin/notifications')->group(function () {
        Route::get('/recent', [NotificationController::class, 'recent']);
        Route::post('/test', [NotificationController::class, 'test']);
        Route::get('/preferences', [NotificationController::class, 'preferences']);
        Route::put('/preferences', [NotificationController::class, 'updatePreferences']);
    });

    // Growth Network - Pods
    Route::prefix('growth-network/pods')->group(function () {
        Route::get('/', [GrowthPodController::class, 'index']);
        Route::post('/', [GrowthPodController::class, 'store']);
        Route::get('/{pod}', [GrowthPodController::class, 'show']);
        Route::put('/{pod}', [GrowthPodController::class, 'update']);
        Route::delete('/{pod}', [GrowthPodController::class, 'destroy']);
        Route::post('/{pod}/join', [GrowthPodController::class, 'join']);
        Route::post('/{pod}/leave', [GrowthPodController::class, 'leave']);
        Route::get('/{pod}/members', [GrowthPodController::class, 'members']);
        Route::get('/{pod}/posts', [GrowthPodController::class, 'posts']);
        Route::post('/{pod}/moderate', [GrowthPodController::class, 'moderate']);
    });

    // Growth Network - Posts
    Route::prefix('growth-network/posts')->group(function () {
        Route::get('/', [GrowthPostController::class, 'index']);
        Route::post('/', [GrowthPostController::class, 'store']);
        Route::get('/{post}', [GrowthPostController::class, 'show']);
        Route::put('/{post}', [GrowthPostController::class, 'update']);
        Route::delete('/{post}', [GrowthPostController::class, 'destroy']);
        Route::post('/{post}/like', [GrowthPostController::class, 'like']);
        Route::delete('/{post}/unlike', [GrowthPostController::class, 'unlike']);
        Route::get('/{post}/comments', [GrowthPostController::class, 'comments']);
        Route::post('/{post}/comments', [GrowthPostController::class, 'addComment']);
        Route::post('/{post}/share', [GrowthPostController::class, 'share']);
        Route::post('/{post}/save', [GrowthPostController::class, 'save']);
        Route::post('/{post}/report', [GrowthPostController::class, 'report']);
    });

    // Growth Network - Campaigns
    Route::prefix('growth-network/campaigns')->group(function () {
        Route::get('/', [JointCampaignController::class, 'index']);
        Route::post('/', [JointCampaignController::class, 'store']);
        Route::get('/my-campaigns', [JointCampaignController::class, 'index']);
        Route::get('/{campaign}', [JointCampaignController::class, 'show']);
        Route::put('/{campaign}', [JointCampaignController::class, 'update']);
        Route::delete('/{campaign}', [JointCampaignController::class, 'destroy']);
        Route::post('/{campaign}/join', [JointCampaignController::class, 'join']);
        Route::post('/{campaign}/leave', [JointCampaignController::class, 'leave']);
        Route::get('/{campaign}/members', [JointCampaignController::class, 'members']);
        Route::get('/{campaign}/payments', [JointCampaignController::class, 'payments']);
        Route::get('/{campaign}/progress', [JointCampaignController::class, 'progress']);
        Route::post('/{campaign}/payment', [JointCampaignController::class, 'initiatePayment']);
        Route::post('/payments/{payment}/confirm', [JointCampaignController::class, 'confirmPayment']);
        Route::post('/{campaign}/optimize', [JointCampaignController::class, 'optimize']);
    });

    // Growth Network - Merchant Discovery
    Route::prefix('growth-network/discovery')->group(function () {
        Route::get('/', [MerchantDiscoveryController::class, 'index']);
        Route::get('/search', [MerchantDiscoveryController::class, 'industrySearch']);
        Route::get('/location', [MerchantDiscoveryController::class, 'locationSearch']);
        Route::get('/trending', [MerchantDiscoveryController::class, 'trending']);
        Route::get('/matches', [MerchantDiscoveryController::class, 'matches']);
        Route::get('/suggestions', [MerchantDiscoveryController::class, 'suggestions']);
        Route::get('/match-score/{tenant}', [MerchantDiscoveryController::class, 'calculateMatchScore']);
        Route::get('/audience-overlap/{tenant}', [MerchantDiscoveryController::class, 'audienceOverlap']);
        Route::get('/industry-fit/{tenant}', [MerchantDiscoveryController::class, 'industryFit']);
        Route::get('/campaign-ideas', [MerchantDiscoveryController::class, 'campaignIdeas']);
    });

    // Growth Network - Exchange
    Route::prefix('growth-network/exchange')->group(function () {
        Route::get('/requests', [GrowthPodController::class, 'exchangeRequests']);
        Route::post('/requests', [GrowthPodController::class, 'sendExchangeRequest']);
        Route::get('/requests/{request}', [GrowthPodController::class, 'exploreExchangeRequest']);
        Route::post('/requests/{request}/accept', [GrowthPodController::class, 'acceptExchangeRequest']);
        Route::post('/requests/{request}/decline', [GrowthPodController::class, 'declineExchangeRequest']);
        Route::post('/requests/{request}/complete', [GrowthPodController::class, 'completeExchangeRequest']);
    });

    // Product Intelligence
    Route::prefix('products')->group(function () {
        Route::get('/', [ProductController::class, 'index']);
        Route::post('/', [ProductController::class, 'store']);
        Route::get('/category/{category}', [ProductController::class, 'byCategory']);
        Route::get('/low-stock', [ProductController::class, 'lowStock']);
        Route::get('/{product}', [ProductController::class, 'show']);
        Route::put('/{product}', [ProductController::class, 'update']);
        Route::delete('/{product}', [ProductController::class, 'destroy']);
        Route::get('/{product}/intelligence', [ProductController::class, 'getIntelligence']);
        Route::post('/{product}/recalculate-intelligence', [ProductController::class, 'recalculateIntelligence']);
    });

    // Product Intelligence Analysis
    Route::prefix('product-intelligence')->group(function () {
        Route::get('/recommendations/{product}', [ProductIntelligenceController::class, 'recommendations']);
        Route::get('/health/{product}', [ProductIntelligenceController::class, 'healthScore']);
        Route::post('/analyze/{product}', [ProductIntelligenceController::class, 'analyze']);
    });

    // Social Content Import ("Turn Social Post into Product")
    Route::prefix('social-content')->group(function () {
        Route::get('/', [SocialContentController::class, 'index']);
        Route::get('/connected-accounts', [SocialContentController::class, 'connectedAccounts']);
        Route::get('/sync-health', [SocialContentController::class, 'syncHealth']);
        Route::post('/sync', [SocialContentController::class, 'sync']);
        Route::post('/bulk-convert', [SocialContentController::class, 'bulkConvert']);
        Route::get('/analytics', [SocialContentController::class, 'analytics']);
        Route::get('/{socialContent}', [SocialContentController::class, 'show']);
        Route::post('/{socialContent}/check-duplicates', [SocialContentController::class, 'checkDuplicates']);
        Route::post('/{socialContent}/convert-to-draft', [SocialContentController::class, 'convertToDraft']);
    });

    // Product Drafts (merchant review)
    Route::prefix('product-drafts')->group(function () {
        Route::get('/', [SocialContentController::class, 'productDrafts']);
        Route::get('/{productDraft}', [SocialContentController::class, 'showDraft']);
        Route::put('/{productDraft}', [SocialContentController::class, 'updateDraft']);
        Route::post('/{productDraft}/publish', [SocialContentController::class, 'publishDraft']);
        Route::post('/{productDraft}/reject', [SocialContentController::class, 'rejectDraft']);
    });

    /*
    |----------------------------------------------------------------------
    | GrowthBoost AI Assistant (Phases 5, 17)
    |----------------------------------------------------------------------
    | Merchant-facing assistant endpoint. Tenant is resolved server-side
    | from the authenticated user; rate limited per user. Tools execute
    | only through the AI Tool Registry with worker-scoped permissions.
    */
    Route::prefix('ai/assistant')->middleware('throttle:ai-assistant')->group(function () {
        Route::post('/ask', [\App\Http\Controllers\Api\V1\AiAssistantController::class, 'ask']);
        Route::get('/tools', [\App\Http\Controllers\Api\V1\AiAssistantController::class, 'tools']);
    });

    // Tenant brand voice profile management (Phase 4).
    Route::prefix('brand/voice')->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\V1\BrandVoiceController::class, 'show']);
        Route::put('/', [\App\Http\Controllers\Api\V1\BrandVoiceController::class, 'update']);
    });

    /*----------------------------------------------------------------------
     | WhatsApp Business Connection (tenant-side)
     |----------------------------------------------------------------------
     | Tenants connect their own WhatsApp Business Platform account here.
     | Credentials are validated against Meta's Graph API before saving.
     */
    Route::prefix('whatsapp/connect')->group(function () {
        Route::get('/', [\App\Http\Controllers\User\WhatsAppConnectController::class, 'show']);
        Route::post('/', [\App\Http\Controllers\User\WhatsAppConnectController::class, 'connect']);
        Route::post('/test', [\App\Http\Controllers\User\WhatsAppConnectController::class, 'test']);
        Route::post('/{connection}/webhook', [\App\Http\Controllers\User\WhatsAppConnectController::class, 'webhook']);
        Route::post('/{connection}/refresh-token', [\App\Http\Controllers\User\WhatsAppConnectController::class, 'refreshToken']);
        Route::delete('/{connection}', [\App\Http\Controllers\User\WhatsAppConnectController::class, 'disconnect']);
    });
});
