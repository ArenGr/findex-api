<?php

namespace App\Http\Resources\Api\V1;

use App\Models\QuoteRequest;
use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A travel request as its owner sees it.
 *
 * The access token is never in here. It is how somebody proves this request is
 * theirs, so it travels in the link they were sent and in the header they send
 * back - not in a payload that a screenshot or a shared browser tab would
 * carry with it.
 *
 * @property QuoteRequest $resource
 */
class QuoteRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $trip = $this->resource;

        return [
            'id' => $trip->id,
            'status' => $trip->status->value,
            'is_open' => $trip->isOpen(),
            'expires_at' => $trip->expires_at?->toIso8601String(),

            'departure_location' => $trip->departure_location,
            'destinations' => $trip->destinations(),
            'open_to_suggestions' => $trip->open_to_suggestions,
            'hotel_name' => $trip->hotel_name,

            'check_in' => $trip->check_in?->toDateString(),
            'check_out' => $trip->check_out?->toDateString(),
            'nights' => $trip->nights(),
            'date_flexibility' => $trip->date_flexibility,

            'adults' => $trip->adults,
            'children' => $trip->children,
            'child_ages' => $trip->child_ages ?? [],
            'party_size' => $trip->partySize(),

            'preferences' => $trip->preferencesSummary(),

            'budget' => [
                'min_amd' => Decimal::money($trip->budget_min_amd),
                'max_amd' => Decimal::money($trip->budget_max_amd),
                'currency' => $trip->budget_currency,
            ],

            'notes' => $trip->notes,
            'locale' => $trip->locale,
            'created_at' => $trip->created_at?->toIso8601String(),

            // The name the traveller gave, for a page that greets them. Never
            // the address it was sent to.
            'requester_name' => $trip->requesterName(),
        ];
    }
}
