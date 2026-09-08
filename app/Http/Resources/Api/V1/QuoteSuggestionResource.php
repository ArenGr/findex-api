<?php

namespace App\Http\Resources\Api\V1;

use App\Models\QuoteSuggestion;
use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property QuoteSuggestion $resource */
class QuoteSuggestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'price_amount' => Decimal::money($this->resource->price_amount),
            'price_currency' => $this->resource->price_currency,
            'offered_hotel_name' => $this->resource->offered_hotel_name,
            'hotel_stars' => $this->resource->hotel_stars,
            'flight_included' => $this->resource->flight_included,
            'flight_type' => $this->resource->flight_type,
            'flight_details' => $this->resource->flight_details,
            'meal_plan' => $this->resource->meal_plan,
            'transfer_included' => $this->resource->transfer_included,
            'insurance_included' => $this->resource->insurance_included,
            'inclusions' => $this->resource->inclusions,
            'promo_code' => $this->resource->promo_code,
            'promo_note' => $this->resource->promo_note,
            'is_selected' => $this->resource->isSelected(),
            'selected_at' => $this->resource->selected_at?->toIso8601String(),
        ];
    }
}
