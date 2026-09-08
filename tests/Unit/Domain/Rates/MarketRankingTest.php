<?php

namespace Tests\Unit\Domain\Rates;

use App\Domain\Rates\Data\RateIntent;
use App\Domain\Rates\Services\RateRanking;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ranking and the market summary.
 *
 * These are the numbers the board makes claims about - "best rate", "you save
 * this much" - so they are tested against the values directly rather than
 * through the endpoint.
 */
class MarketRankingTest extends TestCase
{
    use RefreshDatabase;

    private Currency $usd;

    private RateRanking $ranking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usd = Currency::factory()->create(['code' => 'USD']);
        $this->ranking = app(RateRanking::class);
    }

    /** @param array<int, array{0: string, 1: float, 2: float}> $quotes */
    private function board(array $quotes): \Illuminate\Support\Collection
    {
        foreach ($quotes as [$slug, $buy, $sell]) {
            CurrencyRate::factory()->quoting($buy, $sell)->create([
                'organization_id' => Organization::factory()->create(['slug' => $slug, 'name' => $slug]),
                'currency_id' => $this->usd->id,
            ]);
        }

        return CurrencyRate::with('organization')->get();
    }

    public function test_rank_one_is_the_best_rate_in_the_market(): void
    {
        $rates = $this->board([['low', 360.0, 370.0], ['high', 365.0, 375.0], ['mid', 362.0, 372.0]]);

        $this->ranking->apply($rates, RateIntent::SELL);

        $this->assertSame(1, $rates->firstWhere('organization.slug', 'high')->rank);
        $this->assertSame(2, $rates->firstWhere('organization.slug', 'mid')->rank);
        $this->assertSame(3, $rates->firstWhere('organization.slug', 'low')->rank);
    }

    public function test_equal_rates_share_a_rank_and_the_next_rank_skips(): void
    {
        $rates = $this->board([
            ['first', 365.0, 370.0],
            ['joint', 362.0, 372.0],
            ['joint_too', 362.0, 373.0],
            ['last', 360.0, 374.0],
        ]);

        $this->ranking->apply($rates, RateIntent::SELL);

        $this->assertSame(1, $rates->firstWhere('organization.slug', 'first')->rank);
        $this->assertSame(2, $rates->firstWhere('organization.slug', 'joint')->rank);
        $this->assertSame(2, $rates->firstWhere('organization.slug', 'joint_too')->rank);
        // Two joint seconds are followed by a fourth, not a third.
        $this->assertSame(3, $rates->firstWhere('organization.slug', 'last')->rank);
    }

    /**
     * PHP casts a float array key to an int. Ranking keyed on the raw float
     * would collapse 365.50 and 365.00 onto the key 365 and hand two different
     * rates the same rank - which looks entirely plausible on screen and is
     * wrong. The ranking keys on a fixed-precision string instead.
     */
    public function test_rates_differing_only_after_the_decimal_point_do_not_share_a_rank(): void
    {
        $rates = $this->board([['half', 365.5, 370.0], ['whole', 365.0, 371.0]]);

        $this->ranking->apply($rates, RateIntent::SELL);

        $this->assertSame(1, $rates->firstWhere('organization.slug', 'half')->rank);
        $this->assertSame(2, $rates->firstWhere('organization.slug', 'whole')->rank);
    }

    public function test_the_summary_describes_the_market_not_one_row(): void
    {
        $rates = $this->board([['a', 360.0, 370.0], ['b', 364.0, 372.0], ['c', 362.0, 374.0]]);

        $market = $this->ranking->apply($rates, RateIntent::SELL);

        $this->assertSame(3, $market->rates);
        $this->assertSame(3, $market->organizations);
        $this->assertSame(364.0, $market->best);
        $this->assertSame(360.0, $market->worst);
        $this->assertSame(4.0, $market->spread);
        $this->assertSame(362.0, $market->average);
    }

    /** With one quote there is nothing to compare, so there is no spread. */
    public function test_a_single_quote_has_no_spread(): void
    {
        $market = $this->ranking->apply($this->board([['only', 362.0, 367.0]]), RateIntent::SELL);

        $this->assertNull($market->spread);
        $this->assertSame(362.0, $market->best);
    }

    public function test_an_empty_market_reports_nothing_rather_than_zero(): void
    {
        $market = $this->ranking->apply(collect(), RateIntent::SELL);

        $this->assertSame(0, $market->rates);
        $this->assertNull($market->best);
        $this->assertNull($market->average);
        $this->assertNull($market->spread);
    }

    /**
     * Selling foreign currency the visitor hands over the amount and receives
     * AMD, so it multiplies. Buying it they are asking what one unit costs, so
     * it divides. Getting this backwards would misstate every total on the page.
     */
    public function test_conversion_follows_the_intent(): void
    {
        $this->assertSame(362_000.0, $this->ranking->convert(1000, 362.0, RateIntent::SELL));
        $this->assertEqualsWithDelta(2.7548, $this->ranking->convert(1000, 363.0, RateIntent::BUY), 0.0001);
    }

    public function test_the_saving_is_what_the_best_rate_is_worth_over_the_worst(): void
    {
        $rates = $this->board([['best', 365.0, 370.0], ['worst', 360.0, 375.0]]);

        $market = $this->ranking->apply($rates, RateIntent::SELL, amount: 1000.0);

        // 1000 x 365 against 1000 x 360.
        $this->assertSame(5000.0, $market->saving);
    }

    /**
     * Most people arrive to read today's rates. A saving figure invented for
     * an amount nobody entered is a number the page cannot stand behind.
     */
    public function test_there_is_no_saving_until_an_amount_is_entered(): void
    {
        $market = $this->ranking->apply($this->board([['a', 365.0, 370.0], ['b', 360.0, 375.0]]), RateIntent::SELL);

        $this->assertNull($market->saving);
    }

    public function test_a_rate_older_than_a_day_is_stale(): void
    {
        $rates = $this->board([['fresh', 362.0, 367.0]]);
        $rates->first()->update(['scraped_at' => now()->subHours(2)]);

        $this->assertFalse($this->ranking->isStale($rates->first()->fresh()));

        $rates->first()->update(['scraped_at' => now()->subDays(2)]);
        $this->assertTrue($this->ranking->isStale($rates->first()->fresh()));
    }

    /** A rate we have never read is not a fresh one. */
    public function test_a_rate_with_no_reading_time_counts_as_stale(): void
    {
        $rates = $this->board([['unknown', 362.0, 367.0]]);
        $rates->first()->update(['scraped_at' => null]);

        $this->assertTrue($this->ranking->isStale($rates->first()->fresh()));
    }
}
