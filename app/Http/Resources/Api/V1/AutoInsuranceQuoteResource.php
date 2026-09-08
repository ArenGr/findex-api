<?php

namespace App\Http\Resources\Api\V1;

use App\Models\AutoInsuranceQuote;
use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property AutoInsuranceQuote $resource */
class AutoInsuranceQuoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'organization' => [
                'slug' => $this->resource->organization->slug,
                'name' => $this->resource->organization->name,
            ],
            'status' => $this->resource->status,
            'premium_amount' => Decimal::money($this->resource->premium_amount),
            'premium_currency' => $this->resource->premium_currency,
            'policy_term_months' => $this->resource->policy_term_months,
            'coverage_summary' => $this->resource->coverage_summary,
            'is_interested' => $this->resource->interested_at !== null,
        ];
    }
}
