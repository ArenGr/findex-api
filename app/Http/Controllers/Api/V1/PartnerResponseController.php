<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Travel\Services\TravelOfferSubmission;
use App\Exceptions\DomainException;
use App\Exceptions\ResourceNotFound;
use App\Http\Requests\Api\V1\SubmitTravelOfferRequest;
use App\Http\Resources\Api\V1\QuoteRequestResource;
use App\Http\Resources\Api\V1\QuoteResponseResource;
use App\Models\QuoteResponse;
use Illuminate\Http\JsonResponse;

/**
 * The agency's side, reached with a token and no account.
 *
 * Agencies are small businesses whose staff change; requiring an account
 * before they can answer a lead is how a marketplace ends up with leads nobody
 * answers. The token is long, random, scoped to one request and one agency,
 * and does not expire on its own - it stops working when the request closes.
 */
class PartnerResponseController extends ApiController
{
    public function __construct(private readonly TravelOfferSubmission $submission) {}

    /**
     * What an agency needs to quote.
     *
     * GET /api/v1/travel/respond/{token}
     *
     * The trip, and nothing identifying the traveller. An agency decides
     * whether to quote on the destination, the dates and the party - not on
     * who is asking - and handing over a name and an address before they have
     * offered anything would make this a lead-selling business rather than a
     * comparison one.
     */
    public function show(string $token): JsonResponse
    {
        $response = $this->responseFor($token);

        // Recorded once. "Seen but not answered" is a different fact from
        // "not seen", and the reminder logic needs to tell them apart.
        if ($response->viewed_at === null) {
            $response->forceFill(['viewed_at' => now()])->save();
        }

        $trip = $response->quoteRequest;

        return response()->json([
            'data' => [
                'organization' => [
                    'slug' => $response->organization->slug,
                    'name' => $response->organization->name,
                ],
                'status' => $response->status->value,
                'trip' => collect((new QuoteRequestResource($trip))->resolve())
                    // The traveller's own name is theirs until they choose an
                    // offer and make contact.
                    ->except(['requester_name'])->all(),
                'offer' => (new QuoteResponseResource($response->load('suggestions')))->resolve(),
            ],
            'meta' => [
                'is_open' => $trip->isOpen(),
                'closes_at' => $trip->expires_at?->toIso8601String(),
                'max_suggestions' => QuoteResponse::MAX_SUGGESTIONS,
                'currencies' => QuoteResponse::CURRENCIES,
            ],
        ]);
    }

    /**
     * Quote, or revise a quote.
     *
     * POST /api/v1/travel/respond/{token}
     */
    public function store(SubmitTravelOfferRequest $request, string $token): JsonResponse
    {
        $response = $this->responseFor($token);

        $this->assertStillOpen($response);

        $updated = $this->submission->submit($response, $request->validated());

        return response()->json([
            'data' => (new QuoteResponseResource($updated->load('organization')))->resolve(),
        ]);
    }

    /**
     * Look, and say no.
     *
     * A traveller who can see that four agencies read the request and two
     * declined knows the market answered. "Nothing yet" does not tell them
     * that, and is the state that makes people give up on a marketplace.
     */
    public function decline(string $token): JsonResponse
    {
        $response = $this->responseFor($token);

        $this->assertStillOpen($response);

        return response()->json([
            'data' => (new QuoteResponseResource(
                $this->submission->decline($response)->load(['organization', 'suggestions'])
            ))->resolve(),
        ]);
    }

    private function responseFor(string $token): QuoteResponse
    {
        $response = QuoteResponse::query()
            ->with(['organization', 'quoteRequest', 'suggestions'])
            ->where('response_token', $token)
            ->first();

        if ($response === null) {
            throw new ResourceNotFound('RESPONSE_NOT_FOUND', 'This link is not valid.');
        }

        return $response;
    }

    /**
     * A request that has closed takes no more offers.
     *
     * Said plainly rather than accepted and discarded: an agency that spent
     * ten minutes pricing a trip deserves to know it arrived too late, not to
     * think it was received.
     */
    private function assertStillOpen(QuoteResponse $response): void
    {
        if (! $response->quoteRequest->isOpen()) {
            throw new DomainException(
                'REQUEST_CLOSED',
                'This request has closed and is no longer taking offers.',
                status: 409,
            );
        }
    }
}
