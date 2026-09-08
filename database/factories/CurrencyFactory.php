<?php

namespace Database\Factories;

use App\Enums\CurrencyCode;
use Illuminate\Database\Eloquent\Factories\Factory;

class CurrencyFactory extends Factory
{
    public function definition(): array
    {
        return [
            /*
             * A code nothing else has taken.
             *
             * faker's unique() only tracks what it generated itself, so a test
             * that creates USD explicitly and then lets a factory invent one
             * can collide - and does, since the tracked set is eleven codes
             * long. Asking the database is the only reliable answer.
             */
            'code' => $this->unusedCode(),
            'name' => fake()->words(2, true),
            'symbol' => fake()->randomElement(['$', '€', '£', null]),
            'sort_order' => fake()->numberBetween(0, 50),
            'is_active' => true,
        ];
    }

    /** @return string */
    private function unusedCode(): string
    {
        $taken = \App\Models\Currency::query()->pluck('code')->all();
        $free = array_values(array_diff(CurrencyCode::values(), $taken));

        // Past the tracked list, fall back to a generated three-letter code -
        // a test needing a twelfth currency does not care which.
        return $free[0] ?? strtoupper(fake()->unique()->lexify('???'));
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
