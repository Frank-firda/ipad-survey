<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Named limiters so guest routes do not share one counter per IP.
        RateLimiter::for('pairing', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('public-results', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        // Authenticated email actions were both throttle:6,1, which shared a per-user counter.
        RateLimiter::for('email-verification', function (Request $request) {
            return Limit::perMinute(6)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        RateLimiter::for('verification-notification', function (Request $request) {
            return Limit::perMinute(6)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });
    }
}
