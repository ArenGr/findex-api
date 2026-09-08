<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Travel\Data\TripPreferences;
use App\Domain\Travel\Services\TravelPartnerMatching;
use App\Domain\Travel\Services\TravelRequestSubmission;
use App\Exceptions\DomainException;
use App\Http\Requests\Api\V1\StoreTravelRequestRequest;
use App\Http\Resources\Api\V1\QuoteRequestResource;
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

        return response()->json([
            'data' => (new QuoteRequestResource($quoteRequest))->resolve(),
            'meta' => [
                // Offers are the next step of this migration; the page reads
                // this rather than assuming, so it starts working when they
                // land without a frontend change.
                'offers_available' => false,
            ],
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
