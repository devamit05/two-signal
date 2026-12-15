<?php

namespace App\Providers;

use App\Contracts\VerifiesFirebaseIdTokens;
use App\Services\Firebase\FirebaseIdTokenVerifier;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(VerifiesFirebaseIdTokens::class, FirebaseIdTokenVerifier::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.simple-desk');
        Paginator::defaultSimpleView('vendor.pagination.simple-desk');

        RateLimiter::for('push-api', function (Request $request) {
            return Limit::perMinute(60)->by((string) $request->ip());
        });
    }
}
