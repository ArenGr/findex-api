<?php

namespace App\Domain\Rates\Data;

/**
 * What the visitor is trying to do, which is what decides the ranking.
 *
 * The old site asked people to reason about which of two institution-side
 * columns to sort by, and which direction was "good". Nobody thinks that way:
 * they think "I have dollars, I want drams". So the question asked is the
 * visitor's, and the mapping to a column is ours.
 *
 * SELL - the visitor is selling foreign currency to the organization, so the
 *        highest buy_rate wins.
 * BUY  - the visitor is buying it, so the lowest sell_rate wins.
 *
 * This lives in the API rather than in the frontend on purpose. It is the
 * single most important product decision on the rate board, and a mobile app
 * or a Telegram bot asking for "the best USD rate" must get the same answer as
 * the website.
 */
enum RateIntent: string
{
    case SELL = 'sell';
    case BUY = 'buy';

    public static function fromRequest(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::SELL;
    }

    /** The column that answers this intent. */
    public function column(): string
    {
        return $this === self::SELL ? 'buy_rate' : 'sell_rate';
    }

    /** Whether a larger number is better for the visitor. */
    public function prefersHigher(): bool
    {
        return $this === self::SELL;
    }
}
