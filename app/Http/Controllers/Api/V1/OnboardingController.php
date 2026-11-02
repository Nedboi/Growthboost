<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\OnboardingService;
use App\Services\OnboardingStateMachine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class OnboardingController extends Controller
{
    public function __construct(
        protected OnboardingService $onboardingService,
        protected OnboardingStateMachine $stateMachine
    ) {}

    public function progress(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $progress = $this->onboardingService->getOnboardingProgress($tenant);

        return response()->json([
            'status' => 'success',
            'progress' => $progress->getStepProgress(),
        ]);
    }

    public function welcome(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $progress = $this->onboardingService->getOnboardingProgress($tenant);

        return response()->json([
            'status' => 'success',
            'step' => 'welcome',
            'current_step' => 1,
            'total_steps' => 12,
            'progress_percentage' => $progress->getProgressPercentage(),
            'data' => [
                'title' => 'Welcome!',
                'subtitle' => "I'm your AI Business Manager.",
            ],
        ]);
    }

    public function saveWelcome(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $validated = $request->validate([
            'accepted' => 'required|boolean',
        ]);

        $progress = $this->onboardingService->getOnboardingProgress($tenant);
        $progress->completeStep(1, ['accepted' => $validated['accepted']]);

        return response()->json([
            'status' => 'success',
            'message' => 'Welcome step completed',
            'current_step' => 2,
        ]);
    }

    public function getBusinessTypes(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'business_types' => $this->onboardingService->getBusinessTypeOptions(),
        ]);
    }

    public function saveBusinessType(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $validated = $request->validate([
            'type' => 'required|string|in:supermarket,restaurant,boutique,pharmacy,electronics,fashion,beauty,furniture,services,other',
        ]);

        $progress = $this->onboardingService->getOnboardingProgress($tenant);
        $progress->completeStep(2, ['type' => $validated['type']]);

        return response()->json([
            'status' => 'success',
            'message' => 'Business type saved',
            'current_step' => 3,
        ]);
    }

    public function saveBusinessInfo(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
        ]);

        $progress = $this->onboardingService->getOnboardingProgress($tenant);
        $progress->completeStep(3, $validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Business info saved',
            'current_step' => 4,
        ]);
    }

    public function getTargetAudiences(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'audiences' => $this->onboardingService->getTargetAudienceOptions(),
        ]);
    }

    public function saveTargetAudience(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $validated = $request->validate([
            'audiences' => 'required|array',
            'audiences.*' => 'string',
            'custom_audience' => 'nullable|string',
        ]);

        $audiences = $validated['audiences'];
        if (isset($validated['custom_audience']) && !in_array('custom', $audiences)) {
            $audiences[] = 'custom';
        }

        $progress = $this->onboardingService->getOnboardingProgress($tenant);
        $progress->completeStep(4, ['audiences' => $audiences]);

        return response()->json([
            'status' => 'success',
            'message' => 'Target audience saved',
            'current_step' => 5,
        ]);
    }

    public function saveLocation(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $validated = $request->validate([
            'country' => 'required|string',
            'state' => 'nullable|string',
            'city' => 'nullable|string',
            'delivery_available' => 'boolean',
            'physical_store' => 'boolean',
            'online_only' => 'boolean',
            'delivery_radius' => 'nullable|numeric',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'address_line1' => 'nullable|string',
            'address_line2' => 'nullable|string',
            'postal_code' => 'nullable|string',
        ]);

        $progress = $this->onboardingService->getOnboardingProgress($tenant);
        $progress->completeStep(5, $validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Location saved',
            'current_step' => 6,
        ]);
    }

    public function getGoals(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'goals' => $this->onboardingService->getGoalOptions(),
        ]);
    }

    public function saveGoals(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $validated = $request->validate([
            'goals' => 'required|array',
            'goals.*.title' => 'required|string',
            'goals.*.priority' => 'integer|min:0|max:3',
            'goals.*.is_custom' => 'boolean',
            'custom_goal' => 'nullable|string',
        ]);

        $goals = $validated['goals'];
        if (isset($validated['custom_goal']) && !empty($validated['custom_goal'])) {
            $goals[] = [
                'title' => $validated['custom_goal'],
                'priority' => 0,
                'is_custom' => true,
            ];
        }

        $progress = $this->onboardingService->getOnboardingProgress($tenant);
        $progress->completeStep(6, ['goals' => $goals]);

        return response()->json([
            'status' => 'success',
            'message' => 'Goals saved',
            'current_step' => 7,
        ]);
    }

    public function getBrandPersonalities(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'personalities' => $this->onboardingService->getBrandPersonalityOptions(),
        ]);
    }

    public function saveBrandPersonality(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $validated = $request->validate([
            'personalities' => 'required|array',
            'personalities.*' => 'string|in:friendly,luxury,professional,youthful,funny,minimal,premium,modern,bold',
        ]);

        $progress = $this->onboardingService->getOnboardingProgress($tenant);
        $progress->completeStep(7, ['personalities' => $validated['personalities']]);

        $aiPreferences = [
            'voice_tone' => implode(', ', $validated['personalities']),
            'creativity_level' => 5,
            'formality_level' => 5,
        ];

        return response()->json([
            'status' => 'success',
            'message' => 'Brand personality saved',
            'current_step' => 8,
            'ai_preferences' => $aiPreferences,
        ]);
    }

    public function saveSocialAccounts(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $validated = $request->validate([
            'accounts' => 'array',
            'accounts.*.platform' => 'string|in:whatsapp,instagram,facebook,tiktok,google,website',
            'accounts.*.connect' => 'boolean',
        ]);

        $progress = $this->onboardingService->getOnboardingProgress($tenant);
        $progress->completeStep(8, ['accounts' => $validated['accounts'] ?? []]);

        return response()->json([
            'status' => 'success',
            'message' => 'Social accounts saved',
            'current_step' => 9,
        ]);
    }

    public function saveWhatsAppData(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $validated = $request->validate([
            'business_number' => 'required|string',
            'display_name' => 'required|string',
            'preferred_language' => 'string|in:en,es,fr,de,it,pt,nl,ru,zh,ja,ko',
            'allow_ai_notifications' => 'boolean',
        ]);

        $progress = $this->onboardingService->getOnboardingProgress($tenant);
        $progress->completeStep(9, ['whatsapp' => $validated]);

        return response()->json([
            'status' => 'success',
            'message' => 'WhatsApp settings saved',
            'current_step' => 10,
        ]);
    }

    public function getAiTeam(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'ai_team' => $this->onboardingService->getAITeamMembers(),
        ]);
    }

    public function startAiLearning(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $profile = $tenant->businessProfiles()->first();

        if (!$profile) {
            return response()->json([
                'status' => 'error',
                'message' => 'Business profile not found',
            ], 404);
        }

        $profile->update([
            'profile_completed_at' => now(),
            'health_score' => '75',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'AI learning completed',
            'current_step' => 12,
        ]);
    }

    public function finalize(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $progress = $this->onboardingService->getOnboardingProgress($tenant);
        $progress->markCompleted();

        return response()->json([
            'status' => 'success',
            'message' => 'Onboarding completed successfully',
            'current_step' => 12,
        ]);
    }

    public function reset(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $this->onboardingService->resetOnboarding($tenant);

        return response()->json([
            'status' => 'success',
            'message' => 'Onboarding progress reset',
        ]);
    }

    public function skipStep(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $request->validate([
            'step' => 'required|integer|min:1|max:12',
        ]);

        $progress = $this->onboardingService->getOnboardingProgress($tenant);
        $progress->goToStep($request->step);

        return response()->json([
            'status' => 'success',
            'message' => 'Step skipped',
            'current_step' => $request->step,
        ]);
    }

    public function getWhatsAppStatus(): JsonResponse
    {
        $tenant = app('tenant');
        $settings = $tenant->whatsappSettings;

        if (!$settings) {
            return response()->json([
                'status' => 'disconnected',
                'label' => 'Disconnected',
                'is_connected' => false,
                'is_verified' => false,
            ]);
        }

        return response()->json([
            'status' => $settings->status,
            'label' => $settings->getStatusLabelAttribute(),
            'is_connected' => $settings->is_connected,
            'is_verified' => $settings->is_verified(),
            'business_number' => $settings->business_number,
            'display_name' => $settings->display_name,
            'attempts_remaining' => max(0, 5 - ($settings->verification_attempts ?? 0)),
        ]);
    }

    public function initiateWhatsAppVerification(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $validated = $request->validate([
            'business_number' => 'required|string',
            'display_name' => 'required|string',
        ]);

        $settings = $tenant->whatsappSettings;

        if ($settings?->is_connected) {
            return response()->json([
                'status' => 'error',
                'message' => 'WhatsApp already connected',
            ], 400);
        }

        $settings = $tenant->whatsappSettings()->updateOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'business_number' => $validated['business_number'],
                'display_name' => $validated['display_name'],
                'verification_status' => 'pending',
                'is_connected' => false,
            ]
        );

        $otp = $settings->generateOtp();

        \App\Jobs\WhatsAppNotificationJob::dispatch($tenant, "Your verification code is: {$otp}");

        return response()->json([
            'status' => 'success',
            'message' => 'Verification code sent',
            'verification_status' => 'pending',
        ]);
    }

    public function verifyWhatsAppOtp(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $validated = $request->validate([
            'otp' => 'required|digits:6',
        ]);

        $settings = $tenant->whatsappSettings;

        if (!$settings) {
            return response()->json([
                'status' => 'error',
                'message' => 'WhatsApp settings not found',
            ], 404);
        }

        if ($settings->otp_expires_at && $settings->otp_expires_at->isPast()) {
            return response()->json([
                'status' => 'error',
                'message' => 'OTP has expired',
            ], 400);
        }

        if ($settings->verification_otp !== $validated['otp']) {
            $settings->increment('verification_attempts');

            return response()->json([
                'status' => 'error',
                'message' => 'Invalid OTP',
                'attempts_remaining' => max(0, 5 - $settings->verification_attempts),
            ], 400);
        }

        $settings->markVerified();

        return response()->json([
            'status' => 'success',
            'message' => 'WhatsApp connected successfully',
            'is_connected' => true,
            'is_verified' => true,
        ]);
    }

    public function getNotificationPreferences(): JsonResponse
    {
        $tenant = app('tenant');
        $preferences = $tenant->notificationPreferences;

        $types = [
            'marketing_alerts',
            'sales_alerts',
            'inventory_alerts',
            'seo_alerts',
            'recommendation_alerts',
            'campaign_alerts',
            'daily_summary',
            'weekly_report',
            'emergency_alerts',
        ];

        $data = [
            'types' => [],
            'preferred_channel' => $preferences?->notification_channel ?? 'whatsapp',
        ];

        foreach ($types as $type) {
            $data['types'][$type] = $preferences?->{$type} ?? true;
        }

        return response()->json([
            'status' => 'success',
            'preferences' => $data,
        ]);
    }

    public function updateNotificationPreferences(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $validated = $request->validate([
            'marketing_alerts' => 'sometimes|boolean',
            'sales_alerts' => 'sometimes|boolean',
            'inventory_alerts' => 'sometimes|boolean',
            'seo_alerts' => 'sometimes|boolean',
            'recommendation_alerts' => 'sometimes|boolean',
            'campaign_alerts' => 'sometimes|boolean',
            'daily_summary' => 'sometimes|boolean',
            'weekly_report' => 'sometimes|boolean',
            'emergency_alerts' => 'sometimes|boolean',
            'notification_channel' => 'sometimes|in:whatsapp,email,sms,push',
            'custom_alerts' => 'sometimes|array',
        ]);

        $preferences = $tenant->notificationPreferences()->updateOrCreate(
            ['tenant_id' => $tenant->id],
            $validated
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Notification preferences updated',
            'preferences' => $preferences->toArray(),
        ]);
    }

    public function testNotification(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $validated = $request->validate([
            'type' => 'required|in:marketing,sales,inventory,seo,recommendations,campaigns,emergency',
            'message' => 'sometimes|string',
        ]);

        $message = $validated['message'] ?? "Test notification: {$validated['type']}";

        if ($tenant->whatsappSettings?->is_connected) {
            \App\Jobs\WhatsAppNotificationJob::dispatch($tenant, $message);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Test notification sent',
        ]);
    }

    public function showBusinessProfile(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $profile = $tenant->businessProfiles()->first();

        if (!$profile) {
            return response()->json([
                'status' => 'success',
                'profile' => null,
            ]);
        }

        return response()->json([
            'status' => 'success',
            'profile' => $profile->toArray(),
        ]);
    }

    public function updateBusinessProfile(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $validated = $request->validate([
            'business_name' => 'sometimes|string|max:255',
            'business_description' => 'sometimes|string|max:1000',
            'business_type' => 'sometimes|string',
            'target_audiences' => 'sometimes|array',
            'brand_personality' => 'sometimes|array',
        ]);

        $profile = $tenant->businessProfiles()->firstOrCreate(
            ['tenant_id' => $tenant->id],
            ['business_name' => 'Setup Progress']
        );

        $profile->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Business profile updated',
            'profile' => $profile->toArray(),
        ]);
    }

    public function getHealthScore(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $profile = $tenant->businessProfiles()->first();

        if (!$profile) {
            return response()->json([
                'status' => 'success',
                'health_score' => 0,
            ]);
        }

        return response()->json([
            'status' => 'success',
            'health_score' => $profile->health_score,
        ]);
    }

    public function getAiProfile(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $profile = $tenant->businessProfiles()->first();

        if (!$profile) {
            return response()->json([
                'status' => 'success',
                'ai_profile' => null,
            ]);
        }

        return response()->json([
            'status' => 'success',
            'ai_profile' => [
                'brand_voice' => $profile->brand_voice,
                'content_strategy' => $profile->content_strategy,
                'hashtag_library' => $profile->hashtag_library,
                'competitor_profiles' => $profile->competitor_profiles,
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    public function recalculateProfile(Request $request): JsonResponse
    {
        $tenant = app('tenant');
        $profile = $tenant->businessProfiles()->first();

        if (!$profile) {
            return response()->json([
                'status' => 'error',
                'message' => 'Business profile not found',
            ], 404);
        }

        $score = (int) min(100, 
            (($profile->business_name ? 5 : 0) +
            ($profile->business_description ? 5 : 0) +
            ($profile->business_type ? 5 : 0) +
            ($profile->target_audiences ? count($profile->target_audiences) * 5 : 0) +
            ($profile->locations()->exists() ? 5 : 0) +
            ($profile->socialAccounts()->where('is_connected', true)->exists() ? 10 : 0) +
            ($profile->aiPreferences ? 10 : 0) +
            ($profile->content_strategy ? 10 : 0))
        );

        $profile->update(['health_score' => $score]);

        return response()->json([
            'status' => 'success',
            'message' => 'Health score recalculated',
            'health_score' => $score,
        ]);
    }
}