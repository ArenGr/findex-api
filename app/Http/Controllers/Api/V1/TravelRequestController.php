<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Travel\Data\TripPreferences;
use App\Domain\Travel\Services\TravelPartnerMatching;
use App\Domain\Travel\Services\TravelRequestSubmission;
use App\Exceptions\DomainException;
use App\Http\Requests\Api\V1\StoreTravelRequestRequest;
use App\Enums\QuoteRequestStatus;
use App\Http\Resources\Api\V1\QuoteRequestResource;
use App\Http\Resources\Api\V1\QuoteResponseResource;
use App\Jobs\SendTravelRequestToPartners;
use App\Models\QuoteSuggestion;
use App\Models\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\Intl\Countries;

class TravelRequestController extends ApiController
{
    public function __construct(
        private readonly TravelRequestSubmission $submission,
        private readonly TravelPartnerMatching $partners,
    ) {}

    /**
     * Everything the request form is built from.
     *
     * Published rather than hard-coded in the frontend because these are
     * domain vocabulary, not presentation: the same lists decide what
     * validation accepts and what a partner notification says, and a form
     * offering an option the API rejects is the way those drift apart.
     */
    public function options(Request $request): JsonResponse
    {
        $locale = (string) $request->query('locale', 'en');
        $served = $this->partners->servedCountries();

        return response()->json([
            'data' => [
                // Every country, for the destination picker - somebody may ask
                // to go anywhere.
                'countries' => collect(Countries::getNames($locale))
                    ->map(fn (string $name, string $code) => [
                        'code' => $code,
                        'name' => $name,
                        // Regional indicator pair, so a flag needs no image.
                        'flag' => mb_chr(127462 + (ord($code[0]) - 65)).mb_chr(127462 + (ord($code[1]) - 65)),
                        // Whether an agency is actually taking requests for it
                        // right now, so the form can say so before somebody
                        // fills in three steps.
                        'is_served' => in_array($code, $served, true),
                    ])
                    ->sortBy('name')
                    ->values()
                    ->all(),

                'featured_destinations' => TripPreferences::FEATURED_DESTINATIONS,
                'served_destinations' => $served,

                'flight_preferences' => TripPreferences::FLIGHT_PREFERENCES,
                'hotel_preferences' => TripPreferences::HOTEL_PREFERENCES,
                'meal_preferences' => TripPreferences::MEAL_PREFERENCES,
                'priorities' => TripPreferences::PRIORITIES,
                'date_flexibility' => TripPreferences::DATE_FLEXIBILITY_OPTIONS,
                'budget_bands' => collect(TripPreferences::BUDGET_BANDS)
                    ->map(fn (array $band, string $key) => [
                        'key' => $key,
                        'min_amd' => $band[0],
                        'max_amd' => $band[1],
                    ])->values()->all(),
                'budget_currencies' => TripPreferences::BUDGET_CURRENCIES,
            ],

            'meta' => [
                'max_destinations' => TripPreferences::MAX_DESTINATIONS,
                'max_priorities' => TripPreferences::MAX_PRIORITIES,
                'max_children' => TripPreferences::MAX_CHILDREN,
                'max_child_age' => TripPreferences::MAX_CHILD_AGE,
                'max_adults' => TripPreferences::MAX_ADULTS,
                'open_for_days' => TripPreferences::OPEN_FOR_DAYS,
            ],
        ]);
    }

    /**
     * File a request.
     *
     * POST /api/v1/travel/requests
     *
     * Open to guests, as it has to be: somebody planning one holiday is not
     * going to make an account first.
     */
    public function store(StoreTravelRequestRequest $request): JsonResponse
    {
        $user = $request->user();

        if ($user !== null && ! $user->hasVerifiedEmail()) {
            throw new DomainException(
                'EMAIL_NOT_VERIFIED',
                'Confirm your email address before sending a request.',
                status: 403,
            );
        }

        $result = $this->submission->submit($request->validated(), $user);
        $trip = $result['request'];

        // Only for a request that was actually filed. A duplicate is one the
        // agencies already have, and sending it again would put the same trip
        // in front of them twice under the same person's name.
        if (! $result['duplicate']) {
            SendTravelRequestToPartners::dispatch($trip);
        }

        return response()->json([
            'data' => (new QuoteRequestResource($trip))->resolve(),
            'meta' => [
                'partners_contacted' => $result['partners'],
                // They already had this open. Not an error, and the page says
                // so rather than pretending a second one was filed.
                'duplicate' => $result['duplicate'],
                /*
                 * How a guest gets back to this. Returned once, on the
                 * response to their own submission, and never again by any
                 * other endpoint - it is the key to the request.
                 */
                'access_token' => $user === null ? $trip->access_token : null,
            ],
        ], $result['duplicate'] ? 200 : 201);
    }

    /**
     * One request, for whoever owns it.
     *
     * The owning account, or anybody holding the token that was issued when it
     * was filed. Guests have no account to authenticate with, so the token is
     * the only proof there is - which is why it is long, random, and scoped to
     * this one request.
     */
    public function show(Request $request, QuoteRequest $quoteRequest): JsonResponse
    {
        $this->authorizeAccess($request, $quoteRequest);

        $quoteRequest->load([
            'responses' => fn ($query) => $query->with(['organization', 'suggestions']),
        ]);

        $responses = $quoteRequest->responses;
        $answered = $responses->where('status', \App\Enums\QuoteResponseStatus::RESPONDED);

        return response()->json([
            'data' => (new QuoteRequestResource($quoteRequest))->resolve(),
            'meta' => [
                'offers_available' => $answered->isNotEmpty(),
                /*
                 * What the market did, not just what came back. A traveller
                 * looking at two offers is told that six agencies were asked
                 * and one declined - which is the difference between "the
                 * market answered" and "nothing is happening".
                 */
                'progress' => [
                    'contacted' => $responses->count(),
                    /*
                     * Anyone who opened the link, plus anyone who answered -
                     * an agency that quoted has obviously seen the request,
                     * and it may have answered from the dashboard inbox
                     * rather than from the link at all. Counting only the
                     * link would report "seen by one, answered by two",
                     * which reads as a bug.
                     */
                    'viewed' => $responses->filter(
                        fn ($response) => $response->viewed_at !== null || $response->responded_at !== null
                    )->count(),
                    'answered' => $answered->count(),
                    'declined' => $responses->where('status', \App\Enums\QuoteResponseStatus::DECLINED)->count(),
                ],
            ],
        ]);
    }

    /**
     * The offers, ranked cheapest first.
     *
     * GET /api/v1/travel/requests/{id}/offers
     *
     * Every option every agency put forward, flattened - a traveller is
     * choosing between holidays, not between agencies, and grouping by agency
     * would make them compare four lists instead of one.
     */
    public function offers(Request $request, QuoteRequest $quoteRequest): JsonResponse
    {
        $this->authorizeAccess($request, $quoteRequest);

        $responses = $quoteRequest->responses()
            ->answered()
            ->with(['organization', 'suggestions'])
            ->get();

        $offers = $responses
            ->flatMap(fn ($response) => $response->suggestions->map(fn ($suggestion) => [
                ...(new \App\Http\Resources\Api\V1\QuoteSuggestionResource($suggestion))->resolve(),
                'organization' => [
                    'slug' => $response->organization->slug,
                    'name' => $response->organization->name,
                ],
                'response_id' => $response->id,
                'reply_text' => $response->reply_text,
                'valid_until' => $response->valid_until?->toIso8601String(),
                'has_expired' => $response->hasExpired(),
                'contact' => array_filter([
                    'phone' => $response->contact_phone,
                    'whatsapp' => $response->contact_whatsapp,
                    'telegram' => $response->contact_telegram,
                    'instagram' => $response->contact_instagram,
                ]),
            ]))
            /*
             * Cheapest first, but an expired offer sinks below every live one
             * whatever its price - the cheapest holiday nobody will honour is
             * not the cheapest holiday.
             */
            ->sortBy(fn (array $offer) => [$offer['has_expired'] ? 1 : 0, (float) $offer['price_amount']])
            ->values();

        return response()->json([
            'data' => $offers->all(),
            'meta' => [
                'count' => $offers->count(),
                'agencies' => $responses->count(),
                'currencies' => $offers->pluck('price_currency')->unique()->values()->all(),
                'is_open' => $quoteRequest->isOpen(),
                'selected_id' => $offers->firstWhere('is_selected', true)['id'] ?? null,
            ],
        ]);
    }

    /**
     * "This is the one."
     *
     * Selecting does not close the request or hide the others: a traveller
     * who has picked may still want to see what they turned down, and one who
     * changes their mind should not have to file again.
     */
    public function select(Request $request, QuoteRequest $quoteRequest, QuoteSuggestion $suggestion): JsonResponse
    {
        $this->authorizeAccess($request, $quoteRequest);

        // The suggestion has to belong to this request. Without the check a
        // valid token for one trip could mark an offer on another.
        $ownsIt = $quoteRequest->responses()
            ->whereKey($suggestion->quote_response_id)
            ->exists();

        abort_unless($ownsIt, 404);

        if (! $quoteRequest->isOpen()) {
            throw new DomainException(
                'REQUEST_CLOSED',
                'This request has closed.',
                status: 409,
            );
        }

        // One selection at a time. Choosing again moves the mark rather than
        // adding a second.
        QuoteSuggestion::whereIn(
            'quote_response_id',
            $quoteRequest->responses()->select('id'),
        )->update(['selected_at' => null]);

        $suggestion->update(['selected_at' => now()]);

        return response()->json([
            'data' => (new \App\Http\Resources\Api\V1\QuoteSuggestionResource($suggestion->fresh()))->resolve(),
        ]);
    }

    /**
     * Ending a request early - they have booked, or are no longer going.
     *
     * The same outcome as letting the clock run out, and it stops agencies
     * spending time pricing a trip that is settled.
     */
    public function close(Request $request, QuoteRequest $quoteRequest): JsonResponse
    {
        $this->authorizeAccess($request, $quoteRequest);

        $quoteRequest->update(['status' => QuoteRequestStatus::CLOSED]);

        return response()->json([
            'data' => (new QuoteRequestResource($quoteRequest->fresh()))->resolve(),
        ]);
    }

    private function authorizeAccess(Request $request, QuoteRequest $quoteRequest): void
    {
        $user = $request->user();

        if ($user !== null && $quoteRequest->user_id === $user->id) {
            return;
        }

        $token = $request->query('token') ?? $request->header('X-Request-Token');

        // hash_equals, not ===: a token compared with a short-circuiting
        // string compare leaks how much of it was right.
        if (is_string($token) && hash_equals($quoteRequest->access_token, $token)) {
            return;
        }

        // 404, not 403. Telling somebody a request exists but is not theirs
        // is more than they need to know.
        abort(404);
    }
}
