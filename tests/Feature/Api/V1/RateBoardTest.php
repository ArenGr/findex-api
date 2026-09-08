<?php

namespace Tests\Feature\Api\V1;

use App\Enums\OrganizationType;
use App\Enums\RateType;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\CurrencyRateHistory;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateBoardTest extends TestCase
{
    use RefreshDatabase;

    private Currency $usd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usd = Currency::factory()->create(['code' => 'USD', 'name' => 'US Dollar', 'sort_order' => 1]);
    }

    private function quote(string $slug, float $buy, float $sell, array $attributes = []): CurrencyRate
    {
        $organization = Organization::factory()->create([
            'slug' => $slug,
            'name' => $attributes['name'] ?? ucfirst($slug),
            'type' => $attributes['type'] ?? OrganizationType::BANK,
        ]);

        return CurrencyRate::factory()->quoting($buy, $sell)->create([
            'organization_id' => $organization->id,
            'currency_id' => $this->usd->id,
            'rate_type' => $attributes['rate_type'] ?? RateType::CASH,
        ]);
    }

    /**
     * The whole point of ranking before paging. With eleven rows and ten to a
     * page, the best rate must still be rank 1 even when it is on page two -
     * otherwise "best rate" quietly means "best on this page".
     */
    public function test_ranking_covers_the_whole_market_not_the_current_page(): void
    {
        // Ten mediocre quotes, then the market leader, sorted last by name.
        foreach (range(1, 10) as $i) {
            $this->quote("bank-{$i}", 360.0, 370.0);
        }
        $this->quote('zzz-best', 365.0, 372.0);

        $response = $this->getJson('/api/v1/rates?currency=USD&sort=name&dir=asc');

        $response->assertOk()
            ->assertJsonPath('pagination.total', 11)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonPath('meta.market.best', '365.0000')
            ->assertJsonPath('meta.market.rates', 11);

        // Page one holds the ten mediocre rows; every one of them is rank 2.
        $this->assertCount(10, $response->json('data'));
        $this->assertSame([2], array_unique(array_column($response->json('data'), 'rank')));

        // The leader is on page two and is still rank 1.
        $this->getJson('/api/v1/rates?currency=USD&sort=name&dir=asc&page=2')
            ->assertJsonPath('data.0.organization.slug', 'zzz-best')
            ->assertJsonPath('data.0.rank', 1)
            ->assertJsonPath('meta.market.best', '365.0000');
    }

    public function test_the_default_board_ranks_by_the_sell_intent(): void
    {
        $this->quote('low', 360.0, 370.0);
        $this->quote('high', 365.0, 375.0);

        $this->getJson('/api/v1/rates?currency=USD')
            ->assertOk()
            ->assertJsonPath('meta.intent', 'sell')
            ->assertJsonPath('meta.sort', 'best')
            ->assertJsonPath('meta.direction', 'desc')
            ->assertJsonPath('data.0.organization.slug', 'high');
    }

    public function test_the_buy_intent_reverses_which_rate_wins(): void
    {
        $this->quote('cheap-to-buy', 355.0, 368.0);
        $this->quote('good-to-sell', 365.0, 375.0);

        $this->getJson('/api/v1/rates?currency=USD&intent=buy')
            ->assertOk()
            ->assertJsonPath('meta.direction', 'asc')
            ->assertJsonPath('data.0.organization.slug', 'cheap-to-buy')
            ->assertJsonPath('data.0.rank', 1);
    }

    public function test_a_column_sorts_in_its_natural_direction_first_and_reverses_on_request(): void
    {
        $this->quote('narrow', 362.0, 364.0);
        $this->quote('wide', 355.0, 375.0);

        // Spread reads best-first as tightest-first.
        $this->getJson('/api/v1/rates?currency=USD&sort=spread')
            ->assertJsonPath('meta.direction', 'asc')
            ->assertJsonPath('data.0.organization.slug', 'narrow');

        $this->getJson('/api/v1/rates?currency=USD&sort=spread&dir=desc')
            ->assertJsonPath('data.0.organization.slug', 'wide');
    }

    public function test_an_amount_adds_a_total_per_row_and_a_market_saving(): void
    {
        $this->quote('best', 365.0, 370.0);
        $this->quote('worst', 360.0, 375.0);

        $this->getJson('/api/v1/rates?currency=USD&amount=1000')
            ->assertOk()
            ->assertJsonPath('meta.amount', '1000.00')
            ->assertJsonPath('data.0.converted', '365000.00')
            ->assertJsonPath('meta.market.saving', '5000.00');
    }

    /**
     * A bad amount degrades to the plain board rather than erroring - it only
     * switches on a second view of the same data.
     */
    public function test_an_unusable_amount_is_ignored_rather_than_rejected(): void
    {
        $this->quote('a', 362.0, 367.0);

        foreach (['-5', '0', 'abc', '999999999999'] as $amount) {
            $this->getJson("/api/v1/rates?currency=USD&amount={$amount}")
                ->assertOk()
                ->assertJsonPath('meta.amount', null)
                ->assertJsonPath('data.0.converted', null);
        }
    }

    public function test_the_search_filters_by_organization_name(): void
    {
        $this->quote('ameria', 362.0, 367.0, ['name' => 'Ameriabank']);
        $this->quote('acba', 361.0, 366.0, ['name' => 'ACBA Bank']);

        $this->getJson('/api/v1/rates?currency=USD&q=ameria')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('meta.is_narrowed', true)
            ->assertJsonPath('data.0.organization.slug', 'ameria');
    }

    public function test_the_organization_type_filter_narrows_the_market(): void
    {
        $this->quote('a-bank', 362.0, 367.0, ['type' => OrganizationType::BANK]);
        $this->quote('an-office', 384.0, 386.0, ['type' => OrganizationType::EXCHANGE]);

        $this->getJson('/api/v1/rates?currency=USD&org_type=exchange')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.organization.type', 'exchange');
    }

    public function test_the_city_filter_matches_organizations_with_a_branch_there(): void
    {
        $inGyumri = $this->quote('in-gyumri', 362.0, 367.0);
        Branch::factory()->in('Gyumri')->create(['organization_id' => $inGyumri->organization_id]);

        $elsewhere = $this->quote('elsewhere', 363.0, 368.0);
        Branch::factory()->in('Yerevan')->create(['organization_id' => $elsewhere->organization_id]);

        $this->getJson('/api/v1/rates?currency=USD&city=Gyumri')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.organization.slug', 'in-gyumri');
    }

    /**
     * "Open now" is a promise that someone is standing behind a counter. A
     * branch with no hours on file is excluded rather than assumed open.
     */
    public function test_open_now_excludes_branches_with_no_hours_on_file(): void
    {
        $open = $this->quote('open', 362.0, 367.0);
        Branch::factory()->alwaysOpen()->create(['organization_id' => $open->organization_id]);

        $shut = $this->quote('shut', 363.0, 368.0);
        Branch::factory()->alwaysClosed()->create(['organization_id' => $shut->organization_id]);

        $unknown = $this->quote('unknown', 364.0, 369.0);
        Branch::factory()->create(['organization_id' => $unknown->organization_id, 'opening_hours' => null]);

        $response = $this->getJson('/api/v1/rates?currency=USD&open=1')->assertOk();

        $this->assertSame(['open'], array_column(array_column($response->json('data'), 'organization'), 'slug'));
    }

    public function test_sharing_a_location_sorts_by_distance_and_names_the_nearest_branch(): void
    {
        // Yerevan's Republic Square, and two organizations at known offsets.
        $near = $this->quote('near', 362.0, 367.0);
        Branch::factory()->at(40.1776, 44.5126)->create([
            'organization_id' => $near->organization_id, 'name' => 'Head office',
        ]);

        $far = $this->quote('far', 365.0, 370.0);
        Branch::factory()->at(40.7894, 43.8475)->create([
            'organization_id' => $far->organization_id, 'name' => 'Gyumri branch',
        ]);

        $response = $this->getJson('/api/v1/rates?currency=USD&lat=40.1776&lng=44.5126')->assertOk();

        $response->assertJsonPath('meta.sort', 'distance')
            ->assertJsonPath('data.0.organization.slug', 'near')
            ->assertJsonPath('data.0.branch.name', 'Head office');

        $this->assertLessThan(1, $response->json('data.0.distance_km'));
        $this->assertGreaterThan(50, $response->json('data.1.distance_km'));
        // Ranking is by rate, independent of the chosen sort - the nearest is
        // not the best here.
        $this->assertSame(2, $response->json('data.0.rank'));
    }

    /** An organization with no located branch still belongs on the board. */
    public function test_an_organization_with_no_coordinates_sorts_last_with_no_distance(): void
    {
        $located = $this->quote('located', 362.0, 367.0);
        Branch::factory()->at(40.1776, 44.5126)->create(['organization_id' => $located->organization_id]);

        $this->quote('unlocated', 365.0, 370.0);

        $response = $this->getJson('/api/v1/rates?currency=USD&lat=40.1776&lng=44.5126')->assertOk();

        $this->assertSame('located', $response->json('data.0.organization.slug'));
        $this->assertSame('unlocated', $response->json('data.1.organization.slug'));
        $this->assertNull($response->json('data.1.distance_km'));
    }

    /**
     * A stale bookmark from when location sharing was on must not error, and
     * must not pretend to sort by a distance it cannot compute.
     */
    public function test_asking_for_a_distance_sort_without_coordinates_falls_back(): void
    {
        $this->quote('a', 362.0, 367.0);

        $this->getJson('/api/v1/rates?currency=USD&sort=distance')
            ->assertOk()
            ->assertJsonPath('meta.sort', 'best')
            ->assertJsonPath('data.0.distance_km', null);
    }

    /** Half a coordinate is not a location. */
    public function test_a_half_supplied_coordinate_is_dropped_entirely(): void
    {
        $this->quote('a', 362.0, 367.0);

        $this->getJson('/api/v1/rates?currency=USD&lat=40.1776')
            ->assertOk()
            ->assertJsonPath('meta.sort', 'best');
    }

    /**
     * Directions are only offered when one branch is identifiable. Guessing
     * between two sends someone across town.
     */
    public function test_no_branch_is_named_when_the_organization_has_several(): void
    {
        $rate = $this->quote('many', 362.0, 367.0);
        Branch::factory()->count(2)->at(40.1776, 44.5126)->create(['organization_id' => $rate->organization_id]);

        $this->getJson('/api/v1/rates?currency=USD')
            ->assertOk()
            ->assertJsonPath('data.0.branch', null);
    }

    public function test_a_row_reports_when_its_rate_last_moved(): void
    {
        $rate = $this->quote('moved', 362.0, 367.0);

        CurrencyRateHistory::factory()->create([
            'organization_id' => $rate->organization_id,
            'currency_id' => $this->usd->id,
            'rate_type' => RateType::CASH,
            'recorded_at' => now()->subDays(3),
        ]);

        $changed = $this->getJson('/api/v1/rates?currency=USD')->json('data.0.changed_at');

        $this->assertNotNull($changed);
        $this->assertSame(now()->subDays(3)->toDateString(), substr($changed, 0, 10));
    }

    /**
     * No history is not the same as never having changed - it means we have
     * not seen it move since we started recording, so the row says nothing.
     */
    public function test_a_rate_with_no_history_reports_no_change_date(): void
    {
        $this->quote('never', 362.0, 367.0);

        $this->getJson('/api/v1/rates?currency=USD')
            ->assertOk()
            ->assertJsonPath('data.0.changed_at', null);
    }

    public function test_an_empty_board_offers_a_rate_type_that_has_rows(): void
    {
        $this->quote('a', 362.0, 367.0, ['rate_type' => RateType::CARD]);

        $this->getJson('/api/v1/rates?currency=USD&type=cash')
            ->assertOk()
            ->assertJsonPath('pagination.total', 0)
            ->assertJsonPath('meta.market.rates', 0)
            ->assertJsonPath('meta.suggested_rate_type', 'card');
    }

    public function test_the_central_bank_rate_is_reported_beside_the_board_not_in_it(): void
    {
        $this->quote('bank', 362.0, 367.0);
        $this->quote('cba', 363.85, 363.85, ['rate_type' => RateType::CENTRAL_BANK]);

        $response = $this->getJson('/api/v1/rates?currency=USD&type=cash')->assertOk();

        $response->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('meta.central_bank.buy_rate', '363.8500');

        $this->assertNotContains('cba', array_column(array_column($response->json('data'), 'organization'), 'slug'));
    }

    public function test_the_filters_endpoint_offers_only_values_with_rows_behind_them(): void
    {
        $bank = $this->quote('a-bank', 362.0, 367.0, ['type' => OrganizationType::BANK]);
        Branch::factory()->in('Gyumri')->create(['organization_id' => $bank->organization_id]);

        // An organization with no rates at all must not appear as a filter.
        Organization::factory()->create(['slug' => 'rateless', 'type' => OrganizationType::EXCHANGE]);

        $data = $this->getJson('/api/v1/rates/filters?currency=USD')->assertOk()->json('data');

        $this->assertSame(['bank'], $data['organization_types']);
        $this->assertSame(['a-bank'], array_column($data['organizations'], 'slug'));
        $this->assertSame(['Gyumri'], $data['cities']);
        $this->assertSame(['cash'], $data['rate_types']);
    }

    public function test_an_unknown_filter_value_is_rejected_with_a_validation_error(): void
    {
        $this->getJson('/api/v1/rates?currency=USD&org_type=bogus')
            ->assertStatus(422)
            ->assertJsonValidationErrors('org_type');
    }

    /**
     * The board's own contract. Every field is a promise; a column added to
     * the table tomorrow must not silently join it.
     */
    public function test_the_board_row_exposes_exactly_the_published_fields(): void
    {
        $this->quote('a', 362.0, 367.0);

        $row = $this->getJson('/api/v1/rates?currency=USD')->json('data.0');

        $this->assertSame([
            'organization', 'currency', 'rate_type',
            'buy_rate', 'sell_rate', 'spread', 'source_url', 'scraped_at',
            'rank', 'changed_at', 'is_stale', 'distance_km', 'branch', 'converted',
        ], array_keys($row));
    }

    /**
     * Every rate-shaped figure is a fixed-scale string, whatever the day's
     * numbers happen to be. json_encode drops the fraction from a whole float,
     * so a plain round() would publish `365` one day and `365.5` the next from
     * the same field - see App\Support\Decimal.
     */
    public function test_market_figures_keep_their_scale_even_when_whole(): void
    {
        $this->quote('a', 365.0, 370.0);
        $this->quote('b', 360.0, 375.0);

        $market = $this->getJson('/api/v1/rates?currency=USD&amount=1000')->json('meta.market');

        $this->assertSame('365.0000', $market['best']);
        $this->assertSame('360.0000', $market['worst']);
        $this->assertSame('5.0000', $market['spread']);
        $this->assertSame('362.5000', $market['average']);
        $this->assertSame('5000.00', $market['saving']);

        // Counts stay real integers.
        $this->assertSame(2, $market['rates']);
        $this->assertSame(2, $market['organizations']);
    }
}
