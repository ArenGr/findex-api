<?php

namespace App\Domain\Organizations\Services;

use App\Enums\RateType;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Organization;
use App\Support\Decimal;
use Illuminate\Support\Collection;

/**
 * Two or three organizations side by side.
 *
 * The comparison is deliberately narrow: a curated set of currencies at the
 * cash rate, not everything each organization publishes. A table wide enough
 * to hold eleven currencies for three organizations is one nobody reads, and
 * the point of this page is a decision between a handful of options rather
 * than a second copy of the rate board.
 */
class OrganizationComparison
{
    /**
     * The currencies the table carries, in display order.
     *
     * The three that between them account for almost every retail exchange in
     * the country. The old application listed the ruble here under its legacy
     * RUR code; the new schema stores ISO RUB - see App\Enums\CurrencyCode.
     */
    public const CURRENCIES = ['USD', 'EUR', 'RUB'];

    /** Beyond three the columns are too narrow to read on a phone. */
    public const MAX_ORGANIZATIONS = 3;

    /**
     * @param  array<int, string>  $slugs
     * @return array{organizations: Collection<int, Organization>, currencies: array<int, array<string, mixed>>, rates: array<string, array<string, mixed>>}
     */
    public function build(array $slugs): array
    {
        $slugs = array_slice(
            array_values(array_unique(array_filter($slugs))),
            0,
            self::MAX_ORGANIZATIONS,
        );

        if ($slugs === []) {
            return ['organizations' => collect(), 'currencies' => [], 'rates' => []];
        }

        $organizations = Organization::query()
            ->active()
            ->withRatingStats()
            ->whereIn('slug', $slugs)
            // Held in the order the visitor picked them, not the order the
            // database returned them - the columns should not reshuffle
            // between one visit and the next.
            ->get()
            ->sortBy(fn (Organization $organization) => array_search($organization->slug, $slugs, true))
            ->values();

        $currencies = Currency::query()
            ->active()
            ->whereIn('code', self::CURRENCIES)
            ->inDisplayOrder()
            ->get();

        $rates = CurrencyRate::query()
            ->with(['currency', 'organization'])
            ->whereIn('organization_id', $organizations->pluck('id'))
            ->whereIn('currency_id', $currencies->pluck('id'))
            ->where('rate_type', RateType::CASH)
            ->get();

        return [
            'organizations' => $organizations,
            'currencies' => $currencies->map(fn (Currency $currency) => [
                'code' => $currency->code,
                'name' => $currency->name,
                'symbol' => $currency->symbol,
            ])->all(),
            /*
             * Nested by organization, then by currency: rates[slug][code].
             *
             * A flat "slug.CODE" key looks up in one step, but it puts a dot
             * inside a key - which fights every dot-path convention a client
             * might reach for, and makes the client build its lookup key by
             * string concatenation. Two levels read the same in practice
             * (rates[slug]?.[code]) and a missing entry is a plain undefined,
             * which is what a currency an organization does not quote should
             * be: a gap in the table rather than a zero.
             */
            'rates' => $rates
                ->groupBy(fn (CurrencyRate $rate) => $rate->organization->slug)
                ->map(fn ($forOrganization) => $forOrganization
                    ->mapWithKeys(fn (CurrencyRate $rate) => [
                        $rate->currency->code => [
                            'buy_rate' => Decimal::rate($rate->buy_rate),
                            'sell_rate' => Decimal::rate($rate->sell_rate),
                            'scraped_at' => $rate->scraped_at?->toIso8601String(),
                        ],
                    ])->all())
                ->all(),
        ];
    }

    /**
     * Which organization leads each currency and side, so the table can mark
     * the winning cell in each row.
     *
     * Computed across the compared set only - "best of these three", which is
     * the question this page is answering. The organization page says whether
     * a rate leads the whole country.
     *
     * @param  array<string, array<string, array<string, mixed>>>  $rates
     * @return array<string, array{buy: ?string, sell: ?string}>
     */
    public function leaders(array $rates, array $slugs, array $currencyCodes): array
    {
        $leaders = [];

        foreach ($currencyCodes as $code) {
            $bestBuy = null;
            $bestSell = null;

            foreach ($slugs as $slug) {
                $cell = $rates[$slug][$code] ?? null;

                if ($cell === null) {
                    continue;
                }

                if ($bestBuy === null || (float) $cell['buy_rate'] > (float) $rates[$bestBuy][$code]['buy_rate']) {
                    $bestBuy = $slug;
                }

                if ($bestSell === null || (float) $cell['sell_rate'] < (float) $rates[$bestSell][$code]['sell_rate']) {
                    $bestSell = $slug;
                }
            }

            $leaders[$code] = ['buy' => $bestBuy, 'sell' => $bestSell];
        }

        return $leaders;
    }
}
