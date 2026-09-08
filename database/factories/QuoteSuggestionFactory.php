<?php

namespace Database\Factories;

use App\Models\QuoteResponse;
use Illuminate\Database\Eloquent\Factories\Factory;

class QuoteSuggestionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'quote_response_id' => QuoteResponse::factory(),
            'price_amount' => fake()->numberBetween(300_000, 2_000_000),
            'price_currency' => 'AMD',
            'offered_hotel_name' => fake()->company().' Resort',
            'hotel_stars' => fake()->numberBetween(3, 5),
            'flight_included' => true,
            'meal_plan' => 'breakfast',
        ];
    }

    public function priced(float $amount, string $currency = 'AMD'): static
    {
        return $this->state(fn () => ['price_amount' => $amount, 'price_currency' => $currency]);
    }
}
