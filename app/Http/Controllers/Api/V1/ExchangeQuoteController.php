<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Exchange\Services\ExchangePartnerMatching;
use App\Domain\Exchange\Services\ExchangeRequestSubmission;
use App\Enums\ExchangeResponseStatus;
use App\Exceptions\DomainException;
use App\Http\Requests\Api\V1\StoreExchangeRequestRequest;
use App\Http\Resources\Api\V1\ExchangeOfferResource;
use App\Http\Resources\Api\V1\ExchangeRequestResource;
use App\Jobs\SendExchangeRequestToOffices;
use App\Models\Branch;
use App\Models\ExchangeQuoteRequest;
use App\Models\ExchangeQuoteResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The requester's side: ask offices to beat their board, then pick one.
 *
 * Unlike travel this is measured in minutes. An office is holding a rate
 * against a market that moves during the day, so a request expires within the
 * hour and an accepted offer is something somebody walks in and transacts.
 */
class ExchangeQuoteController extends ApiController
{
    public function __construct(
        private readonly ExchangeRequestSubmission $submission,
        private readonly ExchangePartnerMatching $partners,
    ) {}

    /** What the request form is built from. */
    public function options(): JsonResponse
    {
        return response()->json([
            'data' => [
                // Only currencies at least one reachable office is quoting -
                // offering one nobody deals in takes somebody's details for a
                // question that cannot be answered.
                'currencies' => collect($this->partners->availableCurrencies())
                    ->map(fn (string $code) => [
                        'code' => $code,
                        'minimum' => config('exchange-quotes.minimum_amounts')[$code] ?? null,
                    ])->all(),

                'cities' => Branch::query()->active()
                    ->whereNotNull('city')->where('city', '!=', '')
                    ->distinct()->orderBy('city')->pluck('city')->all(),

                'valid_for' => array_keys(config('exchange-quotes.valid_for_minutes')),
                'directions' => ExchangeQuoteRequest::RATE_FIELDS,
            ],
            'meta' => [
                'default_valid_for' => config('exchange-quotes.default_valid_for'),
            ],
        ]);
    }

    public function store(StoreExchangeRequestRequest $request): JsonResponse
    {
        $user = $request->user();

        if ($user !== null && ! $user->hasVerifiedEmail()) {
            throw new DomainException(
                'EMAIL_NOT_VERIFIED',
                'Confirm your email address before asking for a rate.',
                status: 403,
            );
        }

        $result = $this->submission->submit($request->validated(), $user);
        $exchangeRequest = $result['request'];

        SendExchangeRequestToOffices::dispatch($exchangeRequest);

        return response()->json([
            'data' => (new ExchangeRequestResource($exchangeRequest->load('currency')))->resolve(),
            'meta' => [
                'offices_contacted' => $result['partners'],
                'access_token' => $user === null ? $exchangeRequest->access_token : null,
            ],
        ], 201);
    }

    /** The request and whatever has come back so far. */
    public function show(Request $request, ExchangeQuoteRequest $exchangeQuoteRequest): JsonResponse
    {
        $this->authorizeAccess($request, $exchangeQuoteRequest);

        $responses = $exchangeQuoteRequest->responses()
            ->with('organization')
            ->get();

        $quoted = $responses->filter(fn (ExchangeQuoteResponse $response) => $response->hasQuoted());

        /*
         * Best first, which is not the same as highest. Selling foreign
         * currency the largest number wins; buying it the smallest does - the
         * same asymmetry the rate board turns on.
         */
        $ordered = $exchangeQuoteRequest->isSelling()
            ? $quoted->sortByDesc(fn ($response) => (float) $response->offered_rate)
            : $quoted->sortBy(fn ($response) => (float) $response->offered_rate);

        return response()->json([
            'data' => (new ExchangeRequestResource($exchangeQuoteRequest->load('currency')))->resolve(),
            'meta' => [
                'offers' => $ordered->values()
                    ->map(fn ($response) => (new ExchangeOfferResource($response))->resolve())
                    ->all(),
                'progress' => [
                    'contacted' => $responses->count(),
                    'quoted' => $quoted->count(),
                    'declined' => $responses->where('status', ExchangeResponseStatus::DECLINED)->count(),
                ],
                'accepted_id' => $responses->firstWhere('status', ExchangeResponseStatus::ACCEPTED)?->id,
            ],
        ]);
    }

    /**
     * Take one.
     *
     * Accepting closes the request: the other offices were holding a rate for
     * a few minutes and are entitled to be told it is over, and a requester
     * cannot transact two of these at once anyway.
     */
    public function accept(
        Request $request,
        ExchangeQuoteRequest $exchangeQuoteRequest,
        ExchangeQuoteResponse $response,
    ): JsonResponse {
        $this->authorizeAccess($request, $exchangeQuoteRequest);

        abort_unless($response->exchange_quote_request_id === $exchangeQuoteRequest->id, 404);

        if (! $exchangeQuoteRequest->isOpen()) {
            throw new DomainException(
                'REQUEST_CLOSED',
                'This request has closed - the offers behind it are no longer being held.',
                status: 409,
            );
        }

        if (! $response->hasQuoted()) {
            throw new DomainException(
                'OFFER_NOT_QUOTED',
                'That office has not made an offer.',
                status: 409,
            );
        }

        $response->update([
            'status' => ExchangeResponseStatus::ACCEPTED,
            'accepted_at' => now(),
        ]);

        return response()->json([
            'data' => (new ExchangeOfferResource($response->fresh()->load(['organization', 'exchangeQuoteRequest'])))->resolve(),
        ]);
    }

    public function cancel(Request $request, ExchangeQuoteRequest $exchangeQuoteRequest): JsonResponse
    {
        $this->authorizeAccess($request, $exchangeQuoteRequest);

        // Expiring it is how a request closes; there is no separate state,
        // and an office checking its link gets the same answer either way.
        $exchangeQuoteRequest->update(['expires_at' => now()]);

        return response()->json([
            'data' => (new ExchangeRequestResource($exchangeQuoteRequest->fresh()->load('currency')))->resolve(),
        ]);
    }

    private function authorizeAccess(Request $request, ExchangeQuoteRequest $exchangeRequest): void
    {
        $user = $request->user();

        if ($user !== null && $exchangeRequest->user_id === $user->id) {
            return;
        }

        $token = $request->query('token') ?? $request->header('X-Request-Token');

        if (is_string($token) && hash_equals($exchangeRequest->access_token, $token)) {
            return;
        }

        abort(404);
    }
}
