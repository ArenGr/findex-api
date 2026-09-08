<?php

namespace App\Domain\Mortgages\Data;

use App\Models\MortgageOffer;

/**
 * One offer evaluated against a scenario: the rate it was actually ranked on,
 * where that rate came from, what it costs a month, whether the borrower
 * qualifies, whether there was enough data to rank it at all, and the badges
 * that explain any of those to a reader.
 */
final class RankedMortgage
{
    /** @param list<string> $badges */
    public function __construct(
        public readonly MortgageOffer $offer,
        public readonly ?float $effectiveRatePercent,
        /** 'apr' | 'nominal' | 'none' */
        public readonly string $rateBasis,
        public readonly ?float $monthlyPayment,
        public readonly ?float $totalCost,
        public readonly bool $eligible,
        public readonly bool $complete,
        public readonly array $badges,
    ) {}

    public function hasBadge(string $badge): bool
    {
        return in_array($badge, $this->badges, true);
    }
}
