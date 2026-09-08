<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ExchangeOutcome;
use App\Enums\ExchangeResponseStatus;
use App\Enums\RateType;
use App\Exceptions\DomainException;
use App\Exceptions\ResourceNotFound;
use App\Http\Resources\Api\V1\ExchangeOfferResource;
use App\Models\CurrencyRate;
use App\Models\ExchangeQuoteResponse;
use App\Support\Decimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The office's side, reached with a token.
 *
 * Time-critical in a way travel is not: the office is being asked to hold a
 * rate for the next fifteen minutes to an hour, so the page tells them how
 * long is left and stops accepting once it has run out.
 */
class ExchangeOfficeController extends ApiController
{
    /**
     * What the office needs to quote.
     *
     * Their own posted rate is pre-filled, because the question being asked is
     * "will you beat this?" and making them look it up is asking them to do
     * work we have already done.
     */
    public function show(string $token): JsonResponse
    {
        $response = $this->responseFor($token);
        $request = $response->exchangeQuoteRequest;

        $posted = CurrencyRate::query()
            ->where('organization_id', $response->organization_id)
            ->where('currency_id', $request->currency_id)
            ->where('rate_type', RateType::CASH)
            ->first();

        $postedRate = $posted === null
            ? null
            : ($request->isSelling() ? $posted->buy_rate : $posted->sell_rate);

        return response()->json([
            'data' => [
                'organization' => [
                    'slug' => $response->organization->slug,
                    'name' => $response->organization->name,
                ],
                'status' => $response->status->value,
                'request' => [
                    'code' => $request->public_code,
                    'currency' => $request->currency->code,
                    'amount' => Decimal::money($request->amount),
                    // Said from the office's point of view: the requester is
                    // selling, so the office is buying.
                    'office_side' => $request->isSelling() ? 'buying' : 'selling',
                    'preferred_city' => $request->preferred_city,
                    'notes' => $request->notes,
                    'expires_at' => $request->expires_at?->toIso8601String(),
                ],
                'your_posted_rate' => Decimal::rate($postedRate),
                'your_offer' => (new ExchangeOfferResource($response))->resolve(),
            ],
            'meta' => [
                'is_open' => $request->isOpen(),
                // Whole seconds. Carbon returns a float here, and a countdown is not
                // a place for six decimal places.
                'seconds_left' => max(0, (int) now()->diffInSeconds($request->expires_at, false)),
            ],
        ]);
    }

    /** Quote a rate. */
    public function store(Request $request, string $token): JsonResponse
    {
        $response = $this->responseFor($token);

        $this->assertStillOpen($response);

        $validated = $request->validate([
            'offered_rate' => ['required', 'numeric', 'gt:0', 'max:999999.9999'],
            'posted_rate' => ['nullable', 'numeric', 'gt:0', 'max:999999.9999'],
            'reply_text' => ['nullable', 'string', 'max:1000'],
        ]);

        $response->update([
            'offered_rate' => $validated['offered_rate'],
            'posted_rate' => $validated['posted_rate'] ?? $response->posted_rate,
            'reply_text' => $validated['reply_text'] ?? null,
            'status' => ExchangeResponseStatus::RESPONDED,
            'responded_at' => $response->responded_at ?? now(),
        ]);

        return response()->json([
            'data' => (new ExchangeOfferResource($response->fresh()->load(['organization', 'exchangeQuoteRequest'])))->resolve(),
        ]);
    }

    public function decline(string $token): JsonResponse
    {
        $response = $this->responseFor($token);

        $this->assertStillOpen($response);

        $response->update([
            'status' => ExchangeResponseStatus::DECLINED,
            'responded_at' => $response->responded_at ?? now(),
            'offered_rate' => null,
        ]);

        return response()->json([
            'data' => (new ExchangeOfferResource($response->fresh()->load(['organization', 'exchangeQuoteRequest'])))->resolve(),
        ]);
    }

    /**
     * What happened after the customer was told to come in.
     *
     * Reported by the office because they are the only ones who know. An
     * office whose accepted offers never complete is one whose quotes are not
     * real, and that is only visible if somebody asks.
     */
    public function outcome(Request $request, string $token): JsonResponse
    {
        $response = $this->responseFor($token);

        if (! $response->isAccepted()) {
            throw new DomainException(
                'OFFER_NOT_ACCEPTED',
                'Only an accepted offer has an outcome.',
                status: 409,
            );
        }

        $validated = $request->validate([
            'outcome' => ['required', Rule::in(ExchangeOutcome::values())],
        ]);

        $response->update([
            'outcome' => $validated['outcome'],
            'outcome_at' => now(),
        ]);

        return response()->json([
            'data' => (new ExchangeOfferResource($response->fresh()->load(['organization', 'exchangeQuoteRequest'])))->resolve(),
        ]);
    }

    private function responseFor(string $token): ExchangeQuoteResponse
    {
        $response = ExchangeQuoteResponse::query()
            ->with(['organization', 'exchangeQuoteRequest.currency'])
            ->where('response_token', $token)
            ->first();

        if ($response === null) {
            throw new ResourceNotFound('RESPONSE_NOT_FOUND', 'This link is not valid.');
        }

        return $response;
    }

    /**
     * An office is holding a rate for minutes, not days. Quoting into a
     * request that has closed would have them holding a price nobody can take.
     */
    private function assertStillOpen(ExchangeQuoteResponse $response): void
    {
        if (! $response->exchangeQuoteRequest->isOpen()) {
            throw new DomainException(
                'REQUEST_CLOSED',
                'This request has closed.',
                status: 409,
            );
        }
    }
}
