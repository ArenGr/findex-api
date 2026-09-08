<?php

namespace App\Http\Requests\Api\V1;

use App\Models\AutoInsuranceRequest;
use App\Support\ValidationRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAutoInsuranceRequest extends FormRequest
{
    public function rules(): array
    {
        $guest = $this->user() === null;

        return [
            'vehicle_plate' => ['required', 'string', 'max:20'],

            /*
             * Required, and never stored. The insurers price against the
             * owner's record in the Motor Insurers' Bureau registry, so this
             * is the lookup key - and once a premium comes back nothing reads
             * it again. See App\Domain\Insurance\Data\QuoteIdentity.
             */
            'owner_id_number' => ['required', 'string', 'max:20'],

            'contract_term_months' => ['required', 'integer', Rule::in(AutoInsuranceRequest::CONTRACT_TERMS)],

            'guest_name' => [Rule::requiredIf($guest), 'nullable', 'string', 'min:2', 'max:60'],
            'guest_email' => [Rule::requiredIf($guest), 'nullable', ValidationRules::email(), 'max:255'],

            /*
             * One insurer's calculator will not price anything without these,
             * and a bank account number is far more than a price comparison
             * has any business asking for. Required because without them there
             * is nothing to quote at all - and, like the ID number, none of it
             * is stored.
             */
            'market_phone' => ['required', 'string', 'max:30'],
            'market_email' => ['required', ValidationRules::email(), 'max:255'],
            'market_bank_account' => ['required', 'digits_between:12,16'],

            'consent' => ['accepted'],
            'company' => ['prohibited'],
            'locale' => ['nullable', 'string', 'size:2'],
        ];
    }

    public function messages(): array
    {
        return [
            'consent.accepted' => 'We need your agreement before asking insurers to price this.',
            'company.prohibited' => 'This submission could not be accepted.',
        ];
    }
}
