<?php

namespace Database\Factories;

use App\Enums\CurrencyCode;
use Illuminate\Database\Eloquent\Factories\Factory;

class CurrencyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->randomElement(CurrencyCode::values()),
            'name' => fake()->words(2, true),
            'symbol' => fake()->randomElement(['$', '€', '£', null]),
            'sort_order' => fake()->numberBetween(0, 50),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
