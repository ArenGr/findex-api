<?php

namespace App\Domain\Rates\Data;

use App\Enums\RateType;
use App\Models\Currency;

/**
 * Everything the board was asked to narrow itself to, resolved once.
 *
 * The old controller carried these as fourteen loose local variables threaded
 * through five private methods, which is how the cache key and the query came
 * to be assembled in two different places from two different subsets. Here
 * they are one object, and cacheKey() is derived from the same fields the
 * query reads.
 */
final class RateFilters
{
    public function __construct(
        public readonly Currency $currency,
        public readonly RateType $type,
        public readonly RateIntent $intent,
        public readonly RateSort $sort,
        public readonly SortDirection $direction,
        public readonly ?string $organizationType = null,
        public readonly ?string $organizationSlug = null,
        public readonly ?string $city = null,
        public readonly bool $openNow = false,
        public readonly string $search = '',
        public readonly ?float $amount = null,
        public readonly ?float $latitude = null,
        public readonly ?float $longitude = null,
    ) {}

    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /**
     * The key the shared listing is cached under.
     *
     * Deliberately excludes three things:
     *
     *  - the visitor's coordinates, because a distance-ranked result is
     *    specific to wherever one person is standing and sharing it under a
     *    filter-only key would hand their ranking to everyone else;
     *  - the free-text search, because baking a text field into a key
     *    fragments the cache once per phrase anyone types, and the search is
     *    a filter over a couple of dozen rows already in memory;
     *  - the amount, which changes no row and no order, only what is printed.
     */
    public function cacheKey(): string
    {
        return 'rates.board.'.md5(json_encode([
            'v1',
            $this->currency->id,
            $this->type->value,
            $this->organizationType,
            $this->organizationSlug,
            $this->city,
            $this->openNow,
            $this->sort->value,
            $this->direction->value,
        ]));
    }

    /** Whether the visitor narrowed anything, or is looking at the whole market. */
    public function isNarrowed(): bool
    {
        return $this->organizationType !== null
            || $this->organizationSlug !== null
            || $this->city !== null
            || $this->openNow
            || $this->search !== '';
    }
}
