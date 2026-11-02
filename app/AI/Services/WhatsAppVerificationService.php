<?php

namespace App\AI\Services;

use App\Models\Tenant;
use App\Models\TenantWhatsappSettings;
use Illuminate\Support\Facades\Log;

class WhatsAppVerificationService
{
    public function initiateVerification(Tenant $tenant, string $businessNumber): TenantWhatsappSettings
    {
        $settings = TenantWhatsappSettings::updateOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'business_number' => $businessNumber,
                'display_name' => $tenant->company_name,
                'preferred_language' => 'en',
                'allow_ai_notifications' => true,
                'verification_status' => 'pending',
            ]
        );

        $this->sendVerificationOtp($settings, $tenant);

        return $settings;
    }

    public function verifyOtp(Tenant $tenant, string $otp): bool
    {
        $settings = $tenant->whatsappSettings;

        if (!$settings) {
            return false;
        }

        if ($settings->otp_expires_at && $settings->otp_expires_at->isPast()) {
            return false;
        }

        if ($settings->verification_otp !== $otp) {
            $settings->increment('verification_attempts');
            return false;
        }

        $settings->markVerified();

        return true;
    }

    public function resendOtp(Tenant $tenant): bool
    {
        $settings = $tenant->whatsappSettings;

        if (!$settings) {
            return false;
        }

        $maxAttempts = 5;

        if ($settings->verification_attempts >= $maxAttempts) {
            return false;
        }

        return $settings->sendVerificationNotification();
    }

    public function getStatus(Tenant $tenant): array
    {
        $settings = $tenant->whatsappSettings;

        if (!$settings) {
            return [
                'status' => 'disconnected',
                'label' => 'Disconnected',
                'is_connected' => false,
                'is_verified' => false,
            ];
        }

        return [
            'status' => $settings->status,
            'label' => $settings->getStatusLabelAttribute(),
            'is_connected' => $settings->is_connected,
            'is_verified' => $settings->is_verified(),
            'business_number' => $settings->business_number,
            'display_name' => $settings->display_name,
            'verification_status' => $settings->verification_status,
            'attempts_remaining' => max(0, 5 - ($settings->verification_attempts ?? 0)),
        ];
    }

    public function getAvailableChannels(Tenant $tenant): array
    {
        $channels = [];

        $channels[] = 'whatsapp';

        if ($tenant->contactSettings?->contact_email) {
            $channels[] = 'email';
        }

        return $channels;
    }

    public function getNotificationTypes(Tenant $tenant): array
    {
        $preferences = $tenant->notificationPreferences;

        return [
            'types' => [
                'marketing_alerts' => $preferences?->marketing_alerts ?? true,
                'sales_alerts' => $preferences?->sales_alerts ?? true,
                'inventory_alerts' => $preferences?->inventory_alerts ?? true,
                'seo_alerts' => $preferences?->seo_alerts ?? true,
                'recommendation_alerts' => $preferences?->recommendation_alerts ?? true,
                'campaign_alerts' => $preferences?->campaign_alerts ?? true,
                'daily_summary' => $preferences?->daily_summary ?? false,
                'weekly_report' => $preferences?->weekly_report ?? false,
                'emergency_alerts' => $preferences?->emergency_alerts ?? true,
            ],
            'preferred_channel' => $preferences?->notification_channel ?? 'whatsapp',
        ];
    }

    protected function sendVerificationOtp(TenantWhatsappSettings $settings, Tenant $tenant): void
    {
        $otp = $settings->generateOtp();

        $message = "Your GrowthBoost AI verification code is: {$otp}.

Enter this code in your GrowthBoost dashboard to connect WhatsApp Business.

This code expires in 10 minutes.";

        \App\Jobs\WhatsAppNotificationJob::dispatch($tenant, $message);
    }
}