<?php

namespace App\Providers;

use App\Enums\MenuVisibilty;


use App\Models\Admin\Menu;
use App\Models\Admin\Page;

use App\Models\Core\Language;

use App\Models\KycLog;
use App\Models\PaymentLog;
use App\Models\Ticket;
use App\Models\WithdrawLog;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;

class AppServiceProvider extends ServiceProvider
{

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(\App\Services\SEOServices\SeoOptimizationService::class, function ($app) {
            return new \App\Services\SEOServices\SeoOptimizationService();
        });
        
        $this->app->bind(\App\Services\SEOServices\ContentCalendarService::class, function ($app) {
            return new \App\Services\SEOServices\ContentCalendarService(
                $app->make(\App\Services\SEOServices\SeoOptimizationService::class)
            );
        });
        
        $this->app->bind(\App\Services\SEOServices\CompetitorIntelligenceService::class, function ($app) {
            return new \App\Services\SEOServices\CompetitorIntelligenceService();
        });
        
        $this->app->bind(\App\Services\SEOServices\ContentPerformanceAnalyzer::class, function ($app) {
            return new \App\Services\SEOServices\ContentPerformanceAnalyzer(
                $app->make(\App\Services\SEOServices\SeoOptimizationService::class)
            );
        });
        
        $this->app->bind(\App\Services\SEOServices\GrowthRecommendationService::class, function ($app) {
            return new \App\Services\SEOServices\GrowthRecommendationService(
                $app->make(\App\Services\SEOServices\SeoOptimizationService::class),
                $app->make(\App\Services\SEOServices\ContentCalendarService::class),
                $app->make(\App\Services\SEOServices\CompetitorIntelligenceService::class),
                $app->make(\App\Services\SEOServices\ContentPerformanceAnalyzer::class)
            );
        });

        $this->app->singleton(\App\Services\AI\AIOrchestrator::class, function ($app) {
            return new \App\Services\AI\AIOrchestrator();
        });

        $this->app->singleton(\App\Services\AI\AIEventBus::class, function ($app) {
            return new \App\Services\AI\AIEventBus();
        });

        $this->app->singleton(\App\Services\AI\AIMemoryBank::class, function ($app) {
            return new \App\Services\AI\AIMemoryBank();
        });

        $this->app->singleton(\App\Services\AI\AIPlanner::class, function ($app) {
            return new \App\Services\AI\AIPlanner();
        });

        $this->app->singleton(\App\Services\AI\AIScheduler::class, function ($app) {
            return new \App\Services\AI\AIScheduler(
                $app->make(\App\Services\AI\AIOrchestrator::class)
            );
        });

        /*
         |------------------------------------------------------------------
         | AI Tool Registry (Phases 3/4/10/11/12/15)
         |
         | The ONLY gateway between AI workers and tenant data/external APIs.
         | Singleton: tool definitions are immutable after boot.
         |------------------------------------------------------------------
         */
        $this->app->singleton(\App\Services\AI\Tools\ToolRegistry::class);

        /*------------------------------------------------------------------
        | AI Provider Manager (Milestone 2)
        |
        | Single entry point for workers/services to reach an AI provider.
        | Bound as singleton so the same manager instance (with its resolved
        | providers) is shared across the app. OpenAI provider reads its key
        | from config('services.openai.key') = env('OPENAI_API_KEY').
        |------------------------------------------------------------------
        */
        $this->app->singleton(\App\Services\AI\Providers\AiProviderManager::class, function ($app) {
            return new \App\Services\AI\Providers\AiProviderManager(
                (array) config('ai-providers', [])
            );
        });

        /*
         |------------------------------------------------------------------
         | AI Provider abstraction (Milestone 2)
         |
         | Single controlled registry of AI providers. Workers/services call
         | AiProviderManager::attempt() — never raw HTTP to a vendor API.
         |------------------------------------------------------------------
         */
        $this->app->singleton(\App\Services\AI\Providers\AiProviderManager::class, function ($app) {
            return new \App\Services\AI\Providers\AiProviderManager(
                (array) config('ai-providers', [])
            );
        });
        $this->app->bind(
            \App\Contracts\AI\AIProviderInterface::class,
            fn ($app) => $app->make(\App\Services\AI\Providers\AiProviderManager::class)->defaultProvider()
        );

        /*
         |------------------------------------------------------------------
         | Social provider registry (inbound Instagram sync)
         |
         | Singleton registry mapping platform slug → provider class. The
         | InstagramSocialProvider is built with the Phase-2 TokenVault so
         | every media call carries a fresh token. Outbound publishing
         | (PublisherService) does NOT use this registry.
         |------------------------------------------------------------------
         */
        $this->app->singleton(
            \App\Services\SocialSync\SocialProviderRegistry::class,
            fn () => new \App\Services\SocialSync\SocialProviderRegistry()
        );
        $this->app->bind(
            \App\Services\SocialSync\Providers\InstagramSocialProvider::class,
            fn ($app) => new \App\Services\SocialSync\Providers\InstagramSocialProvider(
                $app->make(\App\Services\SocialSync\TokenVault::class)
            )
        );
        $this->app->bind(
            \App\Services\SocialSync\Providers\FacebookSocialProvider::class,
            fn ($app) => new \App\Services\SocialSync\Providers\FacebookSocialProvider(
                $app->make(\App\Services\SocialSync\TokenVault::class)
            )
        );
        $this->app->bind(
            \App\Services\SocialSync\Providers\TikTokSocialProvider::class,
            fn ($app) => new \App\Services\SocialSync\Providers\TikTokSocialProvider(
                $app->make(\App\Services\SocialSync\TokenVault::class)
            )
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        try {

            $this->app->booted(function () {
                try {
                    config(['firewall.responses.block.redirect' => route('access.denied')]);
                } catch (\Throwable $e) {
                    // Route may not be registered yet (e.g. during tests / fresh install).
                    // Default to null so the firewall fallback is used instead of crashing.
                    config(['firewall.responses.block.redirect' => null]);
                }
            });

            Paginator::useBootstrap();

            if(env("APP_DEBUG")){
                Config::set('sentry',[
                    'dsn' => site_settings('sentry_dns')
                ]);
            }


            view()->composer('admin.partials.sidebar', function ($view)  {

                $view->with([
                    'pending_deposits'      => PaymentLog::pending()->count(),
                    'pending_tickets'       => Ticket::pending()->count(),
                    'pending_withdraws'     => WithdrawLog::pending()->count(),
                    'pending_kycs'          => KycLog::pending()->count(),
                ]);
            });


            view()->composer('frontend.partials.header', function ($view)  {

                $view->with([
                    'menus'      => getCachedMenus()
                                              ->whereIn('menu_visibility',[(string)MenuVisibilty::BOTH->value,(string)MenuVisibilty::HEADER->value]),

                    'pages'      => Page::active()
                                          ->orderBy('serial_id')
                                          ->header()
                                          ->get(),
                ]);
            });





            view()->composer('frontend.partials.footer', function ($view)  {

                $view->with([
                    'menus'      => getCachedMenus()
                                        ->whereIn('menu_visibility',[(string)MenuVisibilty::BOTH->value ,(string) MenuVisibilty::FOOTER->value ]),

                    'pages'      => Page::active()
                                        ->orderBy('serial_id')
                                        ->footer()
                                        ->get(),
                ]);
            });



            try {
                view()->share('languages', Language::active()->get());
            } catch (\Throwable $e) {
                view()->share('languages', collect());
            }

            try {
                view()->share('currencies', \App\Models\Admin\Currency::active()->get());
            } catch (\Throwable $e) {
                view()->share('currencies', collect());
            }

        } catch (\Throwable $th) {

        }
    }
}
