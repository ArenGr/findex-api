<?php

namespace App\Http\Requests\Api\V1;

use App\Models\ExchangeQuoteRequest;
use App\Support\ValidationRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExchangeRequestRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'currency_code' => ['required', 'string', 'size:3'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999.99'],
            'rate_field' => ['required', Rule::in(ExchangeQuoteRequest::RATE_FIELDS)],
            'preferred_city' => ['nullable', 'string', 'max:255'],
            'valid_for' => ['nullable', Rule::in(array_keys(config('exchange-quotes.valid_for_minutes')))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'locale' => ['nullable', 'string', 'size:2'],

            /*
             * One field, and only for guests. The office never sees it - it is
             * how the offers page reaches somebody who is not signed in. A
             * name would be asked for and shown to nobody.
             */
            'guest_email' => [
                Rule::requiredIf(fn () => $this->user() === null),
                'nullable', ValidationRules::email(), 'max:255',
            ],

            'company' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return ['company.prohibited' => 'This submission could not be accepted.'];
    }
}
