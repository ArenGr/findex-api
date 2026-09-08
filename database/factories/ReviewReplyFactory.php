<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Review;
use Illuminate\Database\Eloquent\Factories\Factory;

class ReviewReplyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'review_id' => Review::factory(),
            'organization_id' => Organization::factory(),
            'body' => fake()->sentence(10),
        ];
    }
}
