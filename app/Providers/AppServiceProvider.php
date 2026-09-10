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

        // Mail is real; MAIL_MAILER decides whether it leaves the machine.
        $this->app->bind(
            \App\Domain\Accounts\Notifications\VerificationMailer::class,
            \App\Domain\Accounts\Notifications\MailVerificationMailer::class,
        );

        /*
         * Insurance pricing. Unavailable until the live source is migrated
         * with the rest of the outbound integrations - it creates a draft
         * contract at a third party using somebody's plate, ID and bank
         * account, which is not something to port blind and leave untested.
         *
         * Reporting unavailable is deliberate: an empty premium set would show
         * six insurers all appearing to have declined, which is a lie about
         * six businesses.
         */
        $this->app->bind(
            \App\Domain\Insurance\Services\MarketQuoteSource::class,
            \App\Domain\Insurance\Services\UnavailableMarketQuoteSource::class,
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

        /*
         * Insurance pricing. Tight, because every one of these is a live call
         * to a third party that creates a draft contract on their side - this
         * is not an endpoint anybody should be able to hammer.
         */
        RateLimiter::for('insurance_quotes', fn (Request $request) => Limit::perHour(5)
            ->by($request->user()?->id ?: $request->ip()));
    }
}
