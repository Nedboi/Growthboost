<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Models\BusinessProfile;
use App\Events\OnboardingCompleted;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CompleteOnboardingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected string $queue = 'ai-high';
    protected int $timeout = 30;

    public function __construct(
        public readonly Tenant $tenant,
        public readonly BusinessProfile $profile
    ) {}

    public function handle(): void
    {
        $this->markOnboardingComplete();
        $this->dispatchCompletionEvent();
        $this->sendWelcomeNotification();

        Log::channel('ai')->info('Onboarding completed', [
            'tenant_id' => $this->tenant->id,
        ]);
    }

    protected function markOnboardingComplete(): void
    {
        $this->profile->update([
            'profile_completed_at' => now(),
            'health_score' => $this->calculateHealthScore(),
        ]);

        \App\Models\TenantOnboardingProgress::updateOrCreate(
            ['tenant_id' => $this->tenant->id],
            [
                'current_step' => 12,
                'completed_at' => now(),
                'completed_steps' => range(1, 12),
            ]
        );
    }

    protected function calculateHealthScore(): int
    {
        $score = 50;

        if ($this->profile->business_name) $score += 5;
        if ($this->profile->business_description) $score += 5;
        if ($this->profile->business_type) $score += 5;
        if ($this->profile->target_audiences) $score += 5;
        if ($this->profile->locations()->exists()) $score += 5;
        if ($this->profile->socialAccounts()->where('is_connected', true)->exists()) $score += 10;
        if ($this->profile->aiPreferences) $score += 10;
        if ($this->profile->content_strategy) $score += 10;

        return min(100, $score);
    }

    protected function dispatchCompletionEvent(): void
    {
        event(new OnboardingCompleted($this->tenant));
    }

    protected function sendWelcomeNotification(): void
    {
        $message = "Hi {$this->tenant->company_name} 👋

Welcome to GrowthBoost AI!

I've finished learning about your business and I'm ready to help you grow.

From today I'll help you:
• Find new customers
• Improve Google rankings
• Generate social media content
• Recommend products
• Monitor your business
• Increase sales

Let's grow your business together!

— GrowthBoost AI";

        if ($this->tenant->whatsappSettings?->is_connected) {
            \App\Jobs\WhatsAppNotificationJob::dispatch($this->tenant, $message);
        }
    }
}