<?php

namespace App\Domain\Travel\Services;

use App\Enums\QuoteResponseStatus;
use App\Models\QuoteResponse;
use App\Models\QuoteSuggestion;
use Illuminate\Support\Facades\DB;

/**
 * An agency's offer, written onto a response.
 *
 * One service because there are two ways in - the token link an agency
 * follows from a notification, and the inbox in their dashboard - and an offer
 * sent one way and revised the other cannot be allowed to mean two different
 * things.
 */
class TravelOfferSubmission
{
    /**
     * Replaces whatever the agency had offered before.
     *
     * Options carrying an id are revised in place, ones without are added, and
     * any left out are removed. That last part is what "I have changed my
     * offer" has to mean if an agency is ever to withdraw an option - and it
     * is why this runs in a transaction: a half-applied revision would leave a
     * traveller looking at a mix of the old offer and the new one.
     *
     * @param  array<string, mixed>  $data
     */
    public function submit(QuoteResponse $response, array $data): QuoteResponse
    {
        return DB::transaction(function () use ($response, $data) {
            $response->fill([
                'reply_text' => $data['reply_text'] ?? null,
                'contact_phone' => $data['contact_phone'] ?? null,
                'contact_whatsapp' => $data['contact_whatsapp'] ?? null,
                'contact_telegram' => $data['contact_telegram'] ?? null,
                'contact_instagram' => $data['contact_instagram'] ?? null,
                'valid_until' => $data['valid_until'] ?? null,
                'status' => QuoteResponseStatus::RESPONDED,
                'responded_at' => $response->responded_at ?? now(),
            ])->save();

            $this->persistSuggestions($response, $data['suggestions'] ?? []);

            return $response->load('suggestions');
        });
    }

    /**
     * An agency looking and saying no.
     *
     * Worth recording rather than leaving as silence: a traveller who can see
     * that four agencies read the request and two declined knows the market
     * answered, which "nothing yet" does not tell them.
     */
    public function decline(QuoteResponse $response): QuoteResponse
    {
        $response->update([
            'status' => QuoteResponseStatus::DECLINED,
            'responded_at' => $response->responded_at ?? now(),
        ]);

        // Anything previously offered goes with the decline - an agency that
        // has withdrawn should not leave a price on screen.
        $response->suggestions()->delete();

        return $response;
    }

    /** @param array<int, array<string, mixed>> $suggestions */
    private function persistSuggestions(QuoteResponse $response, array $suggestions): void
    {
        $kept = [];

        foreach ($suggestions as $input) {
            $attributes = [
                'price_amount' => $input['price_amount'],
                'price_currency' => strtoupper($input['price_currency']),
                'offered_hotel_name' => $input['offered_hotel_name'] ?? null,
                'hotel_stars' => $input['hotel_stars'] ?? null,
                'flight_included' => $input['flight_included'] ?? null,
                'flight_type' => $input['flight_type'] ?? null,
                'flight_details' => $input['flight_details'] ?? null,
                'meal_plan' => $input['meal_plan'] ?? null,
                'transfer_included' => $input['transfer_included'] ?? null,
                'insurance_included' => $input['insurance_included'] ?? null,
                'inclusions' => $input['inclusions'] ?? null,
                'promo_code' => $input['promo_code'] ?? null,
                'promo_note' => $input['promo_note'] ?? null,
            ];

            /*
             * An id is only honoured if it belongs to this response. Without
             * that check an agency could revise a competitor's offer by
             * guessing a number, which is the sort of thing that has to be
             * impossible rather than merely unlikely.
             */
            $existing = isset($input['id'])
                ? $response->suggestions()->whereKey($input['id'])->first()
                : null;

            if ($existing !== null) {
                $existing->update($attributes);
                $kept[] = $existing->id;

                continue;
            }

            $kept[] = QuoteSuggestion::create([
                'quote_response_id' => $response->id,
                ...$attributes,
            ])->id;
        }

        // Whatever the agency left out, they withdrew.
        $response->suggestions()->whereKeyNot($kept)->delete();
    }
}
