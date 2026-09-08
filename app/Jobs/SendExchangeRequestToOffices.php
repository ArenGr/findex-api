<?php

namespace App\Jobs;

use App\Domain\Exchange\Services\ExchangePartnerMatching;
use App\Domain\Travel\Notifications\PartnerNotifier;
use App\Models\ExchangeQuoteRequest;
use App\Models\ExchangeQuoteResponse;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendExchangeRequestToOffices implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public ExchangeQuoteRequest $request) {}

    public function backoff(): array
    {
        return [5, 15, 30];
    }

    /**
     * Fans the request out and gives each office a letter.
     *
     * Letters rather than names while the requester decides: an office quoting
     * against a competitor by name would be bidding against a signboard rather
     * than against the market. Only the offer they accept names who made it.
     *
     * Unlike travel this is time-critical - the office is holding a rate for
     * fifteen minutes to an hour - so the backoff is short.
     */
    public function handle(ExchangePartnerMatching $matching, PartnerNotifier $notifier): void
    {
        $offices = $matching->forRequest($this->request);
        $letter = 'A';

        foreach ($offices as $office) {
            $response = ExchangeQuoteResponse::firstOrCreate(
                [
                    'exchange_quote_request_id' => $this->request->id,
                    'organization_id' => $office->id,
                ],
                ['offer_letter' => $letter],
            );

            $letter++;

            if (! $response->wasRecentlyCreated) {
                continue;
            }

            Log::info('Exchange request sent to office', [
                'exchange_quote_request_id' => $this->request->id,
                'organization_id' => $office->id,
                'offer_letter' => $response->offer_letter,
            ]);
        }
    }
}
