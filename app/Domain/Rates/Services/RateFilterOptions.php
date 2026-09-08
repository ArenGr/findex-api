<?php

namespace App\Domain\Rates\Services;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Organization;
use App\Support\RateCache;
use Illuminate\Support\Collection;

/**
 * What the board can be narrowed by, built from what actually exists.
 *
 * Every list here is derived from real rows rather than from a hard-coded set.
 * Offering a filter with nothing behind it is a dead end, and the coverage is
 * genuinely uneven - KZT has cash rates only, and some rate types come from
 * one or two organizations.
 *
 * Served as its own endpoint rather than folded into the board: these change
 * daily at most, they are the same for every visitor regardless of filters,
 * and a mobile app building the same controls needs exactly this and nothing
 * else.
 */
class RateFilterOptions
{
    /**
     * Backstop only. RateCache::invalidate() - fired from the model hooks on
     * CurrencyRate, Organization, Currency and Branch - is the real
     * invalidation path; this just bounds the worst case if a write path is
     * ever missed.
     */
    private const TTL_MINUTES = 360;

    public function __construct(private readonly RateQuery $rates) {}

    /** @return array<string, mixed> */
    public function forCurrency(?Currency $currency): array
    {
        return [
            'currencies' => $this->currencies(),
            'rate_types' => $currency === null
                ? []
                : $this->rates->availableTypes($currency)->map(fn ($type) => $type->value)->values()->all(),
            'organization_types' => $this->organizationTypes(),
            'organizations' => $this->organizations(),
            'cities' => $this->cities(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function currencies(): array
    {
        return RateCache::remember(
            'rates.filters.currencies',
            now()->addMinutes(self::TTL_MINUTES),
            fn () => Currency::query()->active()->inDisplayOrder()
                ->get(['code', 'name', 'symbol'])
                ->map(fn (Currency $currency) => [
                    'code' => $currency->code,
                    'name' => $currency->name,
                    'symbol' => $currency->symbol,
                ])->all(),
        );
    }

    /**
     * Only bank and exchange organizations ever carry rates, but which of the
     * two actually appear depends on the data.
     *
     * @return array<int, string>
     */
    private function organizationTypes(): array
    {
        return RateCache::remember(
            'rates.filters.organization_types',
            now()->addMinutes(self::TTL_MINUTES),
            fn () => Organization::query()->active()->whereHas('currencyRates')
                ->distinct()->pluck('type')
                ->map(fn ($type) => $type instanceof \BackedEnum ? $type->value : (string) $type)
                ->values()->all(),
        );
    }

    /** @return array<int, array<string, string>> */
    private function organizations(): array
    {
        return RateCache::remember(
            'rates.filters.organizations',
            now()->addMinutes(self::TTL_MINUTES),
            fn () => Organization::query()->active()->whereHas('currencyRates')
                ->orderBy('name')->get(['name', 'slug', 'type'])
                ->map(fn (Organization $organization) => [
                    'slug' => $organization->slug,
                    'name' => $organization->name,
                    'type' => $organization->type->value,
                ])->all(),
        );
    }

    /**
     * Cities any organization actually has a branch in. Empty until branches
     * are entered, and a client showing an empty list should hide the control
     * rather than render a filter with nothing in it.
     *
     * @return array<int, string>
     */
    private function cities(): array
    {
        return RateCache::remember(
            'rates.filters.cities',
            now()->addMinutes(self::TTL_MINUTES),
            fn () => Branch::query()->active()
                ->whereNotNull('city')->where('city', '!=', '')
                ->distinct()->orderBy('city')->pluck('city')->all(),
        );
    }
}
