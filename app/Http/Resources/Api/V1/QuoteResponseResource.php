<?php

namespace App\Http\Resources\Api\V1;

use App\Models\QuoteResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One agency's answer, as the traveller sees it.
 *
 * The response token is never here. It is the agency's key to their own
 * reply, and a traveller has no business holding it.
 *
 * Contact details are, though - the whole point of the exercise is that the
 * traveller ends up talking to somebody. They only appear once the agency has
 * actually answered, because until then there is nothing to talk about.
 *
 * @property QuoteResponse $resource
 */
class QuoteResponseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $answered = $this->resource->status === \App\Enums\QuoteResponseStatus::RESPONDED;

        return [
            'id' => $this->resource->id,
            'organization' => [
                'slug' => $this->resource->organization->slug,
                'name' => $this->resource->organization->name,
            ],
            'status' => $this->resource->status->value,
            'responded_at' => $this->resource->responded_at?->toIso8601String(),
            'valid_until' => $this->resource->valid_until?->toIso8601String(),
            'has_expired' => $this->resource->hasExpired(),
            'reply_text' => $answered ? $this->resource->reply_text : null,

            'contact' => $answered ? array_filter([
                'phone' => $this->resource->contact_phone,
                'whatsapp' => $this->resource->contact_whatsapp,
                'telegram' => $this->resource->contact_telegram,
                'instagram' => $this->resource->contact_instagram,
            ]) : [],

            'suggestions' => QuoteSuggestionResource::collection(
                $this->resource->relationLoaded('suggestions') ? $this->resource->suggestions : collect()
            )->resolve(),
        ];
    }
}
