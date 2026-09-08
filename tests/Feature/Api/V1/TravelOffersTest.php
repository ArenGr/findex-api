<?php

namespace Tests\Feature\Api\V1;

use App\Enums\QuoteRequestStatus;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\QuoteResponse;
use App\Models\QuoteSuggestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TravelOffersTest extends TestCase
{
    use RefreshDatabase;

    private QuoteRequest $trip;

    protected function setUp(): void
    {
        parent::setUp();

        $this->trip = QuoteRequest::factory()->create();
    }

    private function url(string $suffix = ''): string
    {
        return "/api/v1/travel/requests/{$this->trip->id}{$suffix}?token={$this->trip->access_token}";
    }

    private function offer(string $agency, float $price, array $responseState = []): QuoteSuggestion
    {
        $response = QuoteResponse::factory()->answered()->state($responseState)->create([
            'quote_request_id' => $this->trip->id,
            'organization_id' => Organization::factory()->create(['slug' => $agency, 'name' => ucfirst($agency)]),
        ]);

        return QuoteSuggestion::factory()->priced($price)->create(['quote_response_id' => $response->id]);
    }

    public function test_offers_are_listed_cheapest_first_across_every_agency(): void
    {
        $this->offer('dear', 1_500_000);
        $this->offer('cheap', 700_000);
        $this->offer('middling', 1_000_000);

        $prices = array_column($this->getJson($this->url('/offers'))->assertOk()->json('data'), 'price_amount');

        $this->assertSame(['700000.00', '1000000.00', '1500000.00'], $prices);
    }

    /** The cheapest holiday nobody will honour is not the cheapest holiday. */
    public function test_an_expired_offer_sinks_below_every_live_one(): void
    {
        $this->offer('expired-but-cheap', 400_000, ['valid_until' => now()->subDay()]);
        $this->offer('live', 900_000);

        $data = $this->getJson($this->url('/offers'))->assertOk()->json('data');

        $this->assertSame('live', $data[0]['organization']['slug']);
        $this->assertTrue($data[1]['has_expired']);
    }

    /**
     * A traveller is choosing between holidays, not agencies - one agency's
     * two options are two rows, not a nested list to unpack.
     */
    public function test_every_option_an_agency_offered_is_its_own_row(): void
    {
        $response = QuoteResponse::factory()->answered()->create(['quote_request_id' => $this->trip->id]);
        QuoteSuggestion::factory()->priced(600_000)->create(['quote_response_id' => $response->id]);
        QuoteSuggestion::factory()->priced(900_000)->create(['quote_response_id' => $response->id]);

        $body = $this->getJson($this->url('/offers'))->assertOk();

        $body->assertJsonPath('meta.count', 2)->assertJsonPath('meta.agencies', 1);
    }

    public function test_an_offer_carries_the_way_to_reach_the_agency(): void
    {
        $this->offer('agency', 800_000);

        $this->getJson($this->url('/offers'))
            ->assertOk()
            ->assertJsonPath('data.0.contact.phone', '+37410000000');
    }

    /** An agency that has not answered has nothing to show. */
    public function test_pending_and_declined_agencies_contribute_no_offers(): void
    {
        QuoteResponse::factory()->create(['quote_request_id' => $this->trip->id]);
        QuoteResponse::factory()->declined()->create(['quote_request_id' => $this->trip->id]);

        $this->getJson($this->url('/offers'))->assertOk()->assertJsonPath('meta.count', 0);
    }

    /**
     * "The market answered" and "nothing is happening" are different things,
     * and a traveller staring at two offers deserves to know which it is.
     */
    public function test_the_status_page_reports_what_the_market_did(): void
    {
        $this->offer('answered', 800_000);
        QuoteResponse::factory()->declined()->create(['quote_request_id' => $this->trip->id]);
        QuoteResponse::factory()->create([
            'quote_request_id' => $this->trip->id, 'viewed_at' => now(),
        ]);
        QuoteResponse::factory()->create(['quote_request_id' => $this->trip->id]);

        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('meta.offers_available', true)
            ->assertJsonPath('meta.progress.contacted', 4)
            ->assertJsonPath('meta.progress.answered', 1)
            ->assertJsonPath('meta.progress.declined', 1)
            // Three of the four have seen it: the one that quoted, the one
            // that declined, and the one that opened the link without
            // answering. Only the untouched fourth has not.
            ->assertJsonPath('meta.progress.viewed', 3);
    }

    // --- choosing ----------------------------------------------------------

    public function test_a_traveller_can_choose_an_offer(): void
    {
        $offer = $this->offer('agency', 800_000);

        $this->postJson($this->url("/offers/{$offer->id}/select"))
            ->assertOk()
            ->assertJsonPath('data.is_selected', true);

        $this->assertNotNull($offer->fresh()->selected_at);
    }

    /** Changing your mind moves the mark rather than adding a second. */
    public function test_choosing_again_moves_the_choice(): void
    {
        $first = $this->offer('one', 800_000);
        $second = $this->offer('two', 900_000);

        $this->postJson($this->url("/offers/{$first->id}/select"))->assertOk();
        $this->postJson($this->url("/offers/{$second->id}/select"))->assertOk();

        $this->assertNull($first->fresh()->selected_at);
        $this->assertNotNull($second->fresh()->selected_at);
        $this->assertSame(1, QuoteSuggestion::whereNotNull('selected_at')->count());
    }

    /**
     * A valid token for one trip must not reach an offer on another.
     */
    public function test_an_offer_from_another_trip_cannot_be_chosen(): void
    {
        $elsewhere = QuoteSuggestion::factory()->create();

        $this->postJson($this->url("/offers/{$elsewhere->id}/select"))->assertNotFound();
        $this->assertNull($elsewhere->fresh()->selected_at);
    }

    /** Choosing does not hide the alternatives. */
    public function test_the_others_stay_visible_after_a_choice(): void
    {
        $chosen = $this->offer('chosen', 800_000);
        $this->offer('other', 900_000);

        $this->postJson($this->url("/offers/{$chosen->id}/select"))->assertOk();

        $body = $this->getJson($this->url('/offers'))->assertOk();
        $body->assertJsonPath('meta.count', 2)->assertJsonPath('meta.selected_id', $chosen->id);
    }

    public function test_a_closed_request_cannot_be_chosen_from(): void
    {
        $offer = $this->offer('agency', 800_000);
        $this->trip->update(['status' => QuoteRequestStatus::CLOSED]);

        $this->postJson($this->url("/offers/{$offer->id}/select"))
            ->assertStatus(409)
            ->assertJsonPath('code', 'REQUEST_CLOSED');
    }

    // --- closing -----------------------------------------------------------

    public function test_a_traveller_can_close_their_request(): void
    {
        $this->postJson($this->url('/close'))
            ->assertOk()
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.is_open', false);
    }

    // --- access ------------------------------------------------------------

    public function test_offers_need_the_token_or_the_owning_account(): void
    {
        $this->offer('agency', 800_000);

        $this->getJson("/api/v1/travel/requests/{$this->trip->id}/offers")->assertNotFound();
        $this->getJson("/api/v1/travel/requests/{$this->trip->id}/offers?token=wrong")->assertNotFound();
        $this->getJson($this->url('/offers'))->assertOk();
    }

    public function test_another_account_cannot_read_or_close_a_request(): void
    {
        $owner = User::factory()->create();
        $trip = QuoteRequest::factory()->create(['user_id' => $owner->id, 'guest_email' => null]);

        $this->actingAs(User::factory()->create())
            ->getJson("/api/v1/travel/requests/{$trip->id}/offers")
            ->assertNotFound();

        $this->actingAs(User::factory()->create())
            ->postJson("/api/v1/travel/requests/{$trip->id}/close")
            ->assertNotFound();
    }
}
