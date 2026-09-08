<?php

namespace App\Enums;

/**
 * The currencies Findex tracks across every organization. A bank may publish
 * more than these; anything outside this list is discarded during parsing.
 *
 * The Russian ruble is stored under the ISO code RUB. The legacy application
 * canonicalised it on the pre-1998 RUR, which meant every bank publishing the
 * ISO spelling - IDBank and AMIO among them - had its ruble row silently
 * dropped until an alias was added. The new schema uses ISO throughout and
 * folds the legacy spelling in at the parser instead (see RateScraper's
 * aliases), so the stored value is never the odd one out.
 */
enum CurrencyCode: string
{
    case USD = 'USD';
    case EUR = 'EUR';
    case GBP = 'GBP';
    case CHF = 'CHF';
    case RUB = 'RUB';
    case GEL = 'GEL';
    case AED = 'AED';
    case CNY = 'CNY';
    case KZT = 'KZT';
    case CAD = 'CAD';
    case AUD = 'AUD';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
