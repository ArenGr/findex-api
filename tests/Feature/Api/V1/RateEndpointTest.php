<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RateType;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateEndpointTest extends TestCase
{
    use RefreshDatabase;

    private Currency $usd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usd = Currency::factory()->create(['code' => 'USD', 'name' => 'US Dollar', 'sort_order' => 1]);
    }

    public function test_it_lists_rates_for_a_currency(): void
    {
        $organization = Organization::factory()->create(['name' => 'Test Bank', 'slug' => 'test-bank']);
        CurrencyRate::factory()->quoting(380.0, 385.0)->create([
            'organization_id' => $organization->id,
            'currency_id' => $this->usd->id,
        ]);

        $this->getJson('/api/v1/rates?currency=USD')
            ->assertOk()
            ->assertJsonPath('data.0.organization.slug', 'test-bank')
            ->assertJsonPath('data.0.currency', 'USD')
            ->assertJsonPath('data.0.buy_rate', '380.0000')
            ->assertJsonPath('data.0.sell_rate', '385.0000')
            ->assertJsonPath('meta.currency', 'USD')
            ->assertJsonPath('pagination.total', 1);
    }

    /**
     * The contract is the point of the Resource layer - a column added to the
     * table must not silently join the response.
     *
     * Checked on an endpoint that returns the plain rate shape. The board adds
     * fields that only mean anything in the context of a whole board; its own
     * contract is asserted in RateBoardTest.
     */
    public function test_the_response_exposes_only_the_published_fields(): void
    {
        CurrencyRate::factory()->create(['currency_id' => $this->usd->id]);

        $rate = $this->getJson('/api/v1/rates/USD')->json('data.rates.0');

        $this->assertSame([
            'organization', 'currency', 'rate_type',
            'buy_rate', 'sell_rate', 'spread', 'source_url', 'scraped_at',
        ], array_keys($rate));

        $this->assertArrayNotHasKey('id', $rate);
        $this->assertArrayNotHasKey('organization_id', $rate);
        $this->assertArrayNotHasKey('id', $rate['organization']);
    }

    public function test_it_hides_rates_from_inactive_organizations(): void
    {
        CurrencyRate::factory()->create([
            'organization_id' => Organization::factory()->inactive(),
            'currency_id' => $this->usd->id,
        ]);

        $this->getJson('/api/v1/rates?currency=USD')
            ->assertOk()
            ->assertJsonPath('pagination.total', 0);
    }

    public function test_it_only_offers_rate_types_that_have_rows(): void
    {
        CurrencyRate::factory()->ofType(RateType::CASH)->create(['currency_id' => $this->usd->id]);
        CurrencyRate::factory()->ofType(RateType::CARD)->create(['currency_id' => $this->usd->id]);

        $types = $this->getJson('/api/v1/rates?currency=USD')->json('meta.available_rate_types');

        $this->assertSame(['cash', 'card'], $types, 'Types come back in enum declaration order, not alphabetically.');
    }

    /**
     * The central bank publishes a reference rate, not a counter anyone can
     * walk up to. It must never appear as a filter option beside Cash and Card.
     */
    public function test_the_central_bank_rate_is_never_offered_as_a_choice(): void
    {
        CurrencyRate::factory()->ofType(RateType::CASH)->create(['currency_id' => $this->usd->id]);
        CurrencyRate::factory()->ofType(RateType::CENTRAL_BANK)->create(['currency_id' => $this->usd->id]);

        $types = $this->getJson('/api/v1/rates?currency=USD')->json('meta.available_rate_types');

        $this->assertNotContains('central_bank', $types);
    }

    public function test_an_unknown_currency_is_a_404_with_a_machine_readable_code(): void
    {
        $this->getJson('/api/v1/rates?currency=XYZ')
            ->assertNotFound()
            ->assertJsonPath('code', 'CURRENCY_NOT_FOUND');
    }

    public function test_an_inactive_currency_is_not_reachable(): void
    {
        Currency::factory()->inactive()->create(['code' => 'KZT']);

        $this->getJson('/api/v1/rates?currency=KZT')
            ->assertNotFound()
            ->assertJsonPath('code', 'CURRENCY_NOT_FOUND');
    }

    /**
     * A rate type is a closed set this API defines, so an unknown one is
     * invalid input rather than a missing resource - 422 against the named
     * field, and the message lists what would have worked. See ApiController
     * for the 404-versus-422 rule.
     */
    public function test_an_unknown_rate_type_is_a_validation_error_that_names_the_valid_ones(): void
    {
        $response = $this->getJson('/api/v1/rates?currency=USD&type=bogus')
            ->assertStatus(422)
            ->assertJsonValidationErrors('type');

        $this->assertStringContainsString('cash', $response->json('errors.type.0'));
    }

    /** Every endpoint answers the same way, not just the board. */
    public function test_the_landing_endpoint_rejects_an_unknown_rate_type_the_same_way(): void
    {
        $this->getJson('/api/v1/rates/USD?type=bogus')->assertStatus(422)->assertJsonValidationErrors('type');
        $this->getJson('/api/v1/rates/best?currency=USD&type=bogus')->assertStatus(422)->assertJsonValidationErrors('type');
    }

    public function test_the_landing_endpoint_returns_the_whole_page_in_one_request(): void
    {
        CurrencyRate::factory()->quoting(380.0, 385.0)->create(['currency_id' => $this->usd->id]);

        $this->getJson('/api/v1/rates/USD')
            ->assertOk()
            ->assertJsonPath('data.currency.code', 'USD')
            ->assertJsonStructure([
                'data' => [
                    'currency' => ['code', 'name', 'symbol'],
                    'rates',
                    'best' => ['highest_buy', 'lowest_sell'],
                    'average' => ['organizations', 'average_buy', 'average_sell', 'spread'],
                    'central_bank',
                    'history',
                ],
                'meta' => ['rate_type', 'intent', 'available_rate_types', 'updated_at'],
            ]);
    }

    public function test_the_landing_endpoint_accepts_a_lowercase_code(): void
    {
        CurrencyRate::factory()->create(['currency_id' => $this->usd->id]);

        $this->getJson('/api/v1/rates/usd')->assertOk()->assertJsonPath('data.currency.code', 'USD');
    }

    /**
     * /rates/best is a fixed path registered before /rates/{code}. If that
     * order is ever reversed it becomes a lookup for the currency "bes".
     */
    public function test_the_fixed_market_paths_are_not_swallowed_by_the_currency_parameter(): void
    {
        CurrencyRate::factory()->create(['currency_id' => $this->usd->id]);

        $this->getJson('/api/v1/rates/best?currency=USD')->assertOk()->assertJsonStructure(['data' => ['highest_buy', 'lowest_sell']]);
        $this->getJson('/api/v1/rates/average?currency=USD')->assertOk()->assertJsonPath('data.organizations', 1);
        $this->getJson('/api/v1/rates/history?currency=USD')->assertOk();
    }

    public function test_a_currency_with_no_rates_is_an_empty_board_not_an_error(): void
    {
        $this->getJson('/api/v1/rates/USD')
            ->assertOk()
            ->assertJsonPath('data.rates', [])
            ->assertJsonPath('data.best.highest_buy', null)
            ->assertJsonPath('data.average.organizations', 0)
            ->assertJsonPath('data.average.average_buy', null);
    }
}
