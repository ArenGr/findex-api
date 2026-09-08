<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Rates\Data\RateIntent;
use App\Domain\Rates\Data\RateSort;
use App\Domain\Rates\Services\MarketRateService;
use App\Domain\Rates\Services\RateQuery;
use App\Http\Resources\Api\V1\RateResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RateController extends ApiController
{
    public function __construct(
        private readonly RateQuery $rates,
        private readonly MarketRateService $market,
    ) {}

    /**
     * The board for one currency and transaction type.
     *
     * GET /api/v1/rates?currency=USD&type=cash&intent=sell&sort=best
     */
    public function index(Request $request): JsonResponse
    {
        $currency = $this->currency((string) $request->query('currency', 'USD'));
        $type = $this->rateType($request);
        $intent = RateIntent::fromRequest($request->query('intent'));
        $sort = RateSort::fromRequest($request->query('sort'));

        $rates = $this->rates->forCurrency($currency, $type, $intent, $sort);

        return response()->json([
            'data' => RateResource::collection($rates)->resolve(),
            'meta' => [
                'currency' => $currency->code,
                'rate_type' => $type->value,
                'intent' => $intent->value,
                'sort' => $sort->value,
                'count' => $rates->count(),
                // Only the types with rows behind them for this currency, so a
                // client never renders a filter that leads nowhere.
                'available_rate_types' => $this->rates->availableTypes($currency)
                    ->map(fn ($rateType) => $rateType->value)->all(),
            ],
        ]);
    }

    /**
     * Everything the per-currency landing page needs, in one request.
     *
     * GET /api/v1/rates/{code}
     *
     * A single endpoint rather than four, because this page is server-rendered
     * and each extra round trip is added to its time to first byte. It is
     * still domain data - the board, the leaders, the middle, the trend - and
     * carries nothing about how any of it is laid out.
     */
    public function show(Request $request, string $code): JsonResponse
    {
        $currency = $this->currency($code);
        $type = $this->rateType($request);
        $intent = RateIntent::fromRequest($request->query('intent'));

        $rates = $this->rates->forCurrency($currency, $type, $intent);
        $best = $this->market->best($currency, $type);

        return response()->json([
            'data' => [
                'currency' => [
                    'code' => $currency->code,
                    'name' => $currency->name,
                    'symbol' => $currency->symbol,
                ],
                'rates' => RateResource::collection($rates)->resolve(),
                'best' => [
                    'highest_buy' => $best['highest_buy']
                        ? (new RateResource($best['highest_buy']))->resolve()
                        : null,
                    'lowest_sell' => $best['lowest_sell']
                        ? (new RateResource($best['lowest_sell']))->resolve()
                        : null,
                ],
                'average' => $this->market->average($currency, $type),
                // The official published rate, shown as a reference line
                // rather than as a row anyone can act on.
                'central_bank' => ($reference = $this->rates->centralBankRate($currency))
                    ? (new RateResource($reference))->resolve()
                    : null,
                'history' => $this->market->history($currency, $type, 30)->all(),
            ],
            'meta' => [
                'rate_type' => $type->value,
                'intent' => $intent->value,
                'available_rate_types' => $this->rates->availableTypes($currency)
                    ->map(fn ($rateType) => $rateType->value)->all(),
                'updated_at' => $rates->max(fn ($rate) => $rate->scraped_at)?->toIso8601String(),
            ],
        ]);
    }
}
