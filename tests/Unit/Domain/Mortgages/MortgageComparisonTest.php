<?php

namespace Tests\Unit\Domain\Mortgages;

use App\Domain\Mortgages\Data\MortgageScenario;
use App\Domain\Mortgages\Services\MortgageComparison;
use App\Models\MortgageOffer;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The ranker decides which lender a person is told is cheapest, so every rule
 * that moves a row is pinned here.
 */
class MortgageComparisonTest extends TestCase
{
    use RefreshDatabase;

    private MortgageComparison $comparison;

    protected function setUp(): void
    {
        parent::setUp();

        $this->comparison = app(MortgageComparison::class);
    }

    private function offer(string $slug, array $state = []): MortgageOffer
    {
        return MortgageOffer::factory()->state($state)->create([
            'organization_id' => Organization::factory()->create(['slug' => $slug, 'name' => $slug]),
        ]);
    }

    private function rank(?MortgageScenario $scenario = null, bool $bestPerOrganization = true): array
    {
        return $this->comparison->rank(
            MortgageOffer::with('organization')->get(),
            $scenario ?? MortgageScenario::standard(),
            $bestPerOrganization,
        );
    }

    private function slugs(array $result): array
    {
        return array_map(fn ($row) => $row->offer->organization->slug, $result['ranked']);
    }

    public function test_it_ranks_by_the_cheapest_effective_rate(): void
    {
        $this->offer('dear', ['apr_min' => 15.0]);
        $this->offer('cheap', ['apr_min' => 10.0]);
        $this->offer('middling', ['apr_min' => 12.0]);

        $this->assertSame(['cheap', 'middling', 'dear'], $this->slugs($this->rank()));
    }

    /**
     * The published effective rate folds in fees and mandatory insurance. A
     * headline nominal that looks cheaper is exactly the comparison this page
     * exists to stop people making.
     */
    public function test_it_prefers_the_published_effective_rate_over_the_headline(): void
    {
        $this->offer('bank', ['interest_rate_min' => 9.0, 'apr_min' => 14.0]);

        $ranked = $this->rank()['ranked'][0];

        $this->assertSame(14.0, $ranked->effectiveRatePercent);
        $this->assertSame('apr', $ranked->rateBasis);
        $this->assertNotContains('rate_only', $ranked->badges);
    }

    public function test_an_offer_ranked_on_the_headline_rate_says_so(): void
    {
        $this->offer('bank', ['interest_rate_min' => 11.0, 'apr_min' => null]);

        $ranked = $this->rank()['ranked'][0];

        $this->assertSame('nominal', $ranked->rateBasis);
        $this->assertContains('rate_only', $ranked->badges);
    }

    /** A USD new-build loan and an AMD resale loan are different questions. */
    public function test_it_never_ranks_across_currencies_or_categories(): void
    {
        $this->offer('amd-resale', ['apr_min' => 12.0]);
        $this->offer('usd-resale', ['apr_min' => 6.0, 'currency' => 'USD']);
        $this->offer('amd-subsidised', ['apr_min' => 4.0, 'category' => 'young_family']);

        $this->assertSame(['amd-resale'], $this->slugs($this->rank()));
    }

    /** An expired headline is not part of today's market. */
    public function test_an_expired_promotion_is_not_rankable(): void
    {
        $this->offer('expired', ['apr_min' => 5.0, 'promo_ends_at' => now()->subDay()]);
        $this->offer('current', ['apr_min' => 12.0]);

        $result = $this->rank();

        $this->assertSame(['current'], $this->slugs($result));
        $this->assertCount(1, $result['incomplete']);
        $this->assertContains('promo_expired', $result['incomplete'][0]->badges);
    }

    public function test_a_live_promotion_is_ranked_and_badged(): void
    {
        $this->offer('promo', ['apr_min' => 9.0, 'promo_ends_at' => now()->addMonth()]);

        $ranked = $this->rank()['ranked'][0];

        $this->assertContains('promo', $ranked->badges);
        $this->assertNotContains('promo_expired', $ranked->badges);
    }

    public function test_an_offer_with_no_rate_at_all_cannot_be_ranked(): void
    {
        // What a half-successful scrape produces: a row that exists but
        // carries no rate on either basis.
        $this->offer('no-rate', [
            'interest_rate_min' => null, 'interest_rate_max' => null,
            'apr_min' => null, 'apr_max' => null,
        ]);

        $result = $this->rank();

        $this->assertSame([], $this->slugs($result));
        $this->assertCount(1, $result['incomplete']);
    }

    public function test_a_figure_older_than_the_stale_window_is_badged(): void
    {
        $this->offer('stale', ['apr_min' => 10.0, 'scraped_at' => now()->subDays(60)]);
        $this->offer('fresh', ['apr_min' => 11.0, 'scraped_at' => now()]);

        $result = $this->rank();

        $this->assertContains('stale', $result['ranked'][0]->badges);
        $this->assertNotContains('stale', $result['ranked'][1]->badges);
    }

    public function test_a_floating_rate_is_badged(): void
    {
        $this->offer('floating', ['apr_min' => 10.0, 'rate_type' => 'floating_3y']);

        $this->assertContains('floating', $this->rank()['ranked'][0]->badges);
    }

    /**
     * A bank publishing a fixed and three floating variants of one product
     * would otherwise take four of the first six rows, which reads as four
     * options when it is one lender.
     */
    public function test_only_a_banks_cheapest_qualifying_offer_is_shown(): void
    {
        $organization = Organization::factory()->create(['slug' => 'multi', 'name' => 'Multi']);

        foreach ([[11.0, 'fixed'], [12.0, 'floating_1y'], [13.0, 'floating_3y']] as [$rate, $type]) {
            MortgageOffer::factory()->create([
                'organization_id' => $organization->id,
                'apr_min' => $rate,
                'rate_type' => $type,
            ]);
        }

        $result = $this->rank();

        $this->assertCount(1, $result['ranked']);
        $this->assertSame(11.0, $result['ranked'][0]->effectiveRatePercent);
    }

    /** A partner integration may legitimately want every variant. */
    public function test_every_variant_can_be_asked_for(): void
    {
        $organization = Organization::factory()->create(['slug' => 'multi']);

        foreach ([[11.0, 'fixed'], [12.0, 'floating_1y']] as [$rate, $type]) {
            MortgageOffer::factory()->create([
                'organization_id' => $organization->id,
                'apr_min' => $rate,
                'rate_type' => $type,
            ]);
        }

        $this->assertCount(2, $this->rank(bestPerOrganization: false)['ranked']);
    }

    public function test_an_offer_the_borrower_does_not_qualify_for_is_excluded_and_counted(): void
    {
        $this->offer('too-big-a-minimum', ['apr_min' => 5.0, 'min_amount' => 500_000_000]);
        $this->offer('fits', ['apr_min' => 12.0]);

        $result = $this->rank();

        $this->assertSame(['fits'], $this->slugs($result));
        $this->assertSame(1, $result['ineligible']);
    }

    /**
     * An offer that does not publish its amount band is not thereby
     * ineligible - it just cannot be checked on that axis. Dropping it would
     * punish the bank for being less forthcoming rather than for a worse
     * product.
     */
    public function test_an_unstated_constraint_is_not_a_disqualification(): void
    {
        $this->offer('silent', [
            'apr_min' => 10.0,
            'min_amount' => null, 'max_amount' => null,
            'term_min_months' => null, 'term_max_months' => null,
            'min_down_payment_percent' => null,
        ]);

        $this->assertSame(['silent'], $this->slugs($this->rank()));
    }

    public function test_a_down_payment_below_the_stated_minimum_disqualifies(): void
    {
        $this->offer('needs-half', ['apr_min' => 5.0, 'min_down_payment_percent' => 50]);
        $this->offer('needs-ten', ['apr_min' => 12.0, 'min_down_payment_percent' => 10]);

        $scenario = new MortgageScenario(30_000_000, 240, downPaymentPercent: 20);

        $this->assertSame(['needs-ten'], $this->slugs($this->rank($scenario)));
    }

    /**
     * The monthly payment is the number a borrower actually plans around, so
     * the annuity is checked against a figure worked out independently.
     */
    public function test_the_monthly_payment_is_a_standard_annuity(): void
    {
        $this->offer('bank', ['apr_min' => 12.0, 'min_down_payment_percent' => null]);

        $scenario = new MortgageScenario(10_000_000, 120, downPaymentPercent: 0);
        $ranked = $this->rank($scenario)['ranked'][0];

        // 10,000,000 at 1% a month over 120 months.
        $this->assertEqualsWithDelta(143_470.94, $ranked->monthlyPayment, 0.5);
        $this->assertEqualsWithDelta(143_470.94 * 120, $ranked->totalCost, 60);
    }

    /** A zero rate must not divide by zero. */
    public function test_a_zero_rate_repays_in_a_straight_line(): void
    {
        $this->offer('free', [
            'apr_min' => 0.0, 'interest_rate_min' => 0.0,
            'min_down_payment_percent' => null, 'min_amount' => null,
        ]);

        $scenario = new MortgageScenario(1_200_000, 12, downPaymentPercent: 0);
        $ranked = $this->rank($scenario)['ranked'][0];

        $this->assertEqualsWithDelta(100_000.0, $ranked->monthlyPayment, 0.01);
    }

    public function test_ties_are_broken_by_the_lower_down_payment(): void
    {
        $this->offer('needs-more-down', ['apr_min' => 10.0, 'min_down_payment_percent' => 30]);
        $this->offer('needs-less-down', ['apr_min' => 10.0, 'min_down_payment_percent' => 10]);

        $this->assertSame(['needs-less-down', 'needs-more-down'], $this->slugs($this->rank()));
    }

    /** A fresh official page should never lose a tie to a news snippet. */
    public function test_a_more_trustworthy_source_wins_an_otherwise_exact_tie(): void
    {
        $shared = ['apr_min' => 10.0, 'min_down_payment_percent' => 20, 'term_max_months' => 300];

        $this->offer('from-news', $shared + ['source_tier' => 'news']);
        $this->offer('from-the-bank', $shared + ['source_tier' => 'official_page']);

        $this->assertSame(['from-the-bank', 'from-news'], $this->slugs($this->rank()));
    }

    public function test_an_empty_market_ranks_to_nothing_rather_than_erroring(): void
    {
        $result = $this->rank();

        $this->assertSame([], $result['ranked']);
        $this->assertSame([], $result['incomplete']);
        $this->assertSame(0, $result['ineligible']);
    }
}
