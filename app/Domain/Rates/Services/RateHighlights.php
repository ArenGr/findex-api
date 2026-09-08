<?php

namespace App\Domain\Rates\Services;

use App\Domain\Rates\Data\RateIntent;
use App\Enums\RateType;
use App\Models\Currency;
use App\Models\CurrencyRate;
use Illuminate\Support\Collection;

/**
 * The best few rates for the currencies most people are looking for.
 *
 * A teaser, not the board: a handful of organizations for each of the leading
 * currencies, with everything else one click away. The home page asks this
 * question, and so would a mobile app's opening screen or a bot answering
 * "what are the rates today" - which is why it is a domain service and an
 * endpoint rather than something the home page assembles for itself.
 *
 * The old implementation ran one query per currency per rate type - up to
 * eighteen for three currencies - and dropped the results of most of them.
 * This reads the leading currencies once and groups in memory.
 */
class RateHighlights
{
    /**
     * How many currencies are worth carrying.
     *
     * The old home page had learned this the hard way: rendering all eleven
     * active currencies crossed with every rate type meant shipping 53 panels
     * and 165 rows to display five, which was most of why that document ran to
     * roughly 460 KB. The number is kept because the reasoning behind it - a
     * teaser earns a few rows, not a second copy of the rates page - is still
     * right, even though a JSON API would not pay the same price for getting
     * it wrong.
     */
    public const DEFAULT_CURRENCIES = 3;

    /** How many organizations to show per currency and rate type. */
    public const DEFAULT_LIMIT = 5;

    public function __construct(private readonly RateRanking $ranking) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function build(
        RateIntent $intent = RateIntent::BUY,
        int $currencies = self::DEFAULT_CURRENCIES,
        int $limit = self::DEFAULT_LIMIT,
    ): array {
        $leading = Currency::query()->active()->inDisplayOrder()->get();

        // Every rate for every candidate currency, in one query. Grouping in
        // memory costs nothing at this volume and replaces a query per
        // currency per rate type.
        $rates = CurrencyRate::query()
            ->with(['organization', 'currency'])
            ->whereIn('currency_id', $leading->pluck('id'))
            ->fromActiveOrganizations()
            ->get()
            ->groupBy('currency_id');

        $highlights = [];

        foreach ($leading as $currency) {
            // Walked in display order and stopped once enough currencies have
            // actually got rates, rather than taking the first few and finding
            // some of them empty.
            if (count($highlights) >= $currencies) {
                break;
            }

            $byType = $this->groupByType($rates->get($currency->id) ?? collect(), $intent, $limit);

            if ($byType === []) {
                continue;
            }

            $highlights[] = [
                'currency' => [
                    'code' => $currency->code,
                    'name' => $currency->name,
                    'symbol' => $currency->symbol,
                ],
                // Only the types with rows behind them, in the enum's own
                // order rather than whatever the grouping happened to produce.
                'rate_types' => array_keys($byType),
                'rates' => $byType,
            ];
        }

        return $highlights;
    }

    /**
     * @param  Collection<int, CurrencyRate>  $rates
     * @return array<string, Collection<int, CurrencyRate>>
     */
    private function groupByType(Collection $rates, RateIntent $intent, int $limit): array
    {
        $byType = [];

        // The central bank's reference rate is excluded here as it is
        // everywhere else: it is not a counter anyone can walk up to, so it
        // does not belong in a list of places to exchange.
        foreach (RateType::transactable() as $type) {
            $forType = $rates->where('rate_type', $type);

            if ($forType->isEmpty()) {
                continue;
            }

            $ordered = $intent->prefersHigher()
                ? $forType->sortByDesc(fn (CurrencyRate $rate) => (float) $rate->{$intent->column()})
                : $forType->sortBy(fn (CurrencyRate $rate) => (float) $rate->{$intent->column()});

            $ordered = $ordered->values();

            // Ranked across every organization quoting this currency and type,
            // then cut to the teaser's length - so the rank on a visible row
            // means what it means everywhere else on the site.
            $this->ranking->apply($ordered, $intent);

            $byType[$type->value] = $ordered->take($limit)->values();
        }

        return $byType;
    }
}
