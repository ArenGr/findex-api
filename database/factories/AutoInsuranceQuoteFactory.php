<?php

namespace Database\Factories;

use App\Models\AutoInsuranceQuote;
use App\Models\AutoInsuranceRequest;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

class AutoInsuranceQuoteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'auto_insurance_request_id' => AutoInsuranceRequest::factory(),
            'organization_id' => Organization::factory(),
            'status' => AutoInsuranceQuote::STATUS_QUOTED,
            'premium_amount' => fake()->numberBetween(20000, 60000),
            'premium_currency' => 'AMD',
            'policy_term_months' => 12,
            'responded_at' => now(),
        ];
    }

    public function priced(float $amount): static
    {
        return $this->state(fn () => [
            'status' => AutoInsuranceQuote::STATUS_QUOTED,
            'premium_amount' => $amount,
        ]);
    }

    public function declined(): static
    {
        return $this->state(fn () => [
            'status' => AutoInsuranceQuote::STATUS_DECLINED,
            'premium_amount' => null,
            'premium_currency' => null,
        ]);
    }
}
