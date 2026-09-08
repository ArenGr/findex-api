<?php

namespace Database\Factories;

use App\Enums\RateType;
use App\Models\Currency;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

class CurrencyRateHistoryFactory extends Factory
{
    public function definition(): array
    {
        $buy = fake()->randomFloat(2, 350, 400);

        return [
            'organization_id' => Organization::factory(),
            'currency_id' => Currency::factory(),
            'rate_type' => RateType::CASH,
            'buy_rate' => $buy,
            'sell_rate' => $buy + fake()->randomFloat(2, 1, 8),
            'recorded_at' => now(),
        ];
    }
}
