<?php

namespace Database\Factories;

use App\Models\Currency;
use App\Models\ExchangeQuoteRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

class ExchangeQuoteRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'guest_email' => fake()->safeEmail(),
            'locale' => 'en',
            'currency_id' => Currency::factory(),
            'amount' => 5000,
            'rate_field' => ExchangeQuoteRequest::SELLING_FOREIGN,
            'expires_at' => now()->addHour(),
        ];
    }

    public function buying(): static
    {
        return $this->state(fn () => ['rate_field' => ExchangeQuoteRequest::BUYING_FOREIGN]);
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }
}
