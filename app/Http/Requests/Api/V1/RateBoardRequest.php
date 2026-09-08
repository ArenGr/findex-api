<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Rates\Data\RateFilters;
use App\Domain\Rates\Data\RateIntent;
use App\Domain\Rates\Data\RateSort;
use App\Domain\Rates\Data\SortDirection;
use App\Enums\OrganizationType;
use App\Enums\RateType;
use App\Models\Currency;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The board's input.
 *
 * Two different standards apply here on purpose. A parameter naming something
 * that must exist - the currency, the rate type - is rejected loudly when it
 * does not, because a client asking for an unknown currency has a bug worth
 * telling them about. A parameter that only changes presentation - the sort,
 * the direction, an amount - is silently ignored when it is unusable, because
 * a stale bookmark from when location sharing was on should show the normal
 * board rather than an error page.
 */
class RateBoardRequest extends FormRequest
{
    /** Ten rows a page - what fits a screen without scrolling past the fold. */
    public const PER_PAGE = 10;

    public function rules(): array
    {
        return [
            'currency' => ['sometimes', 'string', 'size:3'],
            // Deliberately not validated here - ApiController::rateType() is
            // the single place an unknown rate type is rejected, so every
            // endpoint gives the same answer and names the valid values.
            'org_type' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', OrganizationType::values())],
            'organization' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'q' => ['sometimes', 'nullable', 'string', 'max:60'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function filters(Currency $currency, RateType $type): RateFilters
    {
        [$latitude, $longitude] = $this->coordinates();
        $hasLocation = $latitude !== null && $longitude !== null;

        $intent = RateIntent::fromRequest($this->query('intent'));
        $sort = RateSort::fromRequest($this->query('sort'), $hasLocation);

        return new RateFilters(
            currency: $currency,
            type: $type,
            intent: $intent,
            sort: $sort,
            direction: SortDirection::fromRequest($this->query('dir'), $sort, $intent),
            organizationType: $this->filled('org_type') ? (string) $this->query('org_type') : null,
            organizationSlug: $this->filled('organization') ? (string) $this->query('organization') : null,
            city: $this->filled('city') ? (string) $this->query('city') : null,
            openNow: $this->boolean('open'),
            search: mb_substr(trim((string) $this->query('q')), 0, 60),
            amount: $this->amount(),
            latitude: $latitude,
            longitude: $longitude,
        );
    }

    /**
     * Silently dropped when malformed or out of range rather than rejected:
     * the amount only switches on a second view of the same data, so a bad
     * value degrades to the plain rate table instead of erroring. The upper
     * bound matches the exchange-quote form's own cap.
     */
    private function amount(): ?float
    {
        $amount = $this->query('amount');

        if (! is_numeric($amount)) {
            return null;
        }

        $amount = (float) $amount;

        return $amount > 0 && $amount <= 99_999_999.99 ? $amount : null;
    }

    /**
     * Rounded to five decimal places - roughly eleven metres, plenty for
     * "which branch is closest", and short enough to sit in a bookmarkable URL
     * without looking like raw sensor noise.
     *
     * Dropped as a pair rather than individually: half a coordinate is not a
     * location, and silently keeping one would put the visitor on the equator.
     *
     * @return array{0: ?float, 1: ?float}
     */
    private function coordinates(): array
    {
        $latitude = $this->query('lat');
        $longitude = $this->query('lng');

        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            return [null, null];
        }

        $latitude = round((float) $latitude, 5);
        $longitude = round((float) $longitude, 5);

        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            return [null, null];
        }

        return [$latitude, $longitude];
    }
}
