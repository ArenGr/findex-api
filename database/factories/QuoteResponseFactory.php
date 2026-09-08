<?php

namespace Database\Factories;

use App\Enums\QuoteResponseStatus;
use App\Models\Organization;
use App\Models\QuoteRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

class QuoteResponseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'quote_request_id' => QuoteRequest::factory(),
            'organization_id' => Organization::factory(),
            'status' => QuoteResponseStatus::PENDING,
        ];
    }

    public function answered(): static
    {
        return $this->state(fn () => [
            'status' => QuoteResponseStatus::RESPONDED,
            'responded_at' => now(),
            'contact_phone' => '+37410000000',
        ]);
    }

    public function declined(): static
    {
        return $this->state(fn () => [
            'status' => QuoteResponseStatus::DECLINED,
            'responded_at' => now(),
        ]);
    }

    public function expiring(string $when = '-1 day'): static
    {
        return $this->state(fn () => ['valid_until' => now()->modify($when)]);
    }
}
