<?php

namespace App\Enums;

enum QuoteRequestStatus: string
{
    case SUBMITTED = 'submitted';
    case CLOSED = 'closed';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
