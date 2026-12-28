<?php

namespace App\Providers;

use App\Support\PairingCode;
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
        // Venue NAT: 60/min per IP, plus 10/min per IP and normalized pairing code.
        RateLimiter::for('pairing', function (Request $request) {
            return $this->pairingCodeLimits($request);
        });

        RateLimiter::for('public-results', function (Request $request) {
            return $this->pairingCodeLimits($request);
        });

        // Authenticated email actions were both throttle:6,1, which shared a per-user counter.
        RateLimiter::for('email-verification', function (Request $request) {
            return Limit::perMinute(6)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        RateLimiter::for('verification-notification', function (Request $request) {
            return Limit::perMinute(6)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });
    }

    /**
     * @return list<Limit>
     */
    private function pairingCodeLimits(Request $request): array
    {
        $ip = (string) $request->ip();
        $code = PairingCode::normalize($request->input('pairing_code'));

        return [
            Limit::perMinute(60)->by($ip),
            // Distinct keys so a missing code does not increment the IP ceiling twice.
            Limit::perMinute(10)->by($code === '' ? $ip.'|missing-code' : $ip.'|'.$code),
        ];
    }
}
