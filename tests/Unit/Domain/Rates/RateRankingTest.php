<?php

namespace Tests\Unit\Domain\Rates;

use App\Domain\Rates\Data\RateIntent;
use App\Domain\Rates\Data\RateSort;
use App\Domain\Rates\Services\RateQuery;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The ranking rules, tested directly rather than through the endpoint.
 *
 * "Best" is the single most important product decision on the rate board, and
 * getting the direction backwards would send every visitor to the worst
 * available price while looking entirely plausible.
 */
class RateRankingTest extends TestCase
{
    use RefreshDatabase;

    private Currency $usd;

    private RateQuery $rates;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usd = Currency::factory()->create(['code' => 'USD']);
        $this->rates = app(RateQuery::class);
    }

    private function quote(string $slug, float $buy, float $sell): CurrencyRate
    {
        return CurrencyRate::factory()->quoting($buy, $sell)->create([
            'organization_id' => Organization::factory()->create(['slug' => $slug, 'name' => $slug]),
            'currency_id' => $this->usd->id,
        ]);
    }

    public function test_selling_currency_ranks_the_highest_buy_rate_first(): void
    {
        $this->quote('low', 360.0, 370.0);
        $this->quote('high', 365.0, 375.0);

        $ranked = $this->rates->forCurrency($this->usd, \App\Enums\RateType::CASH, RateIntent::SELL);

        $this->assertSame('high', $ranked->first()->organization->slug);
    }

    public function test_buying_currency_ranks_the_lowest_sell_rate_first(): void
    {
        $this->quote('expensive', 360.0, 375.0);
        $this->quote('cheap', 355.0, 368.0);

        $ranked = $this->rates->forCurrency($this->usd, \App\Enums\RateType::CASH, RateIntent::BUY);

        $this->assertSame('cheap', $ranked->first()->organization->slug);
    }

    public function test_the_intent_defaults_to_selling(): void
    {
        $this->assertSame(RateIntent::SELL, RateIntent::fromRequest(null));
        $this->assertSame(RateIntent::SELL, RateIntent::fromRequest('nonsense'));
        $this->assertSame(RateIntent::BUY, RateIntent::fromRequest('buy'));
    }

    public function test_sorting_by_spread_puts_the_narrowest_margin_first(): void
    {
        $this->quote('wide', 355.0, 375.0);
        $this->quote('narrow', 362.0, 364.0);

        $ranked = $this->rates->forCurrency($this->usd, \App\Enums\RateType::CASH, RateIntent::SELL, RateSort::SPREAD);

        $this->assertSame('narrow', $ranked->first()->organization->slug);
    }

    /**
     * A rate with no reading time is not a fresh one. Sorting nulls first
     * would put the least trustworthy rows at the top of a "most recent" list.
     */
    public function test_sorting_by_freshness_puts_unknown_timestamps_last(): void
    {
        $this->quote('stale', 360.0, 370.0)->update(['scraped_at' => now()->subDays(3)]);
        $this->quote('unknown', 360.0, 370.0)->update(['scraped_at' => null]);
        $this->quote('fresh', 360.0, 370.0)->update(['scraped_at' => now()]);

        $ranked = $this->rates->forCurrency($this->usd, \App\Enums\RateType::CASH, RateIntent::SELL, RateSort::UPDATED);

        $this->assertSame(['fresh', 'stale', 'unknown'], $ranked->pluck('organization.slug')->all());
    }

    public function test_an_unknown_sort_falls_back_to_best_rather_than_erroring(): void
    {
        $this->assertSame(RateSort::BEST, RateSort::fromRequest('distance'));
        $this->assertSame(RateSort::BEST, RateSort::fromRequest(null));
    }
}
