<?php

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property User $resource */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->resource->name,
            'email' => $this->resource->email,
            'role' => $this->resource->role->name,
            'locale' => $this->resource->locale,
            'avatar_url' => $this->resource->avatar,
            'initials' => $this->resource->initials(),
            'email_verified' => $this->resource->hasVerifiedEmail(),
        ];
    }
}
