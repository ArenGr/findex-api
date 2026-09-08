<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Mortgages\Data\MortgageScenario;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The borrower's scenario.
 *
 * Validated rather than silently coerced, unlike the rate board's display
 * parameters: every figure here changes which offers a person is told they
 * qualify for, and quietly substituting a default for a nonsense term would
 * answer a question they did not ask.
 */
class MortgageComparisonRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // A property price of one dram is not a scenario, and the ceiling
            // is well past any residential mortgage written in Armenia.
            'amount' => ['sometimes', 'numeric', 'min:100000', 'max:10000000000'],
            // One year to forty. Longer than any published term ceiling.
            'term_months' => ['sometimes', 'integer', 'min:12', 'max:480'],
            'down_payment_percent' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'category' => ['sometimes', 'string', 'max:40'],
            // Off only when a caller genuinely wants every variant a bank
            // publishes - a partner integration, say, rather than a person.
            'all_variants' => ['sometimes', 'boolean'],
        ];
    }

    public function scenario(): MortgageScenario
    {
        $standard = MortgageScenario::standard();

        return new MortgageScenario(
            amount: (float) $this->input('amount', $standard->amount),
            termMonths: (int) $this->input('term_months', $standard->termMonths),
            downPaymentPercent: $this->has('down_payment_percent')
                ? ($this->input('down_payment_percent') === null ? null : (float) $this->input('down_payment_percent'))
                : $standard->downPaymentPercent,
            currency: strtoupper((string) $this->input('currency', $standard->currency)),
            category: (string) $this->input('category', $standard->category),
        );
    }

    public function bestPerOrganization(): bool
    {
        return ! $this->boolean('all_variants');
    }
}
