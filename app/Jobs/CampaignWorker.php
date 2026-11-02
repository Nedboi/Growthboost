<?php

namespace App\Jobs;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CampaignWorker implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public function __construct(
        public readonly Tenant $tenant
    ) {}

    public function handle(): void
    {
        if (!$this->tenant->business_profiles()->exists()) {
            return;
        }

        $profile = $this->tenant->businessProfiles()->first();

        $campaigns = [
            'welcome_campaign' => $this->createWelcomeCampaign($profile),
            'customer_engagement' => $this->createEngagementCampaign($profile),
            'reengagement' => $this->createReengagementCampaign($profile),
            'generated_at' => now()->toIso8601String(),
        ];

        $profile->update([
            'content_strategy' => array_merge(
                $profile->content_strategy ?? [],
                ['campaigns' => $campaigns]
            ),
        ]);
    }

    protected function createWelcomeCampaign($profile): array
    {
        return [
            'name' => 'Welcome Campaign',
            'type' => 'onboarding',
            'messages' => [
                'Day 1' => 'Welcome to our family!',
                'Day 3' => 'Here\'s what we\'re all about',
                'Day 7' => 'Your first week checklist',
            ],
            'channels' => ['email', 'whatsapp', 'sms'],
        ];
    }

    protected function createEngagementCampaign($profile): array
    {
        return [
            'name' => 'Customer Engagement',
            'type' => 'retention',
            'messages' => [
                'Weekly tip' => 'Pro tip of the week',
                'Product highlight' => 'Featured product',
                'Customer testimonial' => 'Happy customer story',
            ],
            'channels' => ['social', 'email', 'app'],
        ];
    }

    protected function createReengagementCampaign($profile): array
    {
        return [
            'name' => 'Re-engagement',
            'type' => 'win-back',
            'messages' => [
                'We miss you' => 'Come back special offer',
                'New arrivals' => 'Check out new products',
                'Flash sale' => 'Limited time offer',
            ],
            'channels' => ['email', 'sms', 'push'],
        ];
    }
}