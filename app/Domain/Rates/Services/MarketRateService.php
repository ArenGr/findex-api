<?php

namespace App\Domain\Rates\Services;

use App\Enums\RateType;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\CurrencyRateHistory;
use App\Support\Decimal;
use Illuminate\Support\Collection;

/**
 * The state of the market right now: who leads each side, and what the middle
 * looks like.
 *
 * Ported from the legacy application, where it was extracted so the public API
 * and the embeddable widgets read the same numbers from the same place. A
 * widget computing "the best USD rate" separately would eventually disagree
 * with the API selling the same figure, and the first anyone would hear of it
 * is a customer asking which one is wrong.
 */
class MarketRateService
{
    public function __construct(private RateQuery $rates) {}

    /**
     * Best from the visitor's side, never the institution's: the highest
     * anyone buys at, the lowest anyone sells at.
     *
     * @return array{highest_buy: ?CurrencyRate, lowest_sell: ?CurrencyRate}
     */
    public function best(Currency $currency, RateType $type): array
    {
        $rates = $this->currentRates($currency, $type);

        return [
            'highest_buy' => $rates->sortByDesc(fn (CurrencyRate $rate) => (float) $rate->buy_rate)->first(),
            'lowest_sell' => $rates->sortBy(fn (CurrencyRate $rate) => (float) $rate->sell_rate)->first(),
        ];
    }

    /**
     * @return array{organizations: int, average_buy: ?string, average_sell: ?string, spread: ?string}
     */
    public function average(Currency $currency, RateType $type): array
    {
        $rates = $this->currentRates($currency, $type);

        if ($rates->isEmpty()) {
            return ['organizations' => 0, 'average_buy' => null, 'average_sell' => null, 'spread' => null];
        }

        $buy = $rates->avg(fn (CurrencyRate $rate) => (float) $rate->buy_rate);
        $sell = $rates->avg(fn (CurrencyRate $rate) => (float) $rate->sell_rate);

        // Strings at the rate scale, like every other rate figure - see
        // App\Support\Decimal.
        return [
            'organizations' => $rates->count(),
            'average_buy' => Decimal::rate($buy),
            'average_sell' => Decimal::rate($sell),
            'spread' => Decimal::rate($sell - $buy),
        ];
    }

    /**
     * The market's daily midpoint over a window, for charting.
     *
     * One point per day rather than per reading: organizations are scraped at
     * different times, so a raw series is a sawtooth of who happened to be
     * read last rather than a picture of the market.
     *
     * @return Collection<int, array{date: string, buy: float, sell: float, organizations: int}>
     */
    public function history(Currency $currency, RateType $type, int $days = 30): Collection
    {
        return CurrencyRateHistory::query()
            ->where('currency_id', $currency->id)
            ->where('rate_type', $type)
            ->where('recorded_at', '>=', now()->subDays($days)->startOfDay())
            ->whereHas('organization', fn ($query) => $query->where('is_active', true))
            ->orderBy('recorded_at')
            ->get()
            ->groupBy(fn (CurrencyRateHistory $row) => $row->recorded_at->toDateString())
            ->map(fn (Collection $rows, string $date) => [
                'date' => $date,
                'buy' => Decimal::rate($rows->avg(fn ($row) => (float) $row->buy_rate)),
                'sell' => Decimal::rate($rows->avg(fn ($row) => (float) $row->sell_rate)),
                'organizations' => $rows->pluck('organization_id')->unique()->count(),
            ])
            ->values();
    }

    /** @return Collection<int, CurrencyRate> */
    private function currentRates(Currency $currency, RateType $type): Collection
    {
        return $this->rates->forCurrency($currency, $type);
    }
}
