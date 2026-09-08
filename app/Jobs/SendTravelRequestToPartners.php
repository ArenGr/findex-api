<?php

namespace App\Jobs;

use App\Domain\Travel\Notifications\PartnerNotifier;
use App\Domain\Travel\Services\TravelPartnerMatching;
use App\Models\Organization;
use App\Models\QuoteRequest;
use App\Models\QuoteResponse;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendTravelRequestToPartners implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public QuoteRequest $quoteRequest) {}

    /** Backing off rather than hammering a channel that is already struggling. */
    public function backoff(): array
    {
        return [10, 30, 60];
    }

    /**
     * Matching is business logic and happens here whatever the channel.
     *
     * The response row and its token are written before any notification is
     * attempted, so an agency can answer from a link even if every delivery
     * attempt failed. firstOrCreate rather than create: a retry of this job
     * must reuse the response it already made, or an agency gets two links to
     * the same request and a traveller gets the same offer twice.
     */
    public function handle(TravelPartnerMatching $matching, PartnerNotifier $notifier): void
    {
        $partners = $matching->forRequest($this->quoteRequest);

        foreach ($partners as $partner) {
            $response = QuoteResponse::firstOrCreate(
                [
                    'quote_request_id' => $this->quoteRequest->id,
                    'organization_id' => $partner->id,
                ],
            );

            $response->setRelation('organization', $partner);
            $response->setRelation('quoteRequest', $this->quoteRequest);

            if (! $notifier->notify($response)) {
                /*
                 * Usually because the agency has no connected chat, which is
                 * an ordinary way to work rather than a misconfiguration -
                 * they read the dashboard inbox instead. Worth a log line so a
                 * channel that has genuinely broken is visible, not worth
                 * failing the job over.
                 */
                Log::warning('Travel partner was not notified', [
                    'quote_request_id' => $this->quoteRequest->id,
                    'organization_id' => $partner->id,
                ]);
            }
        }
    }
}
