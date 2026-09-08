<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Mortgages\Data\RankedMortgage;
use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One ranked offer.
 *
 * Every figure a reader is asked to trust comes with what it rests on:
 * `rate_basis` says whether the rate is the published effective rate or only
 * the headline nominal, and `badges` carry the rest - floating, subsidised,
 * on promotion, stale. A comparison table that shows a number without saying
 * what kind of number it is invites the wrong choice.
 *
 * @property RankedMortgage $resource
 */
class RankedMortgageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row = $this->resource;
        $offer = $row->offer;

        return [
            'organization' => [
                'slug' => $offer->organization->slug,
                'name' => $offer->organization->name,
            ],

            'currency' => $offer->currency,
            'category' => $offer->category,
            'rate_type' => $offer->rate_type->value,

            // The rate this was ranked on, and where it came from.
            'effective_rate' => Decimal::at($row->effectiveRatePercent, 2),
            'rate_basis' => $row->rateBasis,

            'nominal_rate_min' => Decimal::at($offer->interest_rate_min, 2),
            'nominal_rate_max' => Decimal::at($offer->interest_rate_max, 2),
            'apr_min' => Decimal::at($offer->apr_min, 2),
            'apr_max' => Decimal::at($offer->apr_max, 2),

            // Money, so fixed-scale strings like everywhere else.
            'monthly_payment' => Decimal::money($row->monthlyPayment),
            'total_cost' => Decimal::money($row->totalCost),

            'term_min_months' => $offer->term_min_months,
            'term_max_months' => $offer->term_max_months,
            'min_down_payment_percent' => Decimal::at($offer->min_down_payment_percent, 2),
            'min_amount' => Decimal::money($offer->min_amount),
            'max_amount' => Decimal::money($offer->max_amount),

            'badges' => $row->badges,
            'source_url' => $offer->source_url,
            'source_tier' => $offer->source_tier,
            'promo_ends_at' => $offer->promo_ends_at?->toDateString(),
            'scraped_at' => $offer->scraped_at?->toIso8601String(),
        ];
    }
}
