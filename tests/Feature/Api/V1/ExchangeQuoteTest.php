<?php

namespace Tests\Feature\Api\V1;

use App\Enums\OrganizationType;
use App\Enums\RateType;
use App\Jobs\SendExchangeRequestToOffices;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\ExchangeQuoteRequest;
use App\Models\ExchangeQuoteResponse;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ExchangeQuoteTest extends TestCase
{
    use RefreshDatabase;

    private Currency $usd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usd = Currency::factory()->create(['code' => 'USD', 'sort_order' => 1]);
    }

    /** An exchange office quoting cash in this currency. */
    private function office(string $slug = 'office', float $buy = 380, float $sell = 385): Organization
    {
        $organization = Organization::factory()->type(OrganizationType::EXCHANGE)
            ->create(['slug' => $slug, 'name' => ucfirst($slug), 'telegram_chat_id' => '1']);

        CurrencyRate::factory()->quoting($buy, $sell)->create([
            'organization_id' => $organization->id,
            'currency_id' => $this->usd->id,
            'rate_type' => RateType::CASH,
        ]);

        return $organization;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'currency_code' => 'USD',
            'amount' => 5000,
            'rate_field' => ExchangeQuoteRequest::SELLING_FOREIGN,
            'guest_email' => 'aram@example.com',
        ], $overrides);
    }

    // --- filing -------------------------------------------------------------

    public function test_a_guest_can_ask_offices_to_beat_their_board(): void
    {
        Queue::fake();
        $this->office();

        $response = $this->postJson('/api/v1/exchange/requests', $this->payload())->assertCreated();

        $response->assertJsonPath('meta.offices_contacted', 1)
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.direction', 'selling')
            ->assertJsonPath('data.is_open', true);

        $this->assertNotEmpty($response->json('meta.access_token'));
        Queue::assertPushed(SendExchangeRequestToOffices::class);
    }

    /** The code is what somebody reads out at a counter. */
    public function test_a_request_carries_a_short_spoken_code(): void
    {
        $this->office();

        $code = $this->postJson('/api/v1/exchange/requests', $this->payload())->json('data.code');

        $this->assertMatchesRegularExpression('/^EX-[BCDFGHJKLMNPQRSTVWXYZ23456789]{6}$/', $code);
    }

    /**
     * Below the bar the transaction is not worth renegotiating for, and
     * sending it anyway teaches offices to ignore the channel.
     */
    public function test_a_small_request_is_refused_before_anything_is_stored(): void
    {
        $this->office();

        $this->postJson('/api/v1/exchange/requests', $this->payload(['amount' => 50]))
            ->assertStatus(422)
            ->assertJsonPath('code', 'BELOW_MINIMUM')
            ->assertJsonPath('context.minimum', 1000);

        $this->assertSame(0, ExchangeQuoteRequest::count());
    }

    public function test_a_currency_nobody_is_quoting_is_refused(): void
    {
        Currency::factory()->create(['code' => 'GEL', 'sort_order' => 2]);
        $this->office();

        $this->postJson('/api/v1/exchange/requests', $this->payload(['currency_code' => 'GEL', 'amount' => 5000]))
            ->assertStatus(422)
            ->assertJsonPath('code', 'NO_OFFICES_FOR_REQUEST');
    }

    /** A bank's counter rate is set centrally; a branch cannot renegotiate it. */
    public function test_banks_are_not_asked(): void
    {
        $bank = Organization::factory()->type(OrganizationType::BANK)
            ->create(['telegram_chat_id' => '1']);
        CurrencyRate::factory()->create([
            'organization_id' => $bank->id, 'currency_id' => $this->usd->id, 'rate_type' => RateType::CASH,
        ]);

        $this->postJson('/api/v1/exchange/requests', $this->payload())
            ->assertStatus(422)
            ->assertJsonPath('code', 'NO_OFFICES_FOR_REQUEST');
    }

    public function test_the_options_endpoint_offers_only_currencies_somebody_is_quoting(): void
    {
        Currency::factory()->create(['code' => 'EUR', 'sort_order' => 2]);
        $this->office();

        $data = $this->getJson('/api/v1/exchange/options')->assertOk()->json('data');

        $this->assertSame(['USD'], array_column($data['currencies'], 'code'));
        $this->assertSame(1000, $data['currencies'][0]['minimum']);
    }

    // --- the office's side --------------------------------------------------

    public function test_the_office_sees_its_own_posted_rate_prefilled(): void
    {
        $office = $this->office('office', buy: 380, sell: 385);
        $request = ExchangeQuoteRequest::factory()->create(['currency_id' => $this->usd->id]);
        $response = ExchangeQuoteResponse::factory()->create([
            'exchange_quote_request_id' => $request->id,
            'organization_id' => $office->id,
        ]);

        $this->getJson("/api/v1/exchange/respond/{$response->response_token}")
            ->assertOk()
            // The requester is selling, so the office is buying - its buy_rate.
            ->assertJsonPath('data.your_posted_rate', '380.0000')
            ->assertJsonPath('data.request.office_side', 'buying');
    }

    public function test_an_office_can_quote_a_better_rate(): void
    {
        $response = ExchangeQuoteResponse::factory()->create([
            'exchange_quote_request_id' => ExchangeQuoteRequest::factory()->create(['currency_id' => $this->usd->id])->id,
        ]);

        $this->postJson("/api/v1/exchange/respond/{$response->response_token}", [
            'offered_rate' => 383.5,
            'posted_rate' => 380,
            'reply_text' => 'Come before six.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'responded')
            ->assertJsonPath('data.offered_rate', '383.5000')
            // Selling: a higher offer is better, so the improvement is positive.
            ->assertJsonPath('data.improvement', '3.5000');
    }

    /** Buying foreign currency, a *lower* offer is the better one. */
    public function test_the_improvement_flips_when_the_requester_is_buying(): void
    {
        $request = ExchangeQuoteRequest::factory()->buying()->create(['currency_id' => $this->usd->id]);
        $response = ExchangeQuoteResponse::factory()->create(['exchange_quote_request_id' => $request->id]);

        $this->postJson("/api/v1/exchange/respond/{$response->response_token}", [
            'offered_rate' => 383,
            'posted_rate' => 385,
        ])->assertOk()->assertJsonPath('data.improvement', '2.0000');
    }

    public function test_an_office_can_decline(): void
    {
        $response = ExchangeQuoteResponse::factory()->create([
            'exchange_quote_request_id' => ExchangeQuoteRequest::factory()->create(['currency_id' => $this->usd->id])->id,
        ]);

        $this->postJson("/api/v1/exchange/respond/{$response->response_token}/decline")
            ->assertOk()
            ->assertJsonPath('data.status', 'declined')
            ->assertJsonPath('data.offered_rate', null);
    }

    /** Quoting into a closed request would hold a price nobody can take. */
    public function test_an_expired_request_takes_no_quotes(): void
    {
        $request = ExchangeQuoteRequest::factory()->expired()->create(['currency_id' => $this->usd->id]);
        $response = ExchangeQuoteResponse::factory()->create(['exchange_quote_request_id' => $request->id]);

        $this->postJson("/api/v1/exchange/respond/{$response->response_token}", ['offered_rate' => 383])
            ->assertStatus(409)
            ->assertJsonPath('code', 'REQUEST_CLOSED');
    }

    // --- comparing and accepting --------------------------------------------

    /**
     * Best is not highest. Selling the largest number wins; buying the
     * smallest does - the same asymmetry the rate board turns on.
     */
    public function test_offers_are_ordered_best_first_for_the_direction(): void
    {
        $request = ExchangeQuoteRequest::factory()->create(['currency_id' => $this->usd->id]);

        foreach ([['a', 381.0], ['b', 384.0], ['c', 382.0]] as [$letter, $rate]) {
            ExchangeQuoteResponse::factory()->quoted($rate)->create([
                'exchange_quote_request_id' => $request->id,
                'offer_letter' => strtoupper($letter),
            ]);
        }

        $letters = array_column(
            $this->getJson("/api/v1/exchange/requests/{$request->id}?token={$request->access_token}")
                ->assertOk()->json('meta.offers'),
            'letter',
        );

        $this->assertSame(['B', 'C', 'A'], $letters);
    }

    public function test_the_order_reverses_when_buying(): void
    {
        $request = ExchangeQuoteRequest::factory()->buying()->create(['currency_id' => $this->usd->id]);

        foreach ([['A', 388.0], ['B', 384.0]] as [$letter, $rate]) {
            ExchangeQuoteResponse::factory()->quoted($rate)->create([
                'exchange_quote_request_id' => $request->id, 'offer_letter' => $letter,
            ]);
        }

        $letters = array_column(
            $this->getJson("/api/v1/exchange/requests/{$request->id}?token={$request->access_token}")->json('meta.offers'),
            'letter',
        );

        $this->assertSame(['B', 'A'], $letters);
    }

    /**
     * An office bidding against "B" is bidding against the market; one bidding
     * against a named competitor is bidding against a signboard.
     */
    public function test_an_office_is_a_letter_until_its_offer_is_accepted(): void
    {
        $request = ExchangeQuoteRequest::factory()->create(['currency_id' => $this->usd->id]);
        $office = $this->office('secret-office');
        $response = ExchangeQuoteResponse::factory()->quoted(383.0)->create([
            'exchange_quote_request_id' => $request->id,
            'organization_id' => $office->id,
        ]);

        $before = $this->getJson("/api/v1/exchange/requests/{$request->id}?token={$request->access_token}")
            ->assertOk();

        $before->assertJsonPath('meta.offers.0.organization', null);
        $this->assertStringNotContainsString('secret-office', json_encode($before->json()));

        $this->postJson("/api/v1/exchange/requests/{$request->id}/offers/{$response->id}/accept?token={$request->access_token}")
            ->assertOk()
            ->assertJsonPath('data.organization.slug', 'secret-office');
    }

    public function test_the_total_is_worked_out_for_the_whole_amount(): void
    {
        $request = ExchangeQuoteRequest::factory()->create([
            'currency_id' => $this->usd->id, 'amount' => 5000,
        ]);
        ExchangeQuoteResponse::factory()->quoted(383.0)->create(['exchange_quote_request_id' => $request->id]);

        $this->getJson("/api/v1/exchange/requests/{$request->id}?token={$request->access_token}")
            ->assertOk()
            ->assertJsonPath('meta.offers.0.total_amd', '1915000.00');
    }

    /** Accepting closes it - the other offices stop holding a rate. */
    public function test_accepting_closes_the_request(): void
    {
        $request = ExchangeQuoteRequest::factory()->create(['currency_id' => $this->usd->id]);
        $chosen = ExchangeQuoteResponse::factory()->quoted(383.0)->create(['exchange_quote_request_id' => $request->id]);
        $other = ExchangeQuoteResponse::factory()->create(['exchange_quote_request_id' => $request->id]);

        $this->postJson("/api/v1/exchange/requests/{$request->id}/offers/{$chosen->id}/accept?token={$request->access_token}")
            ->assertOk();

        $this->assertFalse($request->fresh()->isOpen());

        // And the office that had not answered can no longer quote into it.
        $this->postJson("/api/v1/exchange/respond/{$other->response_token}", ['offered_rate' => 999])
            ->assertStatus(409);
    }

    public function test_an_office_that_has_not_quoted_cannot_be_accepted(): void
    {
        $request = ExchangeQuoteRequest::factory()->create(['currency_id' => $this->usd->id]);
        $silent = ExchangeQuoteResponse::factory()->create(['exchange_quote_request_id' => $request->id]);

        $this->postJson("/api/v1/exchange/requests/{$request->id}/offers/{$silent->id}/accept?token={$request->access_token}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'OFFER_NOT_QUOTED');
    }

    /** A valid token for one request must not reach an offer on another. */
    public function test_an_offer_from_another_request_cannot_be_accepted(): void
    {
        $mine = ExchangeQuoteRequest::factory()->create(['currency_id' => $this->usd->id]);
        $theirs = ExchangeQuoteResponse::factory()->quoted(390.0)->create();

        $this->postJson("/api/v1/exchange/requests/{$mine->id}/offers/{$theirs->id}/accept?token={$mine->access_token}")
            ->assertNotFound();
    }

    public function test_a_request_needs_its_token_or_its_owner(): void
    {
        $request = ExchangeQuoteRequest::factory()->create(['currency_id' => $this->usd->id]);

        $this->getJson("/api/v1/exchange/requests/{$request->id}")->assertNotFound();
        $this->getJson("/api/v1/exchange/requests/{$request->id}?token=wrong")->assertNotFound();
        $this->getJson("/api/v1/exchange/requests/{$request->id}?token={$request->access_token}")->assertOk();
    }

    public function test_a_requester_can_cancel(): void
    {
        $request = ExchangeQuoteRequest::factory()->create(['currency_id' => $this->usd->id]);

        $this->postJson("/api/v1/exchange/requests/{$request->id}/cancel?token={$request->access_token}")
            ->assertOk()
            ->assertJsonPath('data.is_open', false);
    }

    // --- outcome ------------------------------------------------------------

    /** An office whose accepted offers never complete has quotes that are not real. */
    public function test_an_office_reports_what_happened_after_acceptance(): void
    {
        $request = ExchangeQuoteRequest::factory()->create(['currency_id' => $this->usd->id]);
        $response = ExchangeQuoteResponse::factory()->quoted(383.0)->create(['exchange_quote_request_id' => $request->id]);

        $this->postJson("/api/v1/exchange/requests/{$request->id}/offers/{$response->id}/accept?token={$request->access_token}")
            ->assertOk();

        $this->postJson("/api/v1/exchange/respond/{$response->response_token}/outcome", ['outcome' => 'no_show'])
            ->assertOk()
            ->assertJsonPath('data.outcome', 'no_show');
    }

    public function test_only_an_accepted_offer_has_an_outcome(): void
    {
        $response = ExchangeQuoteResponse::factory()->quoted(383.0)->create([
            'exchange_quote_request_id' => ExchangeQuoteRequest::factory()->create(['currency_id' => $this->usd->id])->id,
        ]);

        $this->postJson("/api/v1/exchange/respond/{$response->response_token}/outcome", ['outcome' => 'completed'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'OFFER_NOT_ACCEPTED');
    }
}
