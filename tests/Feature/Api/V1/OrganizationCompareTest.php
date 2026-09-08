<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RateType;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationCompareTest extends TestCase
{
    use RefreshDatabase;

    private Currency $usd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usd = Currency::factory()->create(['code' => 'USD', 'sort_order' => 1]);
    }

    private function organization(string $slug, ?float $buy = null, ?float $sell = null): Organization
    {
        $organization = Organization::factory()->create(['slug' => $slug, 'name' => ucfirst($slug)]);

        if ($buy !== null && $sell !== null) {
            CurrencyRate::factory()->quoting($buy, $sell)->create([
                'organization_id' => $organization->id,
                'currency_id' => $this->usd->id,
                'rate_type' => RateType::CASH,
            ]);
        }

        return $organization;
    }

    public function test_it_compares_the_organizations_asked_for(): void
    {
        $this->organization('acba', 361.0, 366.0);
        $this->organization('ameria', 361.5, 366.5);

        $response = $this->getJson('/api/v1/organizations/compare?slugs=acba,ameria')->assertOk();

        $this->assertSame(['acba', 'ameria'], array_column($response->json('data.organizations'), 'slug'));
        $response->assertJsonPath('data.rates.acba.USD.buy_rate', '361.0000')
            ->assertJsonPath('data.rates.ameria.USD.sell_rate', '366.5000');
    }

    /** The columns should not reshuffle between one visit and the next. */
    public function test_the_columns_keep_the_order_they_were_asked_for(): void
    {
        $this->organization('acba', 361.0, 366.0);
        $this->organization('ameria', 361.5, 366.5);

        $slugs = fn (string $query) => array_column(
            $this->getJson("/api/v1/organizations/compare?slugs={$query}")->json('data.organizations'),
            'slug',
        );

        $this->assertSame(['acba', 'ameria'], $slugs('acba,ameria'));
        $this->assertSame(['ameria', 'acba'], $slugs('ameria,acba'));
    }

    /** Beyond three the columns are too narrow to read on a phone. */
    public function test_it_stops_at_three_organizations(): void
    {
        foreach (['a', 'b', 'c', 'd', 'e'] as $slug) {
            $this->organization($slug, 361.0, 366.0);
        }

        $response = $this->getJson('/api/v1/organizations/compare?slugs=a,b,c,d,e')->assertOk();

        $this->assertCount(3, $response->json('data.organizations'));
        $response->assertJsonPath('meta.max', 3);
    }

    public function test_it_ignores_a_repeated_slug(): void
    {
        $this->organization('acba', 361.0, 366.0);

        $response = $this->getJson('/api/v1/organizations/compare?slugs=acba,acba,acba')->assertOk();

        $this->assertCount(1, $response->json('data.organizations'));
    }

    /**
     * A bookmarked comparison of an organization since deactivated should say
     * so rather than quietly showing one fewer column.
     */
    public function test_a_slug_that_no_longer_resolves_is_reported(): void
    {
        $this->organization('acba', 361.0, 366.0);
        Organization::factory()->inactive()->create(['slug' => 'gone']);

        $response = $this->getJson('/api/v1/organizations/compare?slugs=acba,gone,never')->assertOk();

        $this->assertSame(['acba'], array_column($response->json('data.organizations'), 'slug'));
        $this->assertEqualsCanonicalizing(['gone', 'never'], $response->json('meta.missing'));
    }

    /**
     * Best of the ones being compared - which is the question this page asks.
     * Highest buy, lowest sell, from the visitor's side.
     */
    public function test_it_names_the_winning_column_for_each_currency(): void
    {
        $this->organization('generous-buyer', 365.0, 371.0);
        $this->organization('cheap-seller', 360.0, 366.0);

        $leaders = $this->getJson('/api/v1/organizations/compare?slugs=generous-buyer,cheap-seller')
            ->assertOk()->json('data.leaders');

        $this->assertSame('generous-buyer', $leaders['USD']['buy']);
        $this->assertSame('cheap-seller', $leaders['USD']['sell']);
    }

    /**
     * An organization that does not quote a currency is a gap in the table,
     * not a zero - and no cell means no leader claim either.
     */
    public function test_a_currency_nobody_quotes_has_no_cells_and_no_leader(): void
    {
        Currency::factory()->create(['code' => 'EUR', 'sort_order' => 2]);

        $this->organization('acba', 361.0, 366.0);
        $this->organization('ameria', 361.5, 366.5);

        $data = $this->getJson('/api/v1/organizations/compare?slugs=acba,ameria')->assertOk()->json('data');

        $this->assertArrayNotHasKey('EUR', $data['rates']['acba']);
        $this->assertNull($data['leaders']['EUR']['buy']);
        $this->assertNull($data['leaders']['EUR']['sell']);
    }

    /** Cash only, so the columns are comparing the same thing. */
    public function test_it_compares_cash_rates_only(): void
    {
        $organization = $this->organization('acba', 361.0, 366.0);
        CurrencyRate::factory()->quoting(999.0, 999.0)->create([
            'organization_id' => $organization->id,
            'currency_id' => $this->usd->id,
            'rate_type' => RateType::CARD,
        ]);

        $this->getJson('/api/v1/organizations/compare?slugs=acba')
            ->assertOk()
            ->assertJsonPath('data.rates.acba.USD.buy_rate', '361.0000');
    }

    public function test_it_requires_something_to_compare(): void
    {
        $this->getJson('/api/v1/organizations/compare')
            ->assertStatus(422)
            ->assertJsonValidationErrors('slugs');
    }

    /**
     * /organizations/compare is a fixed path registered before the {slug}
     * wildcard. If that order is ever reversed it becomes a lookup for an
     * organization called "compare".
     */
    public function test_the_compare_path_is_not_read_as_an_organization_slug(): void
    {
        $this->getJson('/api/v1/organizations/compare?slugs=nothing')
            ->assertOk()
            ->assertJsonStructure(['data' => ['organizations', 'currencies', 'rates', 'leaders']]);
    }
}
