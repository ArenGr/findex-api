<?php

namespace App\Enums;

/**
 * How a rate is transacted.
 *
 * Declaration order is the order a visitor is offered these in: the two
 * everyday types first, then the specialised ones, and the central bank's
 * official reference rate last - it is not a place anyone can exchange money,
 * so it is shown as a single reference line rather than as a peer of the rest.
 */
enum RateType: string
{
    case CASH = 'cash';
    case NON_CASH = 'non_cash';
    case CARD = 'card';
    case TRANSFER = 'transfer';
    case CROSS = 'cross';
    case CENTRAL_BANK = 'central_bank';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function tryFromValue(?string $value): ?self
    {
        return $value === null ? null : self::tryFrom($value);
    }

    /**
     * Types a visitor can act on. Excludes the central bank reference rate.
     *
     * @return array<int, self>
     */
    public static function transactable(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $type) => $type !== self::CENTRAL_BANK,
        ));
    }
}
