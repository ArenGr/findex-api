<?php

namespace Tests\Feature\Api\V1;

use App\Models\FeatureToggle;
use App\Models\MortgageOffer;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class MortgageEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function offer(string $slug, array $state = []): MortgageOffer
    {
        return MortgageOffer::factory()->state($state)->create([
            'organization_id' => Organization::factory()->create(['slug' => $slug, 'name' => ucfirst($slug)]),
        ]);
    }

    public function test_it_ranks_against_the_standard_scenario_by_default(): void
    {
        $this->offer('cheap', ['apr_min' => 10.0]);
        $this->offer('dear', ['apr_min' => 14.0]);

        $response = $this->getJson('/api/v1/mortgages')->assertOk();

        $response->assertJsonPath('data.0.organization.slug', 'cheap')
            ->assertJsonPath('meta.scenario.amount', 30000000)
            ->assertJsonPath('meta.scenario.term_months', 240)
            // 30,000,000 less 30% down.
            ->assertJsonPath('meta.loan_amount', 21000000)
            ->assertJsonPath('meta.ranked_count', 2);
    }

    public function test_the_scenario_changes_the_ranking_and_the_payment(): void
    {
        $this->offer('bank', ['apr_min' => 12.0, 'min_down_payment_percent' => null]);

        $short = $this->getJson('/api/v1/mortgages?amount=10000000&term_months=120&down_payment_percent=0')
            ->assertOk()->json('data.0.monthly_payment');

        $long = $this->getJson('/api/v1/mortgages?amount=10000000&term_months=240&down_payment_percent=0')
            ->assertOk()->json('data.0.monthly_payment');

        // A longer term is a smaller monthly payment for the same principal.
        $this->assertLessThan((float) $short, (float) $long);
    }

    /**
     * Every figure a borrower is asked to trust arrives with what it rests
     * on, so a table can say "effective rate" or "headline only" rather than
     * printing a bare number.
     */
    public function test_a_row_says_what_kind_of_rate_it_was_ranked_on(): void
    {
        $this->offer('with-apr', ['apr_min' => 11.0]);
        $this->offer('without-apr', ['apr_min' => null, 'interest_rate_min' => 12.0]);

        $rows = collect($this->getJson('/api/v1/mortgages')->json('data'))->keyBy('organization.slug');

        $this->assertSame('apr', $rows['with-apr']['rate_basis']);
        $this->assertSame('nominal', $rows['without-apr']['rate_basis']);
        $this->assertContains('rate_only', $rows['without-apr']['badges']);
    }

    public function test_money_and_rates_are_fixed_scale_strings(): void
    {
        $this->offer('bank', ['apr_min' => 12.0]);

        $row = $this->getJson('/api/v1/mortgages')->assertOk()->json('data.0');

        $this->assertSame('12.00', $row['effective_rate']);
        $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $row['monthly_payment']);
        $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $row['total_cost']);
    }

    public function test_it_reports_what_it_left_out_and_why(): void
    {
        $this->offer('fits', ['apr_min' => 12.0]);
        $this->offer('too-large-a-minimum', ['apr_min' => 5.0, 'min_amount' => 900_000_000]);
        $this->offer('no-rate', ['apr_min' => null, 'interest_rate_min' => null, 'interest_rate_max' => null]);

        $this->getJson('/api/v1/mortgages')
            ->assertOk()
            ->assertJsonPath('meta.ranked_count', 1)
            ->assertJsonPath('meta.ineligible_count', 1)
            ->assertJsonPath('meta.incomplete_count', 1);
    }

    public function test_a_nonsense_scenario_is_rejected_rather_than_quietly_defaulted(): void
    {
        $this->getJson('/api/v1/mortgages?term_months=2')->assertStatus(422)->assertJsonValidationErrors('term_months');
        $this->getJson('/api/v1/mortgages?amount=5')->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->getJson('/api/v1/mortgages?down_payment_percent=150')
            ->assertStatus(422)->assertJsonValidationErrors('down_payment_percent');
    }

    public function test_the_market_endpoint_benchmarks_the_default_cohort(): void
    {
        $this->offer('a', ['apr_min' => 10.0]);
        $this->offer('b', ['apr_min' => 14.0]);
        $this->offer('usd', ['apr_min' => 6.0, 'currency' => 'USD']);

        $response = $this->getJson('/api/v1/mortgages/market')->assertOk();

        // The headline is the AMD resale cohort, not everything at once.
        $response->assertJsonPath('data.benchmark.offers', 2)
            ->assertJsonPath('data.benchmark.average_rate', '12.00')
            ->assertJsonPath('data.benchmark.lowest_rate', '10.00')
            ->assertJsonPath('data.benchmark.basis', 'collected_offers');

        // The overview carries every cohort that has anything.
        $this->assertCount(2, $response->json('data.overview'));
    }

    /** An expired headline must not drag the market average down. */
    public function test_the_benchmark_excludes_expired_promotions(): void
    {
        $this->offer('normal', ['apr_min' => 12.0]);
        $this->offer('expired-promo', ['apr_min' => 4.0, 'promo_ends_at' => now()->subDay()]);

        $this->getJson('/api/v1/mortgages/market')
            ->assertOk()
            ->assertJsonPath('data.benchmark.offers', 1)
            ->assertJsonPath('data.benchmark.average_rate', '12.00');
    }

    public function test_an_empty_market_reports_nothing_rather_than_zero(): void
    {
        $this->getJson('/api/v1/mortgages/market')
            ->assertOk()
            ->assertJsonPath('data.benchmark.offers', 0)
            ->assertJsonPath('data.benchmark.average_rate', null)
            ->assertJsonPath('data.overview', []);

        $this->getJson('/api/v1/mortgages')->assertOk()->assertJsonPath('data', []);
    }

    public function test_offers_from_inactive_organizations_are_hidden(): void
    {
        MortgageOffer::factory()->create([
            'organization_id' => Organization::factory()->inactive(),
            'apr_min' => 5.0,
        ]);

        $this->getJson('/api/v1/mortgages')->assertOk()->assertJsonPath('data', []);
    }

    /** A category with no toggle row is off, so adding a slug is safe. */
    public function test_only_switched_on_categories_are_published(): void
    {
        FeatureToggle::factory()->create(['key' => 'mortgages', 'is_enabled' => true]);
        FeatureToggle::factory()->off()->create(['key' => 'credit-cards']);

        $response = $this->getJson('/api/v1/banks/categories')->assertOk();

        $this->assertSame(['mortgages'], array_column($response->json('data'), 'slug'));
        $this->assertContains('student-loans', $response->json('meta.known'));
    }

    public function test_an_unknown_toggle_key_is_not_published_as_a_category(): void
    {
        FeatureToggle::factory()->create(['key' => 'something-else', 'is_enabled' => true]);

        $this->getJson('/api/v1/banks/categories')->assertOk()->assertJsonPath('data', []);
    }
}
