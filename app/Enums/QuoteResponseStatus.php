<?php

namespace App\Enums;

enum QuoteResponseStatus: string
{
    /** Sent to the agency; nothing back yet. */
    case PENDING = 'pending';

    /** The agency has quoted. */
    case RESPONDED = 'responded';

    /** The agency looked and said no - which is an answer worth having. */
    case DECLINED = 'declined';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
