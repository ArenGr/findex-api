<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A review as the public sees it.
 *
 * The author is a display name and nothing else - no account id, no email, no
 * way to tell a guest from a registered user. Whether someone has an account
 * here is not the reader's business and not the API's to publish.
 *
 * @property Review $resource
 */
class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'author' => $this->resource->authorName(),
            'rating' => $this->resource->rating,
            'comment' => $this->resource->comment,
            'branch' => $this->resource->branch?->name,
            'created_at' => $this->resource->created_at?->toIso8601String(),
            'reply' => $this->resource->relationLoaded('reply') && $this->resource->reply
                ? [
                    'body' => $this->resource->reply->body,
                    'created_at' => $this->resource->reply->created_at?->toIso8601String(),
                ]
                : null,
        ];
    }
}
