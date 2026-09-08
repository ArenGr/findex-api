<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Insurance\Data\MarketQuoteDetails;
use App\Domain\Insurance\Data\QuoteIdentity;
use App\Domain\Insurance\Services\MarketQuoteSource;
use App\Domain\Insurance\Services\QuoteInputRejected;
use App\Enums\OrganizationType;
use App\Models\AutoInsuranceQuote;
use App\Models\AutoInsuranceRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A source that prices whatever it is told to, without leaving the process. */
class FakeMarketQuoteSource implements MarketQuoteSource
{
    /** @param array<string, string> $premiums */
    public function __construct(
        private array $premiums = [],
        private bool $available = true,
        private ?string $rejection = null,
    ) {}

    public function premiums(AutoInsuranceRequest $request, QuoteIdentity $identity, MarketQuoteDetails $details): array
    {
        if ($this->rejection !== null) {
            throw new QuoteInputRejected($this->rejection);
        }

        return $this->premiums;
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }
}

class AutoInsuranceTest extends TestCase
{
    use RefreshDatabase;

    private function insurer(string $slug): Organization
    {
        return Organization::factory()->type(OrganizationType::INSURANCE)
            ->create(['slug' => $slug, 'name' => ucfirst($slug)]);
    }

    private function pricing(array $premiums = [], bool $available = true, ?string $rejection = null): void
    {
        $this->app->instance(
            MarketQuoteSource::class,
            new FakeMarketQuoteSource($premiums, $available, $rejection),
        );
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'vehicle_plate' => '12ab345',
            'owner_id_number' => 'AN0123456',
            'contract_term_months' => 12,
            'guest_name' => 'Aram',
            'guest_email' => 'aram@example.com',
            'market_phone' => '+37410000000',
            'market_email' => 'aram@example.com',
            'market_bank_account' => '1234567890123',
            'consent' => true,
        ], $overrides);
    }

    public function test_it_prices_every_insurer_and_lists_the_cheapest_first(): void
    {
        $this->insurer('liga');
        $this->insurer('nairi');
        $this->pricing(['liga' => '44000', 'nairi' => '39000']);

        $response = $this->postJson('/api/v1/insurance/auto', $this->payload())->assertCreated();

        $response->assertJsonPath('data.quotes.0.organization.slug', 'nairi')
            ->assertJsonPath('data.quotes.0.premium_amount', '39000.00')
            ->assertJsonPath('data.cheapest', '39000.00');
    }

    /**
     * "Six insurers were asked and one would not price this" is a more honest
     * results page than five rows and no account of where the sixth went.
     */
    public function test_an_insurer_that_would_not_price_is_still_reported(): void
    {
        $this->insurer('quoting');
        $this->insurer('silent');
        $this->pricing(['quoting' => '44000']);

        $response = $this->postJson('/api/v1/insurance/auto', $this->payload())->assertCreated();

        $this->assertCount(1, $response->json('data.quotes'));
        $this->assertSame('silent', $response->json('data.declined.0.organization.slug'));
    }

    /** The ID number and the bank account are inputs, never columns. */
    public function test_nothing_sensitive_is_written_to_the_database(): void
    {
        $this->insurer('liga');
        $this->pricing(['liga' => '44000']);

        $this->postJson('/api/v1/insurance/auto', $this->payload())->assertCreated();

        $row = (array) \Illuminate\Support\Facades\DB::table('auto_insurance_requests')->first();
        $stored = json_encode($row);

        $this->assertStringNotContainsString('AN0123456', $stored);
        $this->assertStringNotContainsString('1234567890123', $stored);
        $this->assertArrayNotHasKey('owner_id_number', $row);
        // The plate is kept - it is what the results page shows back.
        $this->assertSame('12AB345', $row['vehicle_plate']);
    }

    public function test_the_response_never_carries_them_back_either(): void
    {
        $this->insurer('liga');
        $this->pricing(['liga' => '44000']);

        $body = json_encode($this->postJson('/api/v1/insurance/auto', $this->payload())->json());

        $this->assertStringNotContainsString('AN0123456', $body);
        $this->assertStringNotContainsString('1234567890123', $body);
    }

    /**
     * A mistyped ID number must leave nothing behind - without the
     * transaction the request row would outlive the rejection.
     */
    public function test_a_rejected_identifier_leaves_no_request_behind(): void
    {
        $this->insurer('liga');
        $this->pricing(rejection: 'Wrong plate number');

        $this->postJson('/api/v1/insurance/auto', $this->payload())
            ->assertStatus(422)
            ->assertJsonPath('code', 'QUOTE_INPUT_REJECTED')
            ->assertJsonPath('message', 'Wrong plate number');

        $this->assertSame(0, AutoInsuranceRequest::count());
        $this->assertSame(0, AutoInsuranceQuote::count());
    }

    /**
     * Reported as unavailable rather than as six insurers who all declined -
     * which would be a lie about six businesses.
     */
    public function test_it_says_so_when_pricing_is_unavailable(): void
    {
        $this->insurer('liga');
        $this->pricing(available: false);

        $this->postJson('/api/v1/insurance/auto', $this->payload())
            ->assertStatus(503)
            ->assertJsonPath('code', 'PRICING_UNAVAILABLE');

        $this->assertSame(0, AutoInsuranceRequest::count());

        $this->getJson('/api/v1/insurance/auto/options')
            ->assertOk()
            ->assertJsonPath('meta.pricing_available', false);
    }

    public function test_asking_insurers_to_price_a_vehicle_needs_agreement(): void
    {
        $this->insurer('liga');
        $this->pricing(['liga' => '44000']);

        $this->postJson('/api/v1/insurance/auto', $this->payload(['consent' => false]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('consent');
    }

    public function test_the_contract_term_has_to_be_one_that_is_written(): void
    {
        $this->insurer('liga');
        $this->pricing(['liga' => '44000']);

        $this->postJson('/api/v1/insurance/auto', $this->payload(['contract_term_months' => 7]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('contract_term_months');
    }

    public function test_a_bank_account_has_to_look_like_one(): void
    {
        $this->insurer('liga');
        $this->pricing(['liga' => '44000']);

        $this->postJson('/api/v1/insurance/auto', $this->payload(['market_bank_account' => '12']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('market_bank_account');
    }

    public function test_the_honeypot_rejects_a_filled_hidden_field(): void
    {
        $this->insurer('liga');
        $this->pricing(['liga' => '44000']);

        $this->postJson('/api/v1/insurance/auto', $this->payload(['company' => 'Acme']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('company');

        $this->assertSame(0, AutoInsuranceRequest::count());
    }

    // --- results ------------------------------------------------------------

    public function test_results_need_the_token_or_the_owning_account(): void
    {
        $request = AutoInsuranceRequest::factory()->create();

        $this->getJson("/api/v1/insurance/auto/{$request->id}")->assertNotFound();
        $this->getJson("/api/v1/insurance/auto/{$request->id}?token=wrong")->assertNotFound();
        $this->getJson("/api/v1/insurance/auto/{$request->id}?token={$request->access_token}")->assertOk();
    }

    public function test_another_account_cannot_read_a_request(): void
    {
        $owner = User::factory()->create();
        $request = AutoInsuranceRequest::factory()->create(['user_id' => $owner->id, 'guest_email' => null]);

        $this->actingAs(User::factory()->create())
            ->getJson("/api/v1/insurance/auto/{$request->id}")
            ->assertNotFound();
    }

    /** Not a purchase - the policy is bought from the insurer. */
    public function test_a_visitor_can_say_which_one_they_want(): void
    {
        $request = AutoInsuranceRequest::factory()->create();
        $quote = AutoInsuranceQuote::factory()->priced(39000)->create([
            'auto_insurance_request_id' => $request->id,
        ]);

        $this->postJson("/api/v1/insurance/auto/{$request->id}/quotes/{$quote->id}/interested?token={$request->access_token}")
            ->assertOk()
            ->assertJsonPath('data.is_interested', true);
    }

    public function test_an_insurer_that_did_not_price_cannot_be_chosen(): void
    {
        $request = AutoInsuranceRequest::factory()->create();
        $quote = AutoInsuranceQuote::factory()->declined()->create([
            'auto_insurance_request_id' => $request->id,
        ]);

        $this->postJson("/api/v1/insurance/auto/{$request->id}/quotes/{$quote->id}/interested?token={$request->access_token}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'QUOTE_NOT_PRICED');
    }

    /** A valid token for one request must not reach a quote on another. */
    public function test_a_quote_from_another_request_cannot_be_chosen(): void
    {
        $mine = AutoInsuranceRequest::factory()->create();
        $theirs = AutoInsuranceQuote::factory()->priced(39000)->create();

        $this->postJson("/api/v1/insurance/auto/{$mine->id}/quotes/{$theirs->id}/interested?token={$mine->access_token}")
            ->assertNotFound();
    }
}
