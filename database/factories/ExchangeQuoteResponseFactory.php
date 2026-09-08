<?php

namespace Database\Factories;

use App\Enums\ExchangeResponseStatus;
use App\Models\ExchangeQuoteRequest;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

class ExchangeQuoteResponseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'exchange_quote_request_id' => ExchangeQuoteRequest::factory(),
            'organization_id' => Organization::factory(),
            'status' => ExchangeResponseStatus::PENDING,
            'offer_letter' => 'A',
        ];
    }

    public function quoted(float $offered, ?float $posted = null): static
    {
        return $this->state(fn () => [
            'status' => ExchangeResponseStatus::RESPONDED,
            'offered_rate' => $offered,
            'posted_rate' => $posted,
            'responded_at' => now(),
        ]);
    }
}
