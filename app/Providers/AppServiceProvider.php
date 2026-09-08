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
        /*
         * Review submission. Keyed by account where there is one and by IP
         * otherwise, since the endpoint is open to guests on purpose and the
         * abuse it invites is a burst of fake ratings against one
         * organization's reputation.
         */
        RateLimiter::for('reviews', fn (Request $request) => Limit::perHour(5)
            ->by($request->user()?->id ?: $request->ip()));
    }
}
