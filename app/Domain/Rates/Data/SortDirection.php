<?php

namespace App\Domain\Rates\Data;

enum SortDirection: string
{
    case ASC = 'asc';
    case DESC = 'desc';

    public function isDescending(): bool
    {
        return $this === self::DESC;
    }

    /**
     * The direction a column sorts in when it is first pressed.
     *
     * Every column has one direction that answers the question people are
     * actually asking of it - the highest buy rate, the lowest sell rate, the
     * tightest spread, the newest reading, the nearest branch - and that is
     * what a first press gives. Pressing the same heading again reverses it.
     */
    public static function naturalFor(RateSort $sort, RateIntent $intent): self
    {
        return match ($sort) {
            RateSort::BUY, RateSort::UPDATED => self::DESC,
            RateSort::SELL, RateSort::SPREAD, RateSort::DISTANCE, RateSort::NAME => self::ASC,
            // Selling the currency, the highest buy rate wins; buying it, the
            // lowest sell rate does.
            RateSort::BEST => $intent->prefersHigher() ? self::DESC : self::ASC,
        };
    }

    public static function fromRequest(?string $value, RateSort $sort, RateIntent $intent): self
    {
        return self::tryFrom(strtolower((string) $value)) ?? self::naturalFor($sort, $intent);
    }
}
