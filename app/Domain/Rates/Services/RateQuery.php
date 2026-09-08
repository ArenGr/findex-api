<?php

namespace App\Domain\Rates\Services;

use App\Domain\Rates\Data\RateIntent;
use App\Domain\Rates\Data\RateSort;
use App\Enums\RateType;
use App\Models\Currency;
use App\Models\CurrencyRate;
use Illuminate\Support\Collection;

/**
 * Reading the board: which rows, in which order.
 *
 * In the legacy application all of this lived inside a 787-line controller
 * action alongside caching, pagination, geo-distance and view formatting. It
 * is extracted here because three different callers need the same answer - the
 * website, the public API, and the Telegram bot - and the first time two of
 * them disagreed about "the best USD rate" nobody could say which was right.
 */
class RateQuery
{
    /**
     * Every current rate for one currency and transaction type, ordered.
     *
     * @return Collection<int, CurrencyRate>
     */
    public function forCurrency(
        Currency $currency,
        RateType $type,
        RateIntent $intent = RateIntent::SELL,
        RateSort $sort = RateSort::BEST,
    ): Collection {
        $rates = CurrencyRate::query()
            ->with(['organization', 'currency'])
            ->where('currency_id', $currency->id)
            ->where('rate_type', $type)
            ->fromActiveOrganizations()
            ->get();

        return $this->sort($rates, $intent, $sort);
    }

    /**
     * The rate types that actually have rows for this currency.
     *
     * Coverage is very uneven - KZT is cash-only, and card/cross/transfer come
     * from one or two organizations - so offering every type for every currency
     * guarantees dead ends. The central bank's reference rate is excluded: it
     * is the official published rate, not a counter anyone can walk up to, so
     * presenting it as a peer of Cash and Card sent people to rows they could
     * not act on. It is surfaced separately as a single reference line.
     *
     * @return Collection<int, RateType>
     */
    public function availableTypes(Currency $currency): Collection
    {
        $present = CurrencyRate::query()
            ->where('currency_id', $currency->id)
            ->fromActiveOrganizations()
            ->distinct()
            ->pluck('rate_type')
            ->map(fn ($type) => $type instanceof RateType ? $type->value : (string) $type)
            ->all();

        // Re-ordered to the enum's declaration order. DISTINCT returns rows in
        // whatever order the index yields, which is alphabetical and therefore
        // arbitrary from a visitor's point of view.
        return collect(RateType::transactable())
            ->filter(fn (RateType $type) => in_array($type->value, $present, true))
            ->values();
    }

    /**
     * The first type with data that is not the one already selected.
     *
     * Used to offer a way forward from an empty board rather than a bare
     * "nothing found" - the coverage is uneven enough that landing on an empty
     * combination is a normal thing to do, not a mistake.
     */
    public function suggestedType(Currency $currency, RateType $selected): ?RateType
    {
        return $this->availableTypes($currency)
            ->first(fn (RateType $type) => $type !== $selected);
    }

    /**
     * The central bank's published reference rate, shown as context.
     *
     * Several scrapers publish it, so this takes the most recently read one.
     * Buy and sell are identical on these rows, which is why one figure is
     * enough.
     */
    public function centralBankRate(Currency $currency): ?CurrencyRate
    {
        return CurrencyRate::query()
            ->with(['organization', 'currency'])
            ->where('currency_id', $currency->id)
            ->where('rate_type', RateType::CENTRAL_BANK)
            ->fromActiveOrganizations()
            ->latest('scraped_at')
            ->first();
    }

    /**
     * @param  Collection<int, CurrencyRate>  $rates
     * @return Collection<int, CurrencyRate>
     */
    private function sort(Collection $rates, RateIntent $intent, RateSort $sort): Collection
    {
        return match ($sort) {
            // The default: order by whichever column answers the intent, in
            // whichever direction is good for the visitor.
            RateSort::BEST => $intent->prefersHigher()
                ? $rates->sortByDesc(fn (CurrencyRate $rate) => (float) $rate->buy_rate)->values()
                : $rates->sortBy(fn (CurrencyRate $rate) => (float) $rate->sell_rate)->values(),

            // Clicking a column header sorts by that column, best-first from
            // the visitor's side: highest someone buys at, lowest someone
            // sells at.
            RateSort::BUY => $rates->sortByDesc(fn (CurrencyRate $rate) => (float) $rate->buy_rate)->values(),
            RateSort::SELL => $rates->sortBy(fn (CurrencyRate $rate) => (float) $rate->sell_rate)->values(),

            // The narrowest margin between the two sides - the organization
            // taking the smallest cut, regardless of direction.
            RateSort::SPREAD => $rates->sortBy(
                fn (CurrencyRate $rate) => (float) $rate->sell_rate - (float) $rate->buy_rate
            )->values(),

            // Freshest first. A rate with no timestamp sorts last rather than
            // first - an unknown reading time is not a recent one.
            RateSort::UPDATED => $rates->sortByDesc(
                fn (CurrencyRate $rate) => $rate->scraped_at?->getTimestamp() ?? 0
            )->values(),

            RateSort::NAME => $rates->sortBy(
                fn (CurrencyRate $rate) => $rate->organization->name
            )->values(),
        };
    }
}
