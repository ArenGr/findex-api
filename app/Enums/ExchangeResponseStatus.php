<?php

namespace App\Enums;

enum ExchangeResponseStatus: string
{
    case PENDING = 'pending';
    case RESPONDED = 'responded';
    case DECLINED = 'declined';
    case ACCEPTED = 'accepted';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
