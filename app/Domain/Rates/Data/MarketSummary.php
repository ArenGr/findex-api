<?php

namespace App\Domain\Rates\Data;

use App\Support\Decimal;

/**
 * What the board says about the market as a whole.
 *
 * Computed over every matching row before anything is paged away, so "the best
 * rate" means the best in the market rather than the best of the ten currently
 * on screen - which is what the badge, the summary and the savings line all
 * claim to be about.
 */
final class MarketSummary
{
    public function __construct(
        public readonly int $rates,
        public readonly int $organizations,
        public readonly ?float $best,
        public readonly ?float $worst,
        /** Only meaningful with more than one quote to compare. */
        public readonly ?float $spread,
        public readonly ?float $average,
        /**
         * What choosing the best rate instead of the worst is worth on the
         * amount the visitor entered. Null unless they entered one - most
         * people arrive to read today's rates, and a figure invented for an
         * amount nobody asked about is noise.
         */
        public readonly ?float $saving = null,
        /**
         * Every rate on the board is more than a day old. Said once about the
         * board rather than repeated on every row.
         */
        public readonly bool $allStale = false,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            // Counts are counts - real integers.
            'rates' => $this->rates,
            'organizations' => $this->organizations,

            // Everything below is a rate or an amount of money, so it is a
            // fixed-scale string like every other rate this API publishes.
            // See App\Support\Decimal for why.
            'best' => Decimal::rate($this->best),
            'worst' => Decimal::rate($this->worst),
            'spread' => Decimal::rate($this->spread),
            'average' => Decimal::rate($this->average),
            'saving' => Decimal::money($this->saving),

            'all_stale' => $this->allStale,
        ];
    }
}
