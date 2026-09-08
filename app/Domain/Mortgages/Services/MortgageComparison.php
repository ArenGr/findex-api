<?php

namespace App\Domain\Mortgages\Services;

use App\Domain\Mortgages\Data\MortgageScenario;
use App\Domain\Mortgages\Data\RankedMortgage;
use App\Models\MortgageOffer;
use Illuminate\Support\Collection;

/**
 * Ranks mortgage offers for a borrower, honestly.
 *
 * The rules that keep the ranking meaningful, carried over from the old
 * application because they were right:
 *
 *   1. Never compare across products. Offers are ranked only within one
 *      (category, currency) cohort - a USD new-build loan and an AMD resale
 *      loan are different questions and their headline rates are not
 *      comparable.
 *   2. Rank on the effective rate (APR, փաստացի տոկոսադրույք), which folds in
 *      fees and mandatory insurance. Nominal is a fallback only, and an offer
 *      ranked on it is badged so the reader knows.
 *   3. Data quality is part of the ranking. An offer with no rate cannot be
 *      ranked at all and goes to a separate list; an expired promotion is not
 *      today's market; a stale or low-tier figure is badged and demoted.
 *
 * Subsidised cohorts are ranked as their own cohort because eligibility gates
 * who can take them at all. The income-tax refund is deliberately not applied:
 * it depends on the borrower's tax paid, the property being primary-market,
 * the region and the agreement date, so it belongs in an opt-in decorator
 * rather than in the default comparison.
 *
 * ---
 *
 * One thing this deliberately does that the old PHP ranker did not.
 *
 * The old application ranked twice, in two languages. This service ranked for
 * the market benchmark, and a separate JavaScript component re-ranked the
 * table live as the visitor changed their scenario - with a simpler rule set
 * that knew nothing about APR, badges, promotions, source tier or staleness,
 * and one rule this did not have: only a bank's cheapest qualifying offer was
 * shown, so a bank publishing three variants could not fill the table. The
 * JavaScript carried a comment warning that any change had to be made in the
 * Blade template too.
 *
 * There is now one ranker. The "best per organization" rule was the good half
 * of the duplicate and is kept here as an option, on by default.
 */
class MortgageComparison
{
    /**
     * Categories whose rate is only available to eligible borrowers, ranked as
     * their own cohort rather than mixed in with open-market products.
     */
    public const SUBSIDIZED_CATEGORIES = ['young_family', 'nmc'];

    /**
     * How far a figure may drift from now before it is flagged stale. A daily
     * scrape means anything older than this went unrefreshed - the source
     * probably changed shape or started blocking us.
     */
    private const STALE_AFTER_DAYS = 45;

    /**
     * Trust order for where a figure came from, best first. A fresh official
     * page should never lose a tie to a news snippet.
     */
    private const SOURCE_TIER_RANK = [
        'official_page' => 0,
        'official_pdf' => 1,
        'aggregator' => 2,
        'news' => 3,
    ];

    /**
     * @param  Collection<int, MortgageOffer>  $offers
     * @return array{ranked: list<RankedMortgage>, incomplete: list<RankedMortgage>, ineligible: int}
     */
    public function rank(
        Collection $offers,
        MortgageScenario $scenario,
        bool $bestPerOrganization = true,
    ): array {
        $inCohort = $offers->filter(fn (MortgageOffer $offer) => $this->inCohort($offer, $scenario));

        $evaluated = $inCohort
            ->map(fn (MortgageOffer $offer) => $this->evaluate($offer, $scenario))
            ->values();

        [$eligible, $ineligible] = $evaluated->partition(fn (RankedMortgage $row) => $row->eligible);
        [$complete, $incomplete] = $eligible->partition(fn (RankedMortgage $row) => $row->complete);

        $ranked = $complete->sort($this->comparator())->values();

        if ($bestPerOrganization) {
            $ranked = $this->bestPerOrganization($ranked);
        }

        return [
            'ranked' => $ranked->values()->all(),
            'incomplete' => $incomplete->values()->all(),
            // Reported as a count rather than a list: a borrower does not need
            // to read eleven offers they cannot have, but "eleven more you do
            // not qualify for" tells them the filter is doing something.
            'ineligible' => $ineligible->count(),
        ];
    }

    /**
     * One row per organization - the cheapest of theirs the borrower
     * qualifies for.
     *
     * A bank publishing a fixed and three floating variants of the same
     * product would otherwise take four of the first six rows, which reads as
     * four options when it is one lender.
     *
     * @param  Collection<int, RankedMortgage>  $ranked
     * @return Collection<int, RankedMortgage>
     */
    private function bestPerOrganization(Collection $ranked): Collection
    {
        // Already in rank order, so the first occurrence of each organization
        // is its best.
        return $ranked->unique(fn (RankedMortgage $row) => $row->offer->organization_id);
    }

    private function inCohort(MortgageOffer $offer, MortgageScenario $scenario): bool
    {
        return $offer->category === $scenario->category
            && $offer->currency === $scenario->currency;
    }

    private function evaluate(MortgageOffer $offer, MortgageScenario $scenario): RankedMortgage
    {
        $asOf = $scenario->asOf();
        $badges = [];

        [$rate, $basis] = $offer->effectiveRate();

        if ($basis === 'nominal') {
            $badges[] = 'rate_only';
        }

        if ($basis === 'apr' && $offer->apr_max !== null && (float) $offer->apr_max > $rate) {
            $badges[] = 'rate_varies';
        } elseif ($basis === 'nominal' && $offer->interest_rate_max !== null && (float) $offer->interest_rate_max > $rate) {
            $badges[] = 'rate_varies';
        }

        if (! $offer->rate_type->isFixed()) {
            $badges[] = 'floating';
        }

        if (in_array($offer->category, self::SUBSIDIZED_CATEGORIES, true)) {
            $badges[] = 'subsidy';
        }

        $promoExpired = false;

        if ($offer->promo_ends_at !== null) {
            if ($offer->promo_ends_at->lt($asOf)) {
                $badges[] = 'promo_expired';
                $promoExpired = true;
            } else {
                $badges[] = 'promo';
            }
        }

        if ($offer->scraped_at !== null && $offer->scraped_at->lt($asOf->copy()->subDays(self::STALE_AFTER_DAYS))) {
            $badges[] = 'stale';
        }

        [$monthly, $total] = $rate !== null
            ? $this->annuity($scenario->amount, $rate, $scenario->termMonths)
            : [null, null];

        return new RankedMortgage(
            offer: $offer,
            effectiveRatePercent: $rate,
            rateBasis: $basis,
            monthlyPayment: $monthly,
            totalCost: $total,
            eligible: $this->isEligible($offer, $scenario),
            // Rankable only with a rate, and not on an expired promotion.
            complete: $rate !== null && ! $promoExpired,
            badges: $badges,
        );
    }

    /**
     * A missing constraint is not a disqualification - only a stated one the
     * scenario violates.
     *
     * An offer that does not publish its amount band is not thereby
     * ineligible; it simply cannot be checked on that axis, and dropping it
     * would punish the bank for being less forthcoming rather than for having
     * a worse product.
     */
    private function isEligible(MortgageOffer $offer, MortgageScenario $scenario): bool
    {
        if ($offer->min_amount !== null && $scenario->amount < (float) $offer->min_amount) {
            return false;
        }

        if ($offer->max_amount !== null && $scenario->amount > (float) $offer->max_amount) {
            return false;
        }

        if ($offer->term_min_months !== null && $scenario->termMonths < $offer->term_min_months) {
            return false;
        }

        if ($offer->term_max_months !== null && $scenario->termMonths > $offer->term_max_months) {
            return false;
        }

        if ($offer->min_down_payment_percent !== null
            && $scenario->downPaymentPercent !== null
            && $scenario->downPaymentPercent < (float) $offer->min_down_payment_percent) {
            return false;
        }

        return true;
    }

    /**
     * Standard annuity: the level monthly payment that amortises the
     * principal over the term, and the total paid across it. A zero rate
     * degenerates to straight-line repayment.
     *
     * @return array{0: float, 1: float}
     */
    private function annuity(float $principal, float $annualRatePercent, int $months): array
    {
        if ($months <= 0) {
            return [0.0, 0.0];
        }

        $monthlyRate = $annualRatePercent / 100 / 12;

        if ($monthlyRate <= 0.0) {
            $payment = $principal / $months;

            return [$payment, $payment * $months];
        }

        $payment = $principal * $monthlyRate / (1 - (1 + $monthlyRate) ** (-$months));

        return [$payment, $payment * $months];
    }

    /**
     * Cheapest effective rate first, then the tie-breakers in the order that
     * matters to a borrower: a lower required down payment, a longer term
     * ceiling, a fixed rate over a floating one, a more trustworthy source,
     * and finally the fresher figure.
     */
    private function comparator(): callable
    {
        return fn (RankedMortgage $a, RankedMortgage $b): int => $this->compareRate($a, $b)
            ?: $this->compareDownPayment($a, $b)
            ?: $this->compareTermCeiling($a, $b)
            ?: $this->compareRateType($a, $b)
            ?: $this->compareSourceTier($a, $b)
            ?: $this->compareFreshness($a, $b);
    }

    private function compareRate(RankedMortgage $a, RankedMortgage $b): int
    {
        return $a->effectiveRatePercent <=> $b->effectiveRatePercent;
    }

    private function compareDownPayment(RankedMortgage $a, RankedMortgage $b): int
    {
        // An unstated requirement sorts after a stated lower one.
        return ((float) ($a->offer->min_down_payment_percent ?? INF))
            <=> ((float) ($b->offer->min_down_payment_percent ?? INF));
    }

    private function compareTermCeiling(RankedMortgage $a, RankedMortgage $b): int
    {
        return ($b->offer->term_max_months ?? 0) <=> ($a->offer->term_max_months ?? 0);
    }

    private function compareRateType(RankedMortgage $a, RankedMortgage $b): int
    {
        return ($a->offer->rate_type->isFixed() ? 0 : 1) <=> ($b->offer->rate_type->isFixed() ? 0 : 1);
    }

    private function compareSourceTier(RankedMortgage $a, RankedMortgage $b): int
    {
        $unknown = count(self::SOURCE_TIER_RANK);

        return (self::SOURCE_TIER_RANK[$a->offer->source_tier] ?? $unknown)
            <=> (self::SOURCE_TIER_RANK[$b->offer->source_tier] ?? $unknown);
    }

    private function compareFreshness(RankedMortgage $a, RankedMortgage $b): int
    {
        return ($b->offer->scraped_at?->timestamp ?? 0) <=> ($a->offer->scraped_at?->timestamp ?? 0);
    }
}
