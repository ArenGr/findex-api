<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Insurance\Data\MarketQuoteDetails;
use App\Domain\Insurance\Data\QuoteIdentity;
use App\Domain\Insurance\Services\AutoInsuranceQuoting;
use App\Domain\Insurance\Services\QuoteInputRejected;
use App\Enums\OrganizationType;
use App\Exceptions\DomainException;
use App\Http\Requests\Api\V1\StoreAutoInsuranceRequest;
use App\Http\Resources\Api\V1\AutoInsuranceQuoteResource;
use App\Models\AutoInsuranceQuote;
use App\Models\AutoInsuranceRequest;
use App\Models\Organization;
use App\Support\Decimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AutoInsuranceController extends ApiController
{
    public function __construct(private readonly AutoInsuranceQuoting $quoting) {}

    public function options(): JsonResponse
    {
        return response()->json([
            'data' => [
                'contract_terms' => AutoInsuranceRequest::CONTRACT_TERMS,
                'insurers' => Organization::query()->active()
                    ->where('type', OrganizationType::INSURANCE)
                    ->orderBy('name')
                    ->get(['slug', 'name'])
                    ->map(fn (Organization $insurer) => [
                        'slug' => $insurer->slug, 'name' => $insurer->name,
                    ])->all(),
            ],
            'meta' => [
                // So the form can say so up front rather than taking a plate,
                // an ID and a bank account and then failing.
                'pricing_available' => $this->quoting->isAvailable(),
            ],
        ]);
    }

    /**
     * Price a vehicle across every insurer.
     *
     * Synchronous, deliberately - see AutoInsuranceQuoting. The identifiers
     * this carries must not reach a queue payload.
     */
    public function store(StoreAutoInsuranceRequest $request): JsonResponse
    {
        if (! $this->quoting->isAvailable()) {
            throw new DomainException(
                'PRICING_UNAVAILABLE',
                'We cannot price insurance right now. Please try again later.',
                status: 503,
            );
        }

        $user = $request->user();
        $validated = $request->validated();

        $identity = new QuoteIdentity(
            plateNumber: $validated['vehicle_plate'],
            idNumber: $validated['owner_id_number'],
        );

        $details = new MarketQuoteDetails(
            phone: $validated['market_phone'],
            email: $validated['market_email'],
            bankAccountNumber: $validated['market_bank_account'],
        );

        try {
            /*
             * Wrapped so identifiers an insurer refuses leave nothing behind:
             * without this a mistyped ID number would still have created the
             * request row before the upstream rejected it.
             */
            $insuranceRequest = DB::transaction(function () use ($user, $validated, $identity, $details) {
                $insuranceRequest = AutoInsuranceRequest::create([
                    'user_id' => $user?->id,
                    'guest_name' => $user ? null : ($validated['guest_name'] ?? null),
                    'guest_email' => $user ? null : ($validated['guest_email'] ?? null),
                    'locale' => $validated['locale'] ?? 'hy',
                    'vehicle_plate' => $validated['vehicle_plate'],
                    // Not asked for: the intake is plate, ID and term, and the
                    // column is not nullable, so it is fixed rather than
                    // collected.
                    'owner_type' => 'individual',
                    'contract_term_months' => $validated['contract_term_months'],
                ]);

                $this->quoting->quote($insuranceRequest, $identity, $details);

                return $insuranceRequest;
            });
        } catch (QuoteInputRejected $rejected) {
            // The upstream's own wording, which is more specific than anything
            // written here and may be about any of several fields.
            throw new DomainException('QUOTE_INPUT_REJECTED', $rejected->getMessage(), status: 422);
        }

        return response()->json([
            'data' => $this->present($insuranceRequest),
            'meta' => ['access_token' => $user === null ? $insuranceRequest->access_token : null],
        ], 201);
    }

    public function show(Request $request, AutoInsuranceRequest $autoInsuranceRequest): JsonResponse
    {
        $this->authorizeAccess($request, $autoInsuranceRequest);

        return response()->json(['data' => $this->present($autoInsuranceRequest)]);
    }

    /**
     * "This is the one I want."
     *
     * Not a purchase - the policy is bought from the insurer - just an
     * expression of interest, which is the most this can honestly claim to be.
     */
    public function markInterested(
        Request $request,
        AutoInsuranceRequest $autoInsuranceRequest,
        AutoInsuranceQuote $quote,
    ): JsonResponse {
        $this->authorizeAccess($request, $autoInsuranceRequest);

        abort_unless($quote->auto_insurance_request_id === $autoInsuranceRequest->id, 404);

        if (! $quote->isQuoted()) {
            throw new DomainException(
                'QUOTE_NOT_PRICED',
                'That insurer did not price this vehicle.',
                status: 409,
            );
        }

        $quote->update(['interested_at' => now()]);

        return response()->json([
            'data' => (new AutoInsuranceQuoteResource($quote->fresh()->load('organization')))->resolve(),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(AutoInsuranceRequest $insuranceRequest): array
    {
        $quotes = $insuranceRequest->quotes()->with('organization')->get();
        $priced = $quotes->filter(fn (AutoInsuranceQuote $quote) => $quote->isQuoted())
            ->sortBy(fn (AutoInsuranceQuote $quote) => (float) $quote->premium_amount)
            ->values();

        return [
            'id' => $insuranceRequest->id,
            'vehicle_plate' => $insuranceRequest->vehicle_plate,
            'contract_term_months' => $insuranceRequest->contract_term_months,
            'created_at' => $insuranceRequest->created_at?->toIso8601String(),

            // Cheapest first. Compulsory cover is the same product whoever
            // writes it, so price really is the comparison.
            'quotes' => $priced->map(fn ($quote) => (new AutoInsuranceQuoteResource($quote))->resolve())->all(),

            // Kept visible rather than dropped: "one insurer would not price
            // this" is worth saying.
            'declined' => $quotes->reject(fn ($quote) => $quote->isQuoted())
                ->map(fn ($quote) => [
                    'organization' => ['slug' => $quote->organization->slug, 'name' => $quote->organization->name],
                ])->values()->all(),

            'cheapest' => $priced->isEmpty() ? null : Decimal::money($priced->first()->premium_amount),
        ];
    }

    private function authorizeAccess(Request $request, AutoInsuranceRequest $insuranceRequest): void
    {
        $user = $request->user();

        if ($user !== null && $insuranceRequest->user_id === $user->id) {
            return;
        }

        $token = $request->query('token') ?? $request->header('X-Request-Token');

        if (is_string($token) && hash_equals($insuranceRequest->access_token, $token)) {
            return;
        }

        abort(404);
    }
}
