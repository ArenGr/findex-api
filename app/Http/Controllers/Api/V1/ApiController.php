<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RateType;
use App\Exceptions\ResourceNotFound;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use Illuminate\Http\Request;

/**
 * Shared input handling for the public API.
 *
 * Both helpers here name things by their public identifier - "USD", "cash" -
 * rather than by primary key. Ids are an implementation detail and would tie a
 * client's integration to our row numbering.
 */
abstract class ApiController extends Controller
{
    protected function currency(string $code): Currency
    {
        $currency = Currency::query()
            ->active()
            ->whereRaw('UPPER(code) = ?', [strtoupper($code)])
            ->first();

        if ($currency === null) {
            throw new ResourceNotFound(
                'CURRENCY_NOT_FOUND',
                "Unknown or inactive currency [{$code}].",
            );
        }

        return $currency;
    }

    protected function rateType(Request $request, string $key = 'type'): RateType
    {
        $value = $request->query($key);

        if ($value === null) {
            return RateType::CASH;
        }

        $type = RateType::tryFromValue((string) $value);

        if ($type === null) {
            throw new ResourceNotFound(
                'RATE_TYPE_NOT_FOUND',
                "Unknown rate type [{$value}]. Expected one of: ".implode(', ', RateType::values()).'.',
            );
        }

        return $type;
    }
}
