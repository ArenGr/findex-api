<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Rates\Services\MarketRateService;
use App\Http\Resources\Api\V1\RateResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarketController extends ApiController
{
    public function __construct(private readonly MarketRateService $market) {}

    /** Who leads each side right now. */
    public function best(Request $request): JsonResponse
    {
        $currency = $this->currency((string) $request->query('currency', 'USD'));
        $type = $this->rateType($request);

        $best = $this->market->best($currency, $type);

        return response()->json([
            'data' => [
                'highest_buy' => $best['highest_buy'] ? (new RateResource($best['highest_buy']))->resolve() : null,
                'lowest_sell' => $best['lowest_sell'] ? (new RateResource($best['lowest_sell']))->resolve() : null,
            ],
            'meta' => ['currency' => $currency->code, 'rate_type' => $type->value],
        ]);
    }

    /** What the middle of the market looks like. */
    public function average(Request $request): JsonResponse
    {
        $currency = $this->currency((string) $request->query('currency', 'USD'));
        $type = $this->rateType($request);

        return response()->json([
            'data' => $this->market->average($currency, $type),
            'meta' => ['currency' => $currency->code, 'rate_type' => $type->value],
        ]);
    }

    /** The daily midpoint over a window. */
    public function history(Request $request): JsonResponse
    {
        $currency = $this->currency((string) $request->query('currency', 'USD'));
        $type = $this->rateType($request);
        $days = max(1, min(365, (int) $request->query('days', 30)));

        return response()->json([
            'data' => $this->market->history($currency, $type, $days)->all(),
            'meta' => ['currency' => $currency->code, 'rate_type' => $type->value, 'days' => $days],
        ]);
    }
}
