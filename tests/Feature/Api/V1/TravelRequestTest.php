<?php

namespace Tests\Feature\Api\V1;

use App\Enums\OrganizationType;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\TourismDestination;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TravelRequestTest extends TestCase
{
    use RefreshDatabase;

    /** A reachable agency serving the given countries. */
    private function agency(array $countries = ['AE'], array $state = []): Organization
    {
        $organization = Organization::factory()->type(OrganizationType::TOURISM)->create(
            $state + ['telegram_chat_id' => '12345']
        );

        foreach ($countries as $country) {
            TourismDestination::factory()->create([
                'organization_id' => $organization->id,
                'country_code' => $country,
            ]);
        }

        return $organization;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'departure_location' => 'Yerevan',
            'destination_countries' => ['AE'],
            'check_in' => now()->addMonth()->toDateString(),
            'check_out' => now()->addMonth()->addDays(7)->toDateString(),
            'adults' => 2,
            'children' => 0,
            'guest_name' => 'Aram',
            'guest_email' => 'aram@example.com',
            'consent' => true,
        ], $overrides);
    }

    public function test_a_guest_can_file_a_request(): void
    {
        $this->agency();

        $response = $this->postJson('/api/v1/travel/requests', $this->payload())->assertCreated();

        $response->assertJsonPath('meta.partners_contacted', 1)
            ->assertJsonPath('meta.duplicate', false)
            ->assertJsonPath('data.destinations', ['AE'])
            ->assertJsonPath('data.nights', 7)
            ->assertJsonPath('data.party_size', 2)
            ->assertJsonPath('data.is_open', true);

        $this->assertDatabaseHas('quote_requests', ['guest_email' => 'aram@example.com']);
    }

    /**
     * The token is how a guest proves the request is theirs. It is returned
     * once, on their own submission, and never appears in a payload again.
     */
    public function test_the_access_token_is_issued_once_and_never_in_the_body(): void
    {
        $this->agency();

        $response = $this->postJson('/api/v1/travel/requests', $this->payload())->assertCreated();

        $token = $response->json('meta.access_token');
        $this->assertNotEmpty($token);
        $this->assertArrayNotHasKey('access_token', $response->json('data'));

        $id = $response->json('data.id');
        $this->getJson("/api/v1/travel/requests/{$id}?token={$token}")
            ->assertOk()
            ->assertJsonMissingPath('data.access_token')
            ->assertJsonMissingPath('meta.access_token');
    }

    /**
     * Taking somebody's details and then telling them nobody covers their
     * destination is worse than telling them first.
     */
    public function test_a_destination_nobody_serves_is_refused_before_anything_is_stored(): void
    {
        $this->agency(['AE']);

        $this->postJson('/api/v1/travel/requests', $this->payload(['destination_countries' => ['JP']]))
            ->assertStatus(422)
            ->assertJsonPath('code', 'NO_PARTNERS_FOR_DESTINATION');

        $this->assertSame(0, QuoteRequest::count());
    }

    /** An agency with no way to receive anything is not a partner. */
    public function test_an_unreachable_agency_does_not_count(): void
    {
        $organization = Organization::factory()->type(OrganizationType::TOURISM)
            ->create(['telegram_chat_id' => null]);
        TourismDestination::factory()->create([
            'organization_id' => $organization->id, 'country_code' => 'AE',
        ]);

        $this->postJson('/api/v1/travel/requests', $this->payload())
            ->assertStatus(422)
            ->assertJsonPath('code', 'NO_PARTNERS_FOR_DESTINATION');
    }

    /** Reachable through the dashboard counts, even with no Telegram link. */
    public function test_an_agency_with_a_staff_account_is_reachable(): void
    {
        $organization = Organization::factory()->type(OrganizationType::TOURISM)
            ->create(['telegram_chat_id' => null]);
        User::factory()->create(['organization_id' => $organization->id]);
        TourismDestination::factory()->create([
            'organization_id' => $organization->id, 'country_code' => 'AE',
        ]);

        $this->postJson('/api/v1/travel/requests', $this->payload())
            ->assertCreated()
            ->assertJsonPath('meta.partners_contacted', 1);
    }

    public function test_a_paused_destination_is_not_matched(): void
    {
        $organization = Organization::factory()->type(OrganizationType::TOURISM)
            ->create(['telegram_chat_id' => '1']);
        TourismDestination::factory()->create([
            'organization_id' => $organization->id, 'country_code' => 'AE', 'is_paused' => true,
        ]);

        $this->postJson('/api/v1/travel/requests', $this->payload())
            ->assertStatus(422)
            ->assertJsonPath('code', 'NO_PARTNERS_FOR_DESTINATION');
    }

    /**
     * An agency asking for parties of four and up has said they do not want
     * to read about a couple.
     */
    public function test_an_agencys_lead_floor_is_honoured(): void
    {
        $this->agency(['AE'], ['min_lead_party_size' => 4]);

        $this->postJson('/api/v1/travel/requests', $this->payload(['adults' => 2]))
            ->assertStatus(422);

        $this->agency(['AE'], ['min_lead_party_size' => 2]);

        $this->postJson('/api/v1/travel/requests', $this->payload(['adults' => 2]))
            ->assertCreated();
    }

    /** Several destinations match an agency serving any of them, not all. */
    public function test_several_destinations_match_an_agency_serving_any_one(): void
    {
        $this->agency(['GE']);

        $this->postJson('/api/v1/travel/requests', $this->payload(['destination_countries' => ['JP', 'GE']]))
            ->assertCreated()
            ->assertJsonPath('data.destinations', ['JP', 'GE']);
    }

    /** "Surprise me" - every agency serving anywhere is a candidate. */
    public function test_open_to_suggestions_needs_no_destination(): void
    {
        $this->agency(['TH']);

        $this->postJson('/api/v1/travel/requests', $this->payload([
            'destination_countries' => [],
            'open_to_suggestions' => true,
        ]))->assertCreated()->assertJsonPath('data.open_to_suggestions', true);
    }

    public function test_a_request_with_neither_a_destination_nor_openness_is_rejected(): void
    {
        $this->agency();

        $this->postJson('/api/v1/travel/requests', $this->payload(['destination_countries' => []]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('destination_countries');
    }

    /**
     * A partner quoting for a family needs to know whether the children are
     * two or fifteen; a count alone does not say.
     */
    public function test_every_child_needs_an_age(): void
    {
        $this->agency();

        $this->postJson('/api/v1/travel/requests', $this->payload(['children' => 2, 'child_ages' => [7]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('child_ages');

        $this->postJson('/api/v1/travel/requests', $this->payload(['children' => 2, 'child_ages' => [7, 11]]))
            ->assertCreated()
            ->assertJsonPath('data.child_ages', [7, 11])
            ->assertJsonPath('data.party_size', 4);
    }

    public function test_a_budget_band_becomes_a_range(): void
    {
        $this->agency();

        $this->postJson('/api/v1/travel/requests', $this->payload(['budget_band' => '600k_1m']))
            ->assertCreated()
            ->assertJsonPath('data.budget.min_amd', '600000.00')
            ->assertJsonPath('data.budget.max_amd', '1000000.00');
    }

    /** The open-ended top band has no ceiling, which is not the same as none. */
    public function test_the_top_band_has_no_ceiling(): void
    {
        $this->agency();

        $this->postJson('/api/v1/travel/requests', $this->payload(['budget_band' => 'over_2m']))
            ->assertCreated()
            ->assertJsonPath('data.budget.min_amd', '2000000.00')
            ->assertJsonPath('data.budget.max_amd', null);
    }

    public function test_sending_a_trip_to_agencies_needs_agreement(): void
    {
        $this->agency();

        $this->postJson('/api/v1/travel/requests', $this->payload(['consent' => false]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('consent');
    }

    public function test_the_dates_must_make_a_trip(): void
    {
        $this->agency();

        $this->postJson('/api/v1/travel/requests', $this->payload([
            'check_in' => now()->addMonth()->toDateString(),
            'check_out' => now()->addMonth()->toDateString(),
        ]))->assertStatus(422)->assertJsonValidationErrors('check_out');

        $this->postJson('/api/v1/travel/requests', $this->payload([
            'check_in' => now()->subWeek()->toDateString(),
        ]))->assertStatus(422)->assertJsonValidationErrors('check_in');
    }

    public function test_the_honeypot_rejects_a_filled_hidden_field(): void
    {
        $this->agency();

        $this->postJson('/api/v1/travel/requests', $this->payload(['company' => 'Acme']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('company');

        $this->assertSame(0, QuoteRequest::count());
    }

    /**
     * Somebody who forgot they already asked should get their existing request
     * back, not a second one fanned out to the same agencies under their name.
     */
    public function test_resubmitting_the_same_trip_returns_the_existing_request(): void
    {
        $this->agency();

        $first = $this->postJson('/api/v1/travel/requests', $this->payload())->assertCreated();

        $second = $this->postJson('/api/v1/travel/requests', $this->payload())
            ->assertOk()
            ->assertJsonPath('meta.duplicate', true);

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, QuoteRequest::count());
    }

    public function test_a_request_is_reachable_with_its_token_and_not_without(): void
    {
        $trip = QuoteRequest::factory()->create();

        $this->getJson("/api/v1/travel/requests/{$trip->id}")->assertNotFound();
        $this->getJson("/api/v1/travel/requests/{$trip->id}?token=wrong")->assertNotFound();
        $this->getJson("/api/v1/travel/requests/{$trip->id}?token={$trip->access_token}")->assertOk();
    }

    public function test_the_owning_account_needs_no_token(): void
    {
        $user = User::factory()->create();
        $trip = QuoteRequest::factory()->create(['user_id' => $user->id, 'guest_email' => null]);

        $this->actingAs($user)->getJson("/api/v1/travel/requests/{$trip->id}")->assertOk();

        $this->actingAs(User::factory()->create())
            ->getJson("/api/v1/travel/requests/{$trip->id}")
            ->assertNotFound();
    }

    public function test_an_expired_request_reports_itself_closed(): void
    {
        $trip = QuoteRequest::factory()->expired()->create();

        $this->getJson("/api/v1/travel/requests/{$trip->id}?token={$trip->access_token}")
            ->assertOk()
            ->assertJsonPath('data.is_open', false);
    }

    public function test_the_options_endpoint_says_which_destinations_are_served(): void
    {
        $this->agency(['AE', 'GE']);

        $response = $this->getJson('/api/v1/travel/options?locale=en')->assertOk();

        $this->assertEqualsCanonicalizing(['AE', 'GE'], $response->json('data.served_destinations'));

        $countries = collect($response->json('data.countries'))->keyBy('code');
        $this->assertTrue($countries['AE']['is_served']);
        $this->assertFalse($countries['JP']['is_served']);
    }
}
