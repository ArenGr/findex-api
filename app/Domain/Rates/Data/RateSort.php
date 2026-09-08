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

    public static function fromRequest(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::BEST;
    }
}
