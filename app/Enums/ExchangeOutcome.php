<?php

namespace App\Enums;

/**
 * What became of an accepted offer, as reported by the office.
 *
 * Worth recording: an office whose accepted offers never complete is one whose
 * quotes are not real, and that is only visible if somebody asks afterwards.
 */
enum ExchangeOutcome: string
{
    case COMPLETED = 'completed';
    case NO_SHOW = 'no_show';
    case EXPIRED = 'expired';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
