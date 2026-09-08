<?php

namespace Database\Factories;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

class ReviewFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'user_id' => null,
            'guest_name' => fake()->firstName(),
            'branch_id' => null,
            'rating' => fake()->numberBetween(1, 5),
            'comment' => fake()->sentence(12),
        ];
    }

    public function rated(int $rating): static
    {
        return $this->state(fn () => ['rating' => $rating]);
    }
}
