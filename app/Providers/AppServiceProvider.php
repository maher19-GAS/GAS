<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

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
        $this->configureRateLimiting();

        // Short-lived access tokens; rotating refresh tokens.
        Passport::tokensExpireIn(now()->addHour());
        Passport::refreshTokensExpireIn(now()->addDays(14));
        Passport::personalAccessTokensExpireIn(now()->addHour());
    }

    /**
     * Per-endpoint, per-IP, per-client rate limiters for the public API.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('gas-initiate', static function (Request $request): Limit {
            $client = $request->header('X-Client-ID', 'unknown');
            $key = (is_string($client) ? $client : 'unknown').'|'.($request->ip() ?? 'unknown');

            return Limit::perMinute(20)->by($key);
        });

        RateLimiter::for('gas-continue', static function (Request $request): Limit {
            $flowId = $request->input('flow_id');
            $key = (is_string($flowId) ? $flowId : 'unknown').'|'.($request->ip() ?? 'unknown');

            return Limit::perMinute(30)->by($key);
        });
    }
}
