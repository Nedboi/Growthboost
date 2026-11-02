<?php

namespace App\Providers;

use App\Events\AI\ContentAnalyzed;
use App\Events\AI\ContentGenerated;
use App\Events\AI\ContentPublished;
use App\Events\AI\ContentScheduled;
use App\Events\BusinessProfileGenerated;
use App\Events\OnboardingCompleted;
use App\AI\Events\StoreCreated;
use App\AI\Events\ProductCreated;
use App\AI\Events\OrderCompleted;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],

        \SocialiteProviders\Manager\SocialiteWasCalled::class => [
            \SocialiteProviders\LinkedIn\LinkedInExtendSocialite::class.'@handle',
            \SocialiteProviders\YouTube\YouTubeExtendSocialite::class.'@handle',
            \SocialiteProviders\Instagram\InstagramExtendSocialite::class.'@handle',
            \SocialiteProviders\TikTok\TikTokExtendSocialite::class.'@handle',
            \SocialiteProviders\Twitter\TwitterExtendSocialite::class.'@handle',
        ],

        ContentGenerated::class => [
            \App\Listeners\AI\GenerateSocialPosts::class,
            \App\Listeners\AI\UpdateMemoryBank::class,
            \App\Listeners\AI\ScheduleContent::class,
        ],

        ContentScheduled::class => [
            \App\Listeners\AI\TrackScheduledContent::class,
        ],

        ContentPublished::class => [
            \App\Listeners\AI\TrackPublishedContent::class,
            \App\Listeners\AI\UpdatePerformanceMetrics::class,
            \App\Listeners\AI\NotifySubscribers::class,
        ],

        ContentAnalyzed::class => [
            \App\Listeners\AI\UpdateRecommendations::class,
            \App\Listeners\AI\LogAnalysisResults::class,
        ],

        BusinessProfileGenerated::class => [
            \App\Listeners\AI\GenerateBusinessProfile::class,
        ],

        OnboardingCompleted::class => [
            \App\Listeners\AI\DispatchOnboardingWorkers::class,
            \App\Listeners\AI\SendWelcomeNotification::class,
        ],

        StoreCreated::class => [
            \App\Listeners\AI\Store\ProcessStoreData::class,
        ],

        ProductCreated::class => [
            \App\Listeners\AI\Product\GenerateProductDescription::class,
        ],

        OrderCompleted::class => [
            \App\Listeners\AI\Order\SendAfterPurchaseSequence::class,
        ],

        \App\Events\Pod\SocialPostPublished::class => [
            \App\Listeners\Pod\DispatchPodFanout::class,
        ],
    ];

    public function boot(): void
    {
        parent::boot();
    }

    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
