<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ExchangeQuoteRequest;
use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property ExchangeQuoteRequest $resource */
class ExchangeRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            // The short code, which is what somebody reads out at a counter.
            'code' => $this->resource->public_code,
            'currency' => $this->resource->currency->code,
            'amount' => Decimal::money($this->resource->amount),
            'rate_field' => $this->resource->rate_field,
            // Said in the requester's terms rather than the office's column
            // name, so a client does not have to know what buy_rate means.
            'direction' => $this->resource->isSelling() ? 'selling' : 'buying',
            'preferred_city' => $this->resource->preferred_city,
            'notes' => $this->resource->notes,
            'expires_at' => $this->resource->expires_at?->toIso8601String(),
            'is_open' => $this->resource->isOpen(),
            'created_at' => $this->resource->created_at?->toIso8601String(),
        ];
    }
}
