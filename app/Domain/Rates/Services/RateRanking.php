<?php

namespace App\Domain\Rates\Services;

use App\Domain\Rates\Data\MarketSummary;
use App\Domain\Rates\Data\RateIntent;
use App\Models\CurrencyRate;
use Illuminate\Support\Collection;

/**
 * Who is winning, and by how much.
 *
 * Banks and exchange offices are ranked as one list on purpose: the visitor
 * wants the best rate, not a per-market league table. They quote very
 * different levels - roughly 363 against 384 for USD cash - so each row still
 * carries its own market so the difference is visible, and the market filter
 * still narrows to one or the other.
 */
class RateRanking
{
    /** A rate is stale once it is more than a day old. */
    private const STALE_AFTER_HOURS = 24;

    /**
     * Stamps every row with its rank and returns what the market looks like.
     *
     * Rank is computed from the rate values, independent of the sort the
     * visitor chose: they may have ordered by spread or by distance, in which
     * case the first row is not rank one. Equal rates share a rank, so two
     * joint seconds are followed by a fourth.
     *
     * @param  Collection<int, CurrencyRate>  $rates
     */
    public function apply(Collection $rates, RateIntent $intent, ?float $amount = null): MarketSummary
    {
        $field = $intent->column();
        $values = $rates->map(fn (CurrencyRate $rate) => (float) $rate->{$field});

        if ($values->isEmpty()) {
            return new MarketSummary(rates: 0, organizations: 0, best: null, worst: null, spread: null, average: null);
        }

        // Selling the currency, the most AMD back wins. Buying it, the least
        // paid does.
        $best = $intent->prefersHigher() ? $values->max() : $values->min();
        $worst = $intent->prefersHigher() ? $values->min() : $values->max();

        $ordered = $values->unique()->sort()->values();
        if ($intent->prefersHigher()) {
            $ordered = $ordered->reverse()->values();
        }

        /*
         * Keyed by a fixed-precision string, never by the float itself. PHP
         * casts a float array key to int, which would collapse 365.50 and
         * 365.00 onto the same key and give two different rates the same rank.
         */
        $rankByValue = [];
        foreach ($ordered as $index => $value) {
            $rankByValue[self::key($value)] = $index + 1;
        }

        foreach ($rates as $rate) {
            $rate->rank = $rankByValue[self::key((float) $rate->{$field})] ?? null;
        }

        return new MarketSummary(
            rates: $rates->count(),
            organizations: $rates->pluck('organization_id')->unique()->count(),
            best: $best,
            worst: $worst,
            // Only meaningful with more than one quote to compare.
            spread: $rates->count() > 1 ? abs($best - $worst) : null,
            average: round($values->avg(), 4),
            saving: $amount === null || $rates->count() < 2
                ? null
                : abs($this->convert($amount, $best, $intent) - $this->convert($amount, $worst, $intent)),
            allStale: $rates->every(fn (CurrencyRate $rate) => $this->isStale($rate)),
        );
    }

    /**
     * What the visitor ends up with.
     *
     * Selling foreign currency, they hand over the amount and receive AMD, so
     * it multiplies. Buying it, they are asking how much AMD one unit costs,
     * so it divides. Which of the two applies is a domain rule, which is why
     * it lives here rather than being re-derived by each client.
     */
    public function convert(float $amount, float $rate, RateIntent $intent): float
    {
        if ($rate <= 0.0) {
            return 0.0;
        }

        return $intent === RateIntent::SELL ? $amount * $rate : $amount / $rate;
    }

    public function isStale(CurrencyRate $rate): bool
    {
        return $rate->scraped_at === null
            || $rate->scraped_at->lt(now()->subHours(self::STALE_AFTER_HOURS));
    }

    /** Stable array-key form of a rate, immune to float-to-int key casting. */
    private static function key(float $value): string
    {
        return number_format($value, 4, '.', '');
    }
}
