<?php

namespace App\Domain\Organizations\Services;

use App\Enums\RateType;
use App\Models\CurrencyRate;
use App\Models\CurrencyRateHistory;
use App\Models\Organization;
use App\Support\Decimal;

class OrganizationRates
{
    /**
     * @return array{groups: array<int, array{rate_type: string, rates: array<int, array<string, mixed>>}>, currencies: int, updated_at: ?string}
     */
    public function build(Organization $organization): array
    {
        $rates = $organization->currencyRates()
            ->with('currency')
            ->whereHas('currency', fn ($query) => $query->where('is_active', true))
            ->get();

        if ($rates->isEmpty()) {
            return ['groups' => [], 'currencies' => 0, 'updated_at' => null];
        }

        $best = $this->marketBest($rates);
        $changed = $this->lastChanged($organization, $rates);

        /*
         * Grouped by transaction type rather than listed flat: cash and card
         * rates for the same currency are different products at different
         * prices, and a single list invites reading one as the other.
         */
        $groups = [];

        foreach (RateType::cases() as $type) {
            $forType = $rates->where('rate_type', $type)
                ->sortBy(fn (CurrencyRate $rate) => $rate->currency->sort_order)
                ->values();

            if ($forType->isEmpty()) {
                continue;
            }

            $groups[] = [
                'rate_type' => $type->value,
                'rates' => $forType->map(function (CurrencyRate $rate) use ($best, $changed) {
                    $key = $rate->currency_id.'-'.$rate->rate_type->value;

                    return [
                        'currency' => [
                            'code' => $rate->currency->code,
                            'name' => $rate->currency->name,
                            'symbol' => $rate->currency->symbol,
                        ],
                        'buy_rate' => Decimal::rate($rate->buy_rate),
                        'sell_rate' => Decimal::rate($rate->sell_rate),
                        'spread' => Decimal::rate((float) $rate->sell_rate - (float) $rate->buy_rate),

                        // The one fact a visitor cannot work out from this
                        // page alone: whether this is the country's best.
                        'is_best_buy' => isset($best[$key]['buy'])
                            && $this->same((float) $rate->buy_rate, $best[$key]['buy']),
                        'is_best_sell' => isset($best[$key]['sell'])
                            && $this->same((float) $rate->sell_rate, $best[$key]['sell']),

                        'scraped_at' => $rate->scraped_at?->toIso8601String(),
                        'changed_at' => $changed[$key] ?? null,
                    ];
                })->all(),
            ];
        }

        return [
            'groups' => $groups,
            'currencies' => $rates->pluck('currency_id')->unique()->count(),
            'updated_at' => $rates->max('scraped_at')?->toIso8601String(),
        ];
    }

    /**
     * The best rate in the market for each currency and type this
     * organization quotes - highest anyone buys at, lowest anyone sells at.
     *
     * One query for all of them rather than one per rate.
     *
     * @param  \Illuminate\Support\Collection<int, CurrencyRate>  $rates
     * @return array<string, array{buy: float, sell: float}>
     */
    private function marketBest($rates): array
    {
        return CurrencyRate::query()
            ->whereIn('currency_id', $rates->pluck('currency_id')->unique())
            ->whereIn('rate_type', $rates->pluck('rate_type')->unique()->map(fn ($type) => $type->value))
            ->fromActiveOrganizations()
            ->selectRaw('currency_id, rate_type, MAX(buy_rate) as best_buy, MIN(sell_rate) as best_sell')
            ->groupBy('currency_id', 'rate_type')
            ->get()
            ->mapWithKeys(fn ($row) => [
                $row->currency_id.'-'.(is_string($row->rate_type) ? $row->rate_type : $row->rate_type->value) => [
                    'buy' => (float) $row->best_buy,
                    'sell' => (float) $row->best_sell,
                ],
            ])
            ->all();
    }

    /**
     * When each of this organization's rates last moved.
     *
     * Null for a rate with no history: it has not been seen to change since we
     * started recording, which is not the same as never having changed.
     *
     * @param  \Illuminate\Support\Collection<int, CurrencyRate>  $rates
     * @return array<string, string>
     */
    private function lastChanged(Organization $organization, $rates): array
    {
        return CurrencyRateHistory::query()
            ->where('organization_id', $organization->id)
            ->whereIn('currency_id', $rates->pluck('currency_id')->unique())
            ->groupBy('currency_id', 'rate_type')
            ->selectRaw('currency_id, rate_type, MAX(recorded_at) as last_changed')
            ->get()
            ->mapWithKeys(fn ($row) => [
                $row->currency_id.'-'.(is_string($row->rate_type) ? $row->rate_type : $row->rate_type->value) => $row->last_changed,
            ])
            ->all();
    }

    /**
     * Rates are decimals stored at four places; comparing the floats directly
     * would make 362.0 and 362.00000000001 different numbers.
     */
    private function same(float $a, float $b): bool
    {
        return abs($a - $b) < 0.00005;
    }
}
