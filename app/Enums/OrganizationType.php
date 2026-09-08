<?php

namespace App\Enums;

enum OrganizationType: string
{
    case BANK = 'bank';
    case EXCHANGE = 'exchange';
    case INSURANCE = 'insurance';
    case TOURISM = 'tourism';
    case OTHER = 'other';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * The types that deal in currency rates - the only ones a rate row can
     * belong to, and the only ones /rates ever lists.
     *
     * @return array<int, self>
     */
    public static function withRates(): array
    {
        return [self::BANK, self::EXCHANGE];
    }
}
