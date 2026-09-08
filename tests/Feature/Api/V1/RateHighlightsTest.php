<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RateType;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RateHighlightsTest extends TestCase
{
    use RefreshDatabase;

    private function currency(string $code, int $order): Currency
    {
        return Currency::factory()->create(['code' => $code, 'name' => $code, 'sort_order' => $order]);
    }

    private function quote(Currency $currency, string $slug, float $buy, float $sell, RateType $type = RateType::CASH): CurrencyRate
    {
        return CurrencyRate::factory()->quoting($buy, $sell)->create([
            'organization_id' => Organization::factory()->create(['slug' => $slug, 'name' => ucfirst($slug)]),
            'currency_id' => $currency->id,
            'rate_type' => $type,
        ]);
    }

    public function test_it_carries_the_leading_currencies_in_display_order(): void
    {
        foreach ([['USD', 1], ['EUR', 2], ['GBP', 3], ['CHF', 4]] as [$code, $order]) {
            $this->quote($this->currency($code, $order), "bank-{$code}", 362.0, 367.0);
        }

        $codes = array_column(
            array_column($this->getJson('/api/v1/rates/highlights')->assertOk()->json('data'), 'currency'),
            'code',
        );

        // Three by default - the teaser's length, not the whole board.
        $this->assertSame(['USD', 'EUR', 'GBP'], $codes);
    }

    /**
     * A currency with no rates is skipped rather than filling one of the three
     * slots with an empty panel.
     */
    public function test_a_currency_with_no_rates_does_not_take_a_slot(): void
    {
        $this->quote($this->currency('USD', 1), 'a', 362.0, 367.0);
        $this->currency('EUR', 2); // no rates at all
        $this->quote($this->currency('GBP', 3), 'b', 490.0, 500.0);
        $this->quote($this->currency('CHF', 4), 'c', 400.0, 410.0);

        $codes = array_column(
            array_column($this->getJson('/api/v1/rates/highlights')->json('data'), 'currency'),
            'code',
        );

        $this->assertSame(['USD', 'GBP', 'CHF'], $codes);
    }

    public function test_it_ranks_by_the_cheapest_rate_to_buy_by_default(): void
    {
        $usd = $this->currency('USD', 1);
        $this->quote($usd, 'expensive', 362.0, 370.0);
        $this->quote($usd, 'cheapest', 355.0, 364.0);

        $response = $this->getJson('/api/v1/rates/highlights')->assertOk();

        $response->assertJsonPath('meta.intent', 'buy')
            ->assertJsonPath('data.0.rates.cash.0.organization.slug', 'cheapest')
            ->assertJsonPath('data.0.rates.cash.0.rank', 1);
    }

    public function test_the_intent_can_be_flipped_so_it_agrees_with_the_board(): void
    {
        $usd = $this->currency('USD', 1);
        $this->quote($usd, 'best-to-sell-to', 365.0, 375.0);
        $this->quote($usd, 'cheapest-to-buy', 355.0, 364.0);

        $this->getJson('/api/v1/rates/highlights?intent=sell')
            ->assertOk()
            ->assertJsonPath('meta.intent', 'sell')
            ->assertJsonPath('data.0.rates.cash.0.organization.slug', 'best-to-sell-to');
    }

    /**
     * Rank is computed across every organization quoting the currency and
     * then cut to the teaser's length, so a rank shown here means the same
     * thing it means on the board.
     */
    public function test_ranks_are_computed_before_the_list_is_shortened(): void
    {
        $usd = $this->currency('USD', 1);
        foreach (range(1, 8) as $i) {
            $this->quote($usd, "bank-{$i}", 360.0, 364.0 + $i);
        }

        $rows = $this->getJson('/api/v1/rates/highlights?limit=3')->assertOk()->json('data.0.rates.cash');

        $this->assertCount(3, $rows);
        $this->assertSame([1, 2, 3], array_column($rows, 'rank'));
    }

    public function test_it_offers_only_rate_types_that_have_rows(): void
    {
        $usd = $this->currency('USD', 1);
        $this->quote($usd, 'a', 362.0, 367.0, RateType::CASH);
        $this->quote($usd, 'b', 361.0, 366.0, RateType::CARD);

        $response = $this->getJson('/api/v1/rates/highlights')->assertOk();

        $this->assertSame(['cash', 'card'], $response->json('data.0.rate_types'));
        $this->assertSame(['cash', 'card'], array_keys($response->json('data.0.rates')));
    }

    /** Not a counter anyone can walk up to, so not in a list of places to go. */
    public function test_the_central_bank_reference_rate_is_never_listed(): void
    {
        $usd = $this->currency('USD', 1);
        $this->quote($usd, 'bank', 362.0, 367.0, RateType::CASH);
        $this->quote($usd, 'cba', 363.85, 363.85, RateType::CENTRAL_BANK);

        $response = $this->getJson('/api/v1/rates/highlights')->assertOk();

        $this->assertNotContains('central_bank', $response->json('data.0.rate_types'));
    }

    public function test_it_hides_rates_from_inactive_organizations(): void
    {
        $usd = $this->currency('USD', 1);
        CurrencyRate::factory()->quoting(362.0, 367.0)->create([
            'organization_id' => Organization::factory()->inactive(),
            'currency_id' => $usd->id,
        ]);

        $this->getJson('/api/v1/rates/highlights')->assertOk()->assertJsonPath('data', []);
    }

    /**
     * The old implementation ran one query per currency per rate type and
     * discarded most of the results. This reads the candidates once.
     */
    public function test_it_reads_the_rates_in_a_single_query(): void
    {
        foreach ([['USD', 1], ['EUR', 2], ['GBP', 3]] as [$code, $order]) {
            $currency = $this->currency($code, $order);
            foreach (RateType::transactable() as $type) {
                $this->quote($currency, "bank-{$code}-{$type->value}", 362.0, 367.0, $type);
            }
        }

        DB::enableQueryLog();
        $this->getJson('/api/v1/rates/highlights')->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Currencies, the rates, and the eager loads - not one per currency
        // crossed with each of five rate types.
        $this->assertLessThanOrEqual(5, $queries, "Expected a handful of queries, ran {$queries}.");
    }

    public function test_an_empty_market_is_an_empty_list_not_an_error(): void
    {
        $this->currency('USD', 1);

        $this->getJson('/api/v1/rates/highlights')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.currencies', 0);
    }
}
