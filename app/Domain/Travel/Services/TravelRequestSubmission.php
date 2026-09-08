<?php

namespace App\Domain\Travel\Services;

use App\Domain\Travel\Data\TripPreferences;
use App\Enums\QuoteRequestStatus;
use App\Exceptions\DomainException;
use App\Models\QuoteRequest;
use App\Models\User;

/**
 * Filing a travel request.
 *
 * The two checks here happen before the row is written, on purpose. Taking
 * somebody's details and then telling them nobody covers their destination is
 * worse than telling them first, and filing a second identical request a
 * traveller has forgotten they already sent fans it out to the same agencies
 * twice under their name.
 */
class TravelRequestSubmission
{
    public function __construct(private readonly TravelPartnerMatching $partners) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{request: QuoteRequest, partners: int, duplicate: bool}
     */
    public function submit(array $input, ?User $user): array
    {
        $request = $this->build($input, $user);

        if ($existing = $this->existingOpenRequest($request, $user)) {
            // Not an error - they are trying to do something reasonable and
            // it is already done. Hand back the request they already have.
            return ['request' => $existing, 'partners' => 0, 'duplicate' => true];
        }

        $partnerCount = $this->partners->countForRequest($request);

        if ($partnerCount === 0) {
            throw new DomainException(
                'NO_PARTNERS_FOR_DESTINATION',
                'No agency is currently taking requests for this trip.',
                status: 422,
            );
        }

        $request->save();

        return ['request' => $request, 'partners' => $partnerCount, 'duplicate' => false];
    }

    /** @param array<string, mixed> $input */
    private function build(array $input, ?User $user): QuoteRequest
    {
        $destinations = array_values($input['destination_countries'] ?? []);
        $children = (int) ($input['children'] ?? 0);

        $request = new QuoteRequest([
            'user_id' => $user?->id,
            // An account supplies its own name and address; a guest's are the
            // only contact details there are.
            'guest_name' => $user ? null : ($input['guest_name'] ?? null),
            'guest_email' => $user ? null : ($input['guest_email'] ?? null),
            'locale' => $input['locale'] ?? 'hy',

            'departure_location' => $input['departure_location'] ?? null,
            'open_to_suggestions' => (bool) ($input['open_to_suggestions'] ?? false),
            'hotel_name' => $input['hotel_name'] ?? null,

            'check_in' => $input['check_in'],
            'check_out' => $input['check_out'],
            'date_flexibility' => $input['date_flexibility'] ?? null,

            'adults' => (int) $input['adults'],
            'children' => $children,
            'child_ages' => array_map('intval', array_values($input['child_ages'] ?? [])),

            'flight_preference' => $input['flight_preference'] ?? TripPreferences::FLIGHT_FLEXIBLE,
            'hotel_preference' => $input['hotel_preference'] ?? TripPreferences::HOTEL_ANY,
            'meal_preference' => $input['meal_preference'] ?? TripPreferences::MEAL_ANY,
            // array_values so a partially-unchecked set of boxes is stored as
            // a JSON list rather than an object with gappy numeric keys.
            'priorities' => array_values($input['priorities'] ?? []),
            'insurance' => (bool) ($input['insurance'] ?? false),

            'notes' => $input['notes'] ?? null,
            'budget_currency' => $input['budget_currency'] ?? 'AMD',

            'status' => QuoteRequestStatus::SUBMITTED,
            'expires_at' => now()->addDays(TripPreferences::OPEN_FOR_DAYS),
        ]);

        [$min, $max] = $this->budgetRange($input);
        $request->budget_min_amd = $min;
        $request->budget_max_amd = $max;

        $request->setDestinations($destinations);

        return $request;
    }

    /**
     * A band picked from a list, or an explicit range if one was given.
     *
     * The band is the normal path: nobody has a single figure in mind, and
     * asking for one gets a made-up answer that then filters out agencies who
     * would have quoted.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ?float, 1: ?float}
     */
    private function budgetRange(array $input): array
    {
        if (isset($input['budget_band']) && isset(TripPreferences::BUDGET_BANDS[$input['budget_band']])) {
            [$min, $max] = TripPreferences::BUDGET_BANDS[$input['budget_band']];

            return [$min === null ? null : (float) $min, $max === null ? null : (float) $max];
        }

        return [
            isset($input['budget_min_amd']) ? (float) $input['budget_min_amd'] : null,
            isset($input['budget_max_amd']) ? (float) $input['budget_max_amd'] : null,
        ];
    }

    /**
     * A request the same person already has open for the same trip.
     *
     * Matched on destination and dates rather than on every field: somebody
     * who resubmits after changing their meal preference is not asking a new
     * question, and sending it again puts the same trip in front of the same
     * agencies twice under their name.
     */
    private function existingOpenRequest(QuoteRequest $candidate, ?User $user): ?QuoteRequest
    {
        return QuoteRequest::query()
            ->open()
            ->when(
                $user !== null,
                fn ($query) => $query->where('user_id', $user->id),
                fn ($query) => $query->whereNull('user_id')->where('guest_email', $candidate->guest_email),
            )
            ->where('destination_country', $candidate->destination_country)
            ->whereDate('check_in', $candidate->check_in)
            ->whereDate('check_out', $candidate->check_out)
            ->latest('id')
            ->first();
    }
}
