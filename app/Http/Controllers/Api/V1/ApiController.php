<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RateType;
use App\Exceptions\ResourceNotFound;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Shared input handling for the public API.
 *
 * Both helpers name things by their public identifier - "USD", "cash" - rather
 * than by primary key. Ids are an implementation detail and would tie a
 * client's integration to our row numbering.
 *
 * They fail differently on purpose, and the rule is worth stating because it
 * decides the status code for every endpoint here:
 *
 *   404 - a resource that might genuinely not exist. A currency is a row that
 *         can be added or deactivated, and /rates/XYZ is a URL for one, so
 *         asking for an unknown code is asking for something that is not there.
 *
 *   422 - input that could never have been valid. A rate type is a closed set
 *         this API defines; "bogus" was never going to work, is attached to a
 *         named field, and a form can paint the message next to that field.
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
            throw ValidationException::withMessages([
                $key => "Unknown rate type [{$value}]. Expected one of: ".implode(', ', RateType::values()).'.',
            ]);
        }

        return $type;
    }
}
