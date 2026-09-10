<?php

namespace App\Enums;

enum UserRole: int
{
    case ADMIN = 1;
    case ORGANIZATION = 2;
    case CUSTOMER = 3;
    case WRITER = 4;

    /** @return array<int, int> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
