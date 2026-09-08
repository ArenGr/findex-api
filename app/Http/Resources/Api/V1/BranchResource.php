<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Branch $resource */
class BranchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'organization' => $this->resource->organization->slug,
            'name' => $this->resource->name,
            'address' => $this->resource->address,
            'city' => $this->resource->city,
            'latitude' => $this->resource->latitude,
            'longitude' => $this->resource->longitude,
            // Three states, not two. A branch we have no hours for is not a
            // closed one, and null says so.
            'is_open' => $this->resource->isOpenAt(),
            'hours_today' => $this->resource->hours()->on(now()),
            'hours_weekly' => $this->resource->hours()->weekly(),
            'directions_url' => $this->resource->directionsUrl(),
        ];
    }
}
