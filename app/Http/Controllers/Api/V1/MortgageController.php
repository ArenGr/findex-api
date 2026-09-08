<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Mortgages\Data\RankedMortgage;
use App\Domain\Mortgages\Services\MortgageComparison;
use App\Domain\Mortgages\Services\MortgageMarket;
use App\Http\Requests\Api\V1\MortgageComparisonRequest;
use App\Http\Resources\Api\V1\RankedMortgageResource;
use App\Models\MortgageOffer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class MortgageController extends ApiController
{
    public function __construct(
        private readonly MortgageComparison $comparison,
        private readonly MortgageMarket $market,
    ) {}

    /**
     * Mortgage offers ranked against a borrower's scenario.
     *
     * GET /api/v1/mortgages?amount=30000000&term_months=240&down_payment_percent=30
     *
     * The ranking lives here rather than in the page, which is the whole
     * point: the old site ranked in PHP for its benchmark and again in
     * JavaScript for the live table, with two different rule sets that
     * disagreed about what "cheapest" meant. A round trip per scenario change
     * is a small price for one answer.
     */
    public function index(MortgageComparisonRequest $request): JsonResponse
    {
        $scenario = $request->scenario();

        $offers = $this->offers();
        $result = $this->comparison->rank($offers, $scenario, $request->bestPerOrganization());

        return response()->json([
            'data' => array_map(
                fn (RankedMortgage $row) => (new RankedMortgageResource($row))->resolve(),
                $result['ranked'],
            ),

            'meta' => [
                'scenario' => $scenario->toArray(),

                // What the borrower is actually borrowing, after the deposit.
                // Derived here so the page and the ranker cannot disagree
                // about it.
                'loan_amount' => $scenario->downPaymentPercent === null
                    ? $scenario->amount
                    : round($scenario->amount * (1 - $scenario->downPaymentPercent / 100), 2),

                'ranked_count' => count($result['ranked']),
                // Offers with no rate collected, listed separately rather than
                // ranked on a number that does not exist.
                'incomplete_count' => count($result['incomplete']),
                // "Eleven more you do not qualify for" tells a borrower the
                // filter is working; eleven rows they cannot have does not.
                'ineligible_count' => $result['ineligible'],

                'benchmark' => $this->market->benchmark(
                    $offers->filter(fn (MortgageOffer $offer) => $offer->category === $scenario->category
                        && $offer->currency === $scenario->currency)
                ),

                // Every (currency, category) pair that has offers, so a client
                // never offers a cohort with nothing behind it.
                'cohorts' => collect($this->market->overview($offers))
                    ->map(fn (array $row) => [
                        'currency' => $row['currency'],
                        'category' => $row['category'],
                        'offers' => $row['offers'],
                    ])->all(),
            ],
        ]);
    }

    /**
     * The market context tier: a headline benchmark and one row per product.
     *
     * GET /api/v1/mortgages/market
     *
     * Separate from the ranking because it does not depend on the borrower -
     * it is the same for everybody, changes once a day, and is what makes an
     * individual rate readable as cheap or dear.
     */
    public function market(): JsonResponse
    {
        $offers = $this->offers();

        $standard = \App\Domain\Mortgages\Data\MortgageScenario::standard();

        return response()->json([
            'data' => [
                'benchmark' => $this->market->benchmark(
                    $offers->filter(fn (MortgageOffer $offer) => $offer->category === $standard->category
                        && $offer->currency === $standard->currency)
                ),
                'overview' => $this->market->overview($offers),
            ],
            'meta' => [
                'default_scenario' => $standard->toArray(),
            ],
        ]);
    }

    /** @return Collection<int, MortgageOffer> */
    private function offers(): Collection
    {
        return MortgageOffer::query()
            ->with('organization')
            ->fromActiveOrganizations()
            ->get();
    }
}
