<?php

namespace App\Providers;

use App\Auth\NoRememberUserProvider;
use App\Support\SchoolProfile;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The school profile is read once per request (and once per test).
        $this->app->scoped(SchoolProfile::class);

        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // config/auth.php: accounts from the users table, with "Remember me" cookies refused.
        Auth::provider('eloquent-no-remember', fn ($app, array $config) => new NoRememberUserProvider($app['hash'], $config['model']));

        // The public application form (online registration): per IP, so reference numbers can't
        // be guessed and the form can't be flooded. The status page is also limited per reference
        // number (PublicApplicationController::lookup).
        RateLimiter::for('apply-submit', fn (Request $request) => Limit::perHour(5)->by($request->ip()));
        RateLimiter::for('apply-status', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
    }
}
