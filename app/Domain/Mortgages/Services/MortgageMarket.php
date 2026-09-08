<?php

namespace App\Domain\Mortgages\Services;

use App\Models\MortgageOffer;
use App\Support\Decimal;
use Illuminate\Support\Collection;

/**
 * What the mortgage market looks like today, before any one bank's offer is
 * read.
 *
 * A rate in isolation means nothing to most people - 11.5% is cheap or dear
 * only against what everyone else is charging. So a headline benchmark and a
 * product-by-product overview come first, and an individual offer is then
 * read against them.
 *
 * These are averages of the offers we have collected, not a survey index, and
 * the response says so in `basis` so a client can label it honestly rather
 * than implying an authority this does not have.
 */
class MortgageMarket
{
    /**
     * The headline for one cohort: how many offers, their average effective
     * rate, the cheapest, and how fresh the figures are.
     *
     * @param  Collection<int, MortgageOffer>  $offers
     * @return array<string, mixed>
     */
    public function benchmark(Collection $offers): array
    {
        $rated = $this->rated($offers);
        $rates = $rated->map(fn (MortgageOffer $offer) => $offer->effectiveRate()[0]);

        return [
            'offers' => $rated->count(),
            'organizations' => $rated->pluck('organization_id')->unique()->count(),
            'average_rate' => $rates->isEmpty() ? null : Decimal::at($rates->avg(), 2),
            'lowest_rate' => $rates->isEmpty() ? null : Decimal::at($rates->min(), 2),
            'as_of' => $rated->max(fn (MortgageOffer $offer) => $offer->scraped_at)?->toIso8601String(),
            // What the average is an average of, so a client can say so.
            'basis' => 'collected_offers',
        ];
    }

    /**
     * One benchmark row per (currency, category) actually present, so every
     * product is visible at a glance rather than only the default cohort.
     *
     * @param  Collection<int, MortgageOffer>  $offers
     * @return list<array<string, mixed>>
     */
    public function overview(Collection $offers): array
    {
        $currencyOrder = ['AMD' => 0, 'USD' => 1, 'EUR' => 2];

        return $this->rated($offers)
            ->groupBy(fn (MortgageOffer $offer) => $offer->currency.'|'.$offer->category)
            ->map(function (Collection $group) {
                $rates = $group->map(fn (MortgageOffer $offer) => $offer->effectiveRate()[0]);
                $first = $group->first();

                return [
                    'currency' => $first->currency,
                    'category' => $first->category,
                    'offers' => $group->count(),
                    'organizations' => $group->pluck('organization_id')->unique()->count(),
                    'average_rate' => Decimal::at($rates->avg(), 2),
                    'lowest_rate' => Decimal::at($rates->min(), 2),
                ];
            })
            ->sortBy([
                fn (array $a, array $b) => ($currencyOrder[$a['currency']] ?? 99) <=> ($currencyOrder[$b['currency']] ?? 99),
                fn (array $a, array $b) => (float) $a['average_rate'] <=> (float) $b['average_rate'],
            ])
            ->values()
            ->all();
    }

    /**
     * The offers an average may honestly be taken over: those with a rate at
     * all, and not on a promotion that has already ended. An expired headline
     * is not part of today's market.
     *
     * @param  Collection<int, MortgageOffer>  $offers
     * @return Collection<int, MortgageOffer>
     */
    private function rated(Collection $offers): Collection
    {
        return $offers
            ->filter(fn (MortgageOffer $offer) => $offer->effectiveRate()[0] !== null)
            ->reject(fn (MortgageOffer $offer) => $offer->promo_ends_at !== null && $offer->promo_ends_at->isPast())
            ->values();
    }
}
