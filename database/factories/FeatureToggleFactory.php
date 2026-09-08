<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class FeatureToggleFactory extends Factory
{
    public function definition(): array
    {
        return ['key' => fake()->unique()->slug(2), 'is_enabled' => true];
    }

    public function off(): static
    {
        return $this->state(fn () => ['is_enabled' => false]);
    }
}
