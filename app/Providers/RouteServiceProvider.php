<?php

namespace App\Providers;

use App\Enums\StatusEnum;
use App\Models\Country;
use App\Models\Visitor;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {

        $this->configureRateLimiting();

        $this->routes(function () {

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
            ->group(base_path('routes/web.php'));

            Route::middleware('web')
                ->group(base_path('routes/user.php'));

            Route::middleware('web')
                ->group(base_path('routes/admin.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting() :void
    {

        // Always register the API rate limiter with a sane fallback.
        // This is critical: the `throttle:api` middleware on the api group
        // requires this limiter to exist or requests abort with a blank 404.
        $hitLimit = 60;
        try {
            $hitLimit = (int) (site_settings('api_route_rate_limit') ?: 60);
        } catch (\Throwable $e) {
            $hitLimit = 60; // settings table not available (e.g. during tests / fresh install)
        }

        RateLimiter::for('api', function (Request $request) use($hitLimit) {

            return Limit::perMinute($hitLimit)->by($request->user()?->id ?: $request->ip());
        });

        // AI Assistant limiter (Phase 18): per-user, deliberately tighter than
        // the global API limiter because each call can fan out into tools.
        RateLimiter::for('ai-assistant', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        try {

            RateLimiter::for('refresh', function(Request $request){

                if(site_settings('dos_prevent') == StatusEnum::true->status()){

                    $key          = 'dos.'.get_real_ip();
                    $maxAttempt   = (int) site_settings("dos_attempts");
                    $sec          = (int) site_settings("dos_attempts_in_second");
                    if(RateLimiter::tooManyAttempts($key,$maxAttempt)){

                        $ipinfo         = get_ip_info();
                        $ipAddress      = get_real_ip();
                        $country        = Country::insertOrupdtae($ipinfo);
                        $ip             = Visitor::insertOrupdtae($ipAddress,$ipinfo,$country);
                        if(site_settings("dos_security") == 'block_ip'){
                            $ip->is_blocked = StatusEnum::true->status();
                            $ip->save();
                        }
                        else{
                            session()->forget('dos_captcha');
                            session()->put("security_captcha",true);
                        }

                    }
                    else{
                        RateLimiter::hit($key,$sec);
                    }
                }
            });



        } catch (\Throwable $th) {
        }

    }
}
