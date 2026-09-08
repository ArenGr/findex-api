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
        /*
         * Until Telegram and mail are migrated, notifications are logged
         * rather than sent - see LogPartnerNotifier for why that is not a
         * silent no-op. Swapping the binding is the whole of the change when
         * a real channel lands.
         */
        $this->app->bind(
            \App\Domain\Travel\Notifications\PartnerNotifier::class,
            \App\Domain\Travel\Notifications\LogPartnerNotifier::class,
        );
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

        /*
         * Travel requests. Each one fans out to up to eight agencies under the
         * sender's name, so this protects the partners as much as us - an
         * agency that starts receiving junk stops reading any of it.
         */
        RateLimiter::for('travel_requests', fn (Request $request) => Limit::perHour(3)
            ->by($request->user()?->id ?: $request->ip()));

        /*
         * An agency revising an offer. Far looser than filing a request - an
         * agency legitimately edits a quote several times while pricing it -
         * but bounded, because the endpoint is reachable with a token alone.
         */
        RateLimiter::for('travel_offers', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        /*
         * Exchange. Tighter than travel on the request side - each one puts a
         * live rate question in front of every office at once - and looser on
         * the office side, where a rate genuinely gets revised while the
         * market moves.
         */
        RateLimiter::for('exchange_requests', fn (Request $request) => Limit::perHour(5)
            ->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('exchange_offers', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
    }
}
