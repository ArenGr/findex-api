<?php

namespace App\Http\Requests\Api\V1;

use App\Models\QuoteResponse;
use App\Models\QuoteSuggestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitTravelOfferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reply_text' => ['nullable', 'string', 'max:2000'],

            'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_whatsapp' => ['nullable', 'string', 'max:30'],
            'contact_telegram' => ['nullable', 'string', 'max:50'],
            'contact_instagram' => ['nullable', 'string', 'max:50'],

            /*
             * An agency putting a deadline on its price has to put it in the
             * future - a quote that expired before it was sent is not a quote.
             * Optional, because not everyone works to a deadline.
             */
            'valid_until' => ['nullable', 'date', 'after:now'],

            'suggestions' => ['required', 'array', 'min:1', 'max:'.QuoteResponse::MAX_SUGGESTIONS],

            // Present when revising an option, absent when adding one.
            // Ownership is checked when persisting - a rule cannot see which
            // response is being edited.
            'suggestions.*.id' => ['nullable', 'integer'],

            'suggestions.*.price_amount' => ['required', 'numeric', 'gt:0', 'max:99999999.99'],
            'suggestions.*.price_currency' => ['required', Rule::in(QuoteResponse::CURRENCIES)],
            'suggestions.*.offered_hotel_name' => ['nullable', 'string', 'max:255'],
            'suggestions.*.hotel_stars' => [
                'nullable', 'integer',
                'min:'.QuoteSuggestion::MIN_HOTEL_STARS,
                'max:'.QuoteSuggestion::MAX_HOTEL_STARS,
            ],
            'suggestions.*.flight_included' => ['nullable', 'boolean'],
            'suggestions.*.flight_type' => ['nullable', Rule::in(QuoteSuggestion::FLIGHT_TYPES)],
            'suggestions.*.flight_details' => ['nullable', 'string', 'max:2000'],
            'suggestions.*.meal_plan' => ['nullable', Rule::in(QuoteSuggestion::MEAL_PLANS)],
            'suggestions.*.transfer_included' => ['nullable', 'boolean'],
            'suggestions.*.insurance_included' => ['nullable', 'boolean'],
            'suggestions.*.inclusions' => ['nullable', 'string', 'max:2000'],
            'suggestions.*.promo_code' => ['nullable', 'string', 'max:50'],
            'suggestions.*.promo_note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'suggestions.required' => 'Add at least one option, or decline the request.',
            'suggestions.*.price_amount.gt' => 'A price is needed for each option.',
        ];
    }
}
