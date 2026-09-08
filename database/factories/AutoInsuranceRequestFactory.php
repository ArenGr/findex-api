<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class AutoInsuranceRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'guest_name' => fake()->firstName(),
            'guest_email' => fake()->safeEmail(),
            'locale' => 'en',
            'vehicle_plate' => strtoupper(fake()->bothify('##??###')),
            'owner_type' => 'individual',
            'contract_term_months' => 12,
        ];
    }
}
