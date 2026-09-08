<?php

namespace App\Support;

/**
 * Fixed-scale decimal strings, for every money-shaped number this API
 * publishes.
 *
 * A rate row already returns "367.0000" rather than 367.0, because an exact
 * decimal parsed as a double eventually gets printed as 366.99999. The same
 * reasoning applies to every figure derived from those rates - and there is a
 * second, sharper reason for the derived ones: json_encode drops the fractional
 * part of a whole float, so round(365.0, 4) goes out as `365` while
 * round(361.5588, 4) goes out as `361.5588`. One field, two JSON types,
 * depending on the day's numbers. A typed client cannot model that.
 *
 * So every rate-shaped value in this API is a string at a fixed scale, and
 * only genuine counts are numbers.
 */
class Decimal
{
    /** The scale rates are stored and published at. */
    public const RATE_SCALE = 4;

    /** The scale money amounts are published at. */
    public const MONEY_SCALE = 2;

    public static function rate(float|string|null $value): ?string
    {
        return self::at($value, self::RATE_SCALE);
    }

    public static function money(float|string|null $value): ?string
    {
        return self::at($value, self::MONEY_SCALE);
    }

    public static function at(float|string|null $value, int $scale): ?string
    {
        if ($value === null) {
            return null;
        }

        return number_format((float) $value, $scale, '.', '');
    }
}
