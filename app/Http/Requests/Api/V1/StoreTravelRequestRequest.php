<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Travel\Data\TripPreferences;
use App\Support\ValidationRules;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\Intl\Countries;

class StoreTravelRequestRequest extends FormRequest
{
    public function rules(): array
    {
        $guest = $this->user() === null;

        return [
            'departure_location' => ['required', 'string', 'max:120'],

            'destination_countries' => ['nullable', 'array', 'max:'.TripPreferences::MAX_DESTINATIONS],
            'destination_countries.*' => ['distinct', Rule::in(array_keys(Countries::getNames()))],
            'open_to_suggestions' => ['nullable', 'boolean'],

            'hotel_name' => ['nullable', 'string', 'max:255'],

            'check_in' => ['required', 'date', 'after_or_equal:today'],
            'check_out' => ['required', 'date', 'after:check_in'],
            'date_flexibility' => ['nullable', Rule::in(TripPreferences::DATE_FLEXIBILITY_OPTIONS)],

            'adults' => ['required', 'integer', 'min:1', 'max:'.TripPreferences::MAX_ADULTS],
            'children' => ['nullable', 'integer', 'min:0', 'max:'.TripPreferences::MAX_CHILDREN],
            'child_ages' => ['nullable', 'array', 'max:'.TripPreferences::MAX_CHILDREN],
            'child_ages.*' => ['required', 'integer', 'min:0', 'max:'.TripPreferences::MAX_CHILD_AGE],

            'flight_preference' => ['nullable', Rule::in(TripPreferences::FLIGHT_PREFERENCES)],
            'hotel_preference' => ['nullable', Rule::in(TripPreferences::HOTEL_PREFERENCES)],
            'meal_preference' => ['nullable', Rule::in(TripPreferences::MEAL_PREFERENCES)],
            'priorities' => ['nullable', 'array', 'max:'.TripPreferences::MAX_PRIORITIES],
            'priorities.*' => ['distinct', Rule::in(TripPreferences::PRIORITIES)],
            'insurance' => ['nullable', 'boolean'],

            'budget_band' => ['nullable', Rule::in(array_keys(TripPreferences::BUDGET_BANDS))],
            'budget_min_amd' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'budget_max_amd' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'budget_currency' => ['nullable', Rule::in(TripPreferences::BUDGET_CURRENCIES)],

            'notes' => ['nullable', 'string', 'max:1000'],
            'locale' => ['nullable', 'string', 'size:2'],

            // A guest has no account to notify through, so an address is the
            // only way an answer reaches them.
            'guest_name' => [Rule::requiredIf($guest), 'nullable', 'string', 'min:2', 'max:60'],
            'guest_email' => [Rule::requiredIf($guest), 'nullable', ValidationRules::email(), 'max:255'],

            // Sending somebody's trip to eight agencies is not something to
            // infer from silence.
            'consent' => ['accepted'],

            'company' => ['prohibited'],
        ];
    }

    /**
     * The rules that need more than one field to check.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // Somewhere, or explicitly nowhere in particular. Silence on both
            // is not a request anybody can answer.
            if (($this->input('destination_countries') ?? []) === [] && ! $this->boolean('open_to_suggestions')) {
                $validator->errors()->add(
                    'destination_countries',
                    'Choose at least one destination, or tell us you are open to suggestions.',
                );
            }

            // An age per child. A partner quoting for a family needs to know
            // whether the children are two or fifteen, and a count alone does
            // not say.
            $children = (int) ($this->input('children') ?? 0);
            $ages = $this->input('child_ages') ?? [];

            if (count($ages) !== $children) {
                $validator->errors()->add('child_ages', "Give an age for each of the {$children} children.");
            }

            $min = $this->input('budget_min_amd');
            $max = $this->input('budget_max_amd');

            if ($min !== null && $max !== null && (float) $max < (float) $min) {
                $validator->errors()->add('budget_max_amd', 'The top of the budget cannot be below the bottom.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'consent.accepted' => 'We need your agreement before sending this to agencies.',
            'company.prohibited' => 'This submission could not be accepted.',
        ];
    }
}
