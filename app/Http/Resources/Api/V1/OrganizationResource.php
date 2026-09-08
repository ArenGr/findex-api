<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Organization $resource */
class OrganizationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            // Slug first: it is the identifier a client should store and the
            // one every URL is built from. The numeric id is deliberately not
            // published - it is our row numbering, and an integration keyed on
            // it could not survive a re-import.
            'slug' => $this->resource->slug,
            'name' => $this->resource->name,
            'type' => $this->resource->type->value,
            'website' => $this->resource->website,
            'logo_url' => $this->resource->logo ? url($this->resource->logo) : null,
            'country_code' => $this->resource->country_code,

            // All three translations, so one cached response serves every
            // locale and the client picks. See Organization::descriptions().
            'descriptions' => $this->resource->descriptions(),

            /*
             * Present as a pair or not at all, decided by whether the query
             * asked for the aggregates - a caller that does not need rating
             * stats should not pay for them.
             *
             * When they are present, `rating` is null for an organization
             * nobody has reviewed rather than absent. An optional key that
             * disappears on some rows and not others is the same problem as a
             * field that changes JSON type: a typed client cannot model it,
             * and "no rating yet" is a fact worth stating.
             *
             * A plain number here, not a fixed-scale string like the rates.
             * json_encode drops the fraction from a whole float, so this does
             * go out as `4` one day and `4.33` the next - but a rating is a
             * statistic rather than an exact decimal, nothing is computed from
             * it downstream, and every JSON decoder widens an integer into a
             * float. The string treatment exists for money, where rounding
             * error reaches a customer; it would only make a rating harder to
             * draw a row of stars from. See App\Support\Decimal.
             */
            ...($this->resource->reviews_count === null ? [] : [
                'rating' => $this->resource->reviews_avg_rating === null
                    ? null
                    : round((float) $this->resource->reviews_avg_rating, 2),
                'reviews_count' => (int) $this->resource->reviews_count,
            ]),

            // Whether this organization publishes currency rates at all -
            // saves a client guessing from the type which sections to render.
            'has_rates' => $this->resource->hasRates(),
        ];
    }
}
