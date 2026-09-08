<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\ExchangeResponseStatus;
use App\Models\ExchangeQuoteResponse;
use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One office's offer.
 *
 * The office is a letter until its offer is accepted. That is the whole
 * mechanic: an office bidding against "B" is bidding against the market, and
 * one bidding against a named competitor is bidding against a signboard.
 *
 * @property ExchangeQuoteResponse $resource
 */
class ExchangeOfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $offer = $this->resource;
        $revealed = $offer->status === ExchangeResponseStatus::ACCEPTED;

        return [
            'id' => $offer->id,
            'letter' => $offer->offer_letter,
            'status' => $offer->status->value,

            'posted_rate' => Decimal::rate($offer->posted_rate),
            'offered_rate' => Decimal::rate($offer->offered_rate),
            // How much better than their own board, which is the figure being
            // compared. Null when they did not say what they had posted.
            'improvement' => Decimal::rate($offer->improvement()),

            // What the whole amount comes to at this rate - the number that
            // actually decides it, and one nobody should be doing in their
            // head against a four-decimal rate.
            'total_amd' => $offer->offered_rate === null
                ? null
                : Decimal::money((float) $offer->exchangeQuoteRequest->amount * (float) $offer->offered_rate),

            'reply_text' => $offer->reply_text,
            'responded_at' => $offer->responded_at?->toIso8601String(),

            /*
             * Named only once accepted. Until then an office is a letter, and
             * publishing the name earlier would let a requester shop one
             * office's quote to another.
             */
            'organization' => $revealed ? [
                'slug' => $offer->organization->slug,
                'name' => $offer->organization->name,
            ] : null,

            'is_accepted' => $offer->isAccepted(),
            'accepted_at' => $offer->accepted_at?->toIso8601String(),
            'outcome' => $offer->outcome?->value,
        ];
    }
}
