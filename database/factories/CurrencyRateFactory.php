<?php

namespace Database\Factories;

use App\Enums\RateType;
use App\Models\Currency;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

class CurrencyRateFactory extends Factory
{
    public function definition(): array
    {
        $buy = fake()->randomFloat(2, 350, 400);

        return [
            'organization_id' => Organization::factory(),
            'currency_id' => Currency::factory(),
            'rate_type' => RateType::CASH,
            'buy_rate' => $buy,
            // Always above buy: an organization that sells below what it buys
            // at is not a scenario worth generating.
            'sell_rate' => $buy + fake()->randomFloat(2, 1, 8),
            'scraped_at' => now(),
        ];
    }

    public function quoting(float $buy, float $sell): static
    {
        return $this->state(fn () => ['buy_rate' => $buy, 'sell_rate' => $sell]);
    }

    public function ofType(RateType $type): static
    {
        return $this->state(fn () => ['rate_type' => $type]);
    }
}
