<?php

namespace App\Domain\Rates\Data;

/**
 * How the board is ordered.
 *
 * Named after the columns a visitor can click, except for BEST - which is not
 * a column but the order the page arrives in, already knowing from the intent
 * which of the two rate columns matters and which way it runs.
 */
enum RateSort: string
{
    case BEST = 'best';
    case BUY = 'buy';
    case SELL = 'sell';
    case SPREAD = 'spread';
    case UPDATED = 'updated';
    case NAME = 'name';

    /**
     * Has no column of its own - it is set by "find nearby" and shown under
     * each organization's name - but it orders the same table, so it lives in
     * the same list. Only offered once coordinates have actually been shared.
     */
    case DISTANCE = 'distance';

    /**
     * Falls back to BEST rather than erroring on an unknown value: a stale
     * bookmark from when location sharing was on should show the normal board,
     * not an error page.
     *
     * DISTANCE is rejected unless coordinates were actually supplied, for the
     * same reason - it cannot be computed without them.
     */
    public static function fromRequest(?string $value, bool $hasLocation = false): self
    {
        $sort = self::tryFrom((string) $value);

        if ($sort === self::DISTANCE && ! $hasLocation) {
            return self::BEST;
        }

        // Sharing a location is itself a statement of intent, so it picks the
        // sort when nothing else was asked for.
        return $sort ?? ($hasLocation ? self::DISTANCE : self::BEST);
    }
}
