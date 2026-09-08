<?php

namespace Tests\Feature\Api\V1;

use App\Enums\OrganizationType;
use App\Enums\QuoteRequestStatus;
use App\Jobs\SendTravelRequestToPartners;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\QuoteResponse;
use App\Models\QuoteSuggestion;
use App\Models\TourismDestination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TravelPartnerResponseTest extends TestCase
{
    use RefreshDatabase;

    private function agency(string $slug = 'agency', array $countries = ['AE']): Organization
    {
        $organization = Organization::factory()->type(OrganizationType::TOURISM)
            ->create(['slug' => $slug, 'name' => ucfirst($slug), 'telegram_chat_id' => '1']);

        foreach ($countries as $country) {
            TourismDestination::factory()->create([
                'organization_id' => $organization->id, 'country_code' => $country,
            ]);
        }

        return $organization;
    }

    private function offerPayload(array $overrides = []): array
    {
        return array_merge([
            'reply_text' => 'Two options, both with flights.',
            'contact_phone' => '+37410123456',
            'suggestions' => [[
                'price_amount' => 850000,
                'price_currency' => 'AMD',
                'offered_hotel_name' => 'Palm Beach',
                'hotel_stars' => 4,
                'flight_included' => true,
                'meal_plan' => 'breakfast',
            ]],
        ], $overrides);
    }

    // --- the fan-out -------------------------------------------------------

    public function test_filing_a_request_queues_the_fan_out(): void
    {
        Queue::fake();
        $this->agency();

        $this->postJson('/api/v1/travel/requests', [
            'departure_location' => 'Yerevan',
            'destination_countries' => ['AE'],
            'check_in' => now()->addMonth()->toDateString(),
            'check_out' => now()->addMonth()->addDays(7)->toDateString(),
            'adults' => 2,
            'guest_name' => 'Aram',
            'guest_email' => 'aram@example.com',
            'consent' => true,
        ])->assertCreated();

        Queue::assertPushed(SendTravelRequestToPartners::class);
    }

    public function test_the_fan_out_creates_one_answerable_response_per_agency(): void
    {
        $this->agency('one');
        $this->agency('two');

        $trip = QuoteRequest::factory()->create();
        (new SendTravelRequestToPartners($trip))->handle(
            app(\App\Domain\Travel\Services\TravelPartnerMatching::class),
            app(\App\Domain\Travel\Notifications\PartnerNotifier::class),
        );

        $this->assertSame(2, QuoteResponse::count());
        // Every response can be answered, whether or not anything was
        // delivered - the link exists independently of the notification.
        foreach (QuoteResponse::all() as $response) {
            $this->assertNotEmpty($response->response_token);
            $this->getJson("/api/v1/travel/respond/{$response->response_token}")->assertOk();
        }
    }

    /** A retry must reuse the response, not open a second conversation. */
    public function test_running_the_fan_out_twice_does_not_duplicate_a_response(): void
    {
        $this->agency();
        $trip = QuoteRequest::factory()->create();

        $job = new SendTravelRequestToPartners($trip);
        $matching = app(\App\Domain\Travel\Services\TravelPartnerMatching::class);
        $notifier = app(\App\Domain\Travel\Notifications\PartnerNotifier::class);

        $job->handle($matching, $notifier);
        $job->handle($matching, $notifier);

        $this->assertSame(1, QuoteResponse::count());
    }

    // --- the agency's view -------------------------------------------------

    /**
     * An agency decides on the trip, not on who is asking. Handing over a name
     * before they have offered anything would make this a lead-selling
     * business rather than a comparison one.
     */
    public function test_the_agency_sees_the_trip_but_not_the_traveller(): void
    {
        $trip = QuoteRequest::factory()->create([
            'guest_name' => 'Aram', 'guest_email' => 'aram@example.com',
        ]);
        $response = QuoteResponse::factory()->create([
            'quote_request_id' => $trip->id,
            'organization_id' => $this->agency()->id,
        ]);

        $body = $this->getJson("/api/v1/travel/respond/{$response->response_token}")
            ->assertOk()->json();

        $this->assertSame(['AE'], $body['data']['trip']['destinations']);
        $this->assertArrayNotHasKey('requester_name', $body['data']['trip']);

        $encoded = json_encode($body);
        $this->assertStringNotContainsString('aram@example.com', $encoded);
        $this->assertStringNotContainsString('Aram', $encoded);
    }

    public function test_opening_the_link_records_that_it_was_seen(): void
    {
        $response = QuoteResponse::factory()->create();

        $this->assertNull($response->viewed_at);
        $this->getJson("/api/v1/travel/respond/{$response->response_token}")->assertOk();
        $this->assertNotNull($response->fresh()->viewed_at);
    }

    public function test_an_unknown_token_is_not_a_link(): void
    {
        $this->getJson('/api/v1/travel/respond/nonsense')
            ->assertNotFound()
            ->assertJsonPath('code', 'RESPONSE_NOT_FOUND');
    }

    // --- quoting -----------------------------------------------------------

    public function test_an_agency_can_quote(): void
    {
        $response = QuoteResponse::factory()->create();

        $this->postJson("/api/v1/travel/respond/{$response->response_token}", $this->offerPayload())
            ->assertOk()
            ->assertJsonPath('data.status', 'responded')
            ->assertJsonPath('data.suggestions.0.price_amount', '850000.00')
            ->assertJsonPath('data.suggestions.0.offered_hotel_name', 'Palm Beach');

        $this->assertNotNull($response->fresh()->responded_at);
    }

    /**
     * Revising means replacing: options with an id are updated, new ones are
     * added, and any left out are withdrawn.
     */
    public function test_revising_an_offer_updates_adds_and_withdraws(): void
    {
        $response = QuoteResponse::factory()->answered()->create();
        $keep = QuoteSuggestion::factory()->priced(900000)->create(['quote_response_id' => $response->id]);
        QuoteSuggestion::factory()->priced(700000)->create(['quote_response_id' => $response->id]);

        $this->postJson("/api/v1/travel/respond/{$response->response_token}", $this->offerPayload([
            'suggestions' => [
                ['id' => $keep->id, 'price_amount' => 880000, 'price_currency' => 'AMD'],
                ['price_amount' => 1200000, 'price_currency' => 'AMD'],
            ],
        ]))->assertOk();

        $remaining = $response->fresh()->suggestions;

        $this->assertCount(2, $remaining);
        $this->assertSame('880000.00', $remaining->firstWhere('id', $keep->id)->price_amount);
        // The one left out was withdrawn.
        $this->assertSame(2, QuoteSuggestion::count());
    }

    /**
     * Without this an agency could revise a competitor's offer by guessing a
     * number - the sort of thing that has to be impossible, not unlikely.
     */
    public function test_an_agency_cannot_revise_another_agencys_option(): void
    {
        $mine = QuoteResponse::factory()->create();
        $theirs = QuoteSuggestion::factory()->priced(500000)->create();

        $this->postJson("/api/v1/travel/respond/{$mine->response_token}", $this->offerPayload([
            'suggestions' => [['id' => $theirs->id, 'price_amount' => 1, 'price_currency' => 'AMD']],
        ]))->assertOk();

        // Theirs is untouched, and mine got a new option rather than stealing.
        $this->assertSame('500000.00', $theirs->fresh()->price_amount);
        $this->assertSame(1, $mine->fresh()->suggestions()->count());
    }

    public function test_an_offer_needs_a_price(): void
    {
        $response = QuoteResponse::factory()->create();

        $this->postJson("/api/v1/travel/respond/{$response->response_token}", $this->offerPayload([
            'suggestions' => [['price_amount' => 0, 'price_currency' => 'AMD']],
        ]))->assertStatus(422)->assertJsonValidationErrors('suggestions.0.price_amount');
    }

    /** A quote that expired before it was sent is not a quote. */
    public function test_a_deadline_has_to_be_in_the_future(): void
    {
        $response = QuoteResponse::factory()->create();

        $this->postJson("/api/v1/travel/respond/{$response->response_token}", $this->offerPayload([
            'valid_until' => now()->subDay()->toIso8601String(),
        ]))->assertStatus(422)->assertJsonValidationErrors('valid_until');
    }

    public function test_an_agency_may_not_offer_more_options_than_the_cap(): void
    {
        $response = QuoteResponse::factory()->create();

        $this->postJson("/api/v1/travel/respond/{$response->response_token}", $this->offerPayload([
            'suggestions' => array_fill(0, QuoteResponse::MAX_SUGGESTIONS + 1, [
                'price_amount' => 500000, 'price_currency' => 'AMD',
            ]),
        ]))->assertStatus(422)->assertJsonValidationErrors('suggestions');
    }

    /**
     * An agency that spent ten minutes pricing a trip deserves to know it
     * arrived too late, not to think it was received.
     */
    public function test_a_closed_request_takes_no_more_offers(): void
    {
        $trip = QuoteRequest::factory()->create(['status' => QuoteRequestStatus::CLOSED]);
        $response = QuoteResponse::factory()->create(['quote_request_id' => $trip->id]);

        $this->postJson("/api/v1/travel/respond/{$response->response_token}", $this->offerPayload())
            ->assertStatus(409)
            ->assertJsonPath('code', 'REQUEST_CLOSED');
    }

    public function test_an_expired_request_takes_no_more_offers(): void
    {
        $trip = QuoteRequest::factory()->expired()->create();
        $response = QuoteResponse::factory()->create(['quote_request_id' => $trip->id]);

        $this->postJson("/api/v1/travel/respond/{$response->response_token}", $this->offerPayload())
            ->assertStatus(409);
    }

    // --- declining ---------------------------------------------------------

    public function test_an_agency_can_decline_and_its_offer_goes_with_it(): void
    {
        $response = QuoteResponse::factory()->answered()->create();
        QuoteSuggestion::factory()->create(['quote_response_id' => $response->id]);

        $this->postJson("/api/v1/travel/respond/{$response->response_token}/decline")
            ->assertOk()
            ->assertJsonPath('data.status', 'declined');

        $this->assertSame(0, $response->fresh()->suggestions()->count());
    }
}
