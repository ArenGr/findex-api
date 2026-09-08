<?php

namespace Database\Factories;

use App\Enums\QuoteRequestStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

class QuoteRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => null,
            'guest_name' => fake()->firstName(),
            'guest_email' => fake()->safeEmail(),
            'locale' => 'en',
            'departure_location' => 'Yerevan',
            'destination_country' => 'AE',
            'destination_countries' => ['AE'],
            'check_in' => now()->addMonth()->toDateString(),
            'check_out' => now()->addMonth()->addDays(7)->toDateString(),
            'adults' => 2,
            'children' => 0,
            'child_ages' => [],
            'status' => QuoteRequestStatus::SUBMITTED,
            'expires_at' => now()->addDays(14),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subDay()]);
    }

    public function closed(): static
    {
        return $this->state(fn () => ['status' => QuoteRequestStatus::CLOSED]);
    }
}
