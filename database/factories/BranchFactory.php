<?php

namespace Database\Factories;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

class BranchFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->unique()->streetName().' branch',
            'address' => fake()->streetAddress(),
            'city' => 'Yerevan',
            'latitude' => null,
            'longitude' => null,
            'is_active' => true,
            'opening_hours' => null,
        ];
    }

    public function at(float $latitude, float $longitude): static
    {
        return $this->state(fn () => ['latitude' => $latitude, 'longitude' => $longitude]);
    }

    public function in(string $city): static
    {
        return $this->state(fn () => ['city' => $city]);
    }

    /** Open every day, all day - the simplest "definitely open" fixture. */
    public function alwaysOpen(): static
    {
        return $this->state(fn () => [
            'opening_hours' => array_fill_keys(
                ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'],
                ['00:00', '23:59'],
            ),
        ]);
    }

    /** Hours on file, and shut every day. Not the same as having no hours. */
    public function alwaysClosed(): static
    {
        return $this->state(fn () => [
            'opening_hours' => array_fill_keys(
                ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'],
                null,
            ),
        ]);
    }
}
