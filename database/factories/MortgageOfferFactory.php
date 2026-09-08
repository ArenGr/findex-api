<?php

namespace Database\Factories;

use App\Enums\MortgageRateType;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

class MortgageOfferFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'currency' => 'AMD',
            'rate_type' => MortgageRateType::FIXED,
            'category' => 'secondary_market',
            'interest_rate_min' => 12.0,
            'interest_rate_max' => 14.0,
            'apr_min' => null,
            'apr_max' => null,
            'term_min_months' => 12,
            'term_max_months' => 300,
            'min_down_payment_percent' => 20,
            'min_amount' => 1_000_000,
            'max_amount' => 200_000_000,
            'source_url' => 'https://example.am/mortgages',
            'source_tier' => 'official_page',
            'promo_ends_at' => null,
            'scraped_at' => now(),
        ];
    }

    public function withApr(float $min, ?float $max = null): static
    {
        return $this->state(fn () => ['apr_min' => $min, 'apr_max' => $max ?? $min]);
    }

    public function nominal(float $min, ?float $max = null): static
    {
        return $this->state(fn () => [
            'interest_rate_min' => $min,
            'interest_rate_max' => $max ?? $min,
            'apr_min' => null,
            'apr_max' => null,
        ]);
    }

    public function floating(): static
    {
        return $this->state(fn () => ['rate_type' => MortgageRateType::FLOATING_3Y]);
    }

    public function category(string $category): static
    {
        return $this->state(fn () => ['category' => $category]);
    }

    public function currency(string $currency): static
    {
        return $this->state(fn () => ['currency' => $currency]);
    }
}
