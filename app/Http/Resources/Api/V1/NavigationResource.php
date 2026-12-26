<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NavigationResource extends JsonResource
{
    #[\Override]
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'type' => $this->type,
            'label' => $this->label,
            'icon' => $this->icon,
            'url' => $this->url,
            'order' => $this->sort_order,
            'groups' => $this->groups,
        ];
    }
}
