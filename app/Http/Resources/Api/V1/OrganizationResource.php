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
        ];
    }
}
