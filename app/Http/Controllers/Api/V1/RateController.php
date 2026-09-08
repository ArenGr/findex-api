<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Rates\Data\RateIntent;
use App\Domain\Rates\Services\MarketRateService;
use App\Domain\Rates\Services\RateBoardQuery;
use App\Domain\Rates\Services\RateFilterOptions;
use App\Domain\Rates\Services\RateHighlights;
use App\Domain\Rates\Services\RateQuery;
use App\Domain\Rates\Services\RateRanking;
use App\Http\Requests\Api\V1\RateBoardRequest;
use App\Http\Resources\Api\V1\BoardRateResource;
use App\Http\Resources\Api\V1\RateResource;
use App\Support\Decimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RateController extends ApiController
{
    public function __construct(
        private readonly RateQuery $rates,
        private readonly MarketRateService $market,
        private readonly RateBoardQuery $board,
        private readonly RateRanking $ranking,
        private readonly RateFilterOptions $filterOptions,
        private readonly RateHighlights $highlights,
    ) {}

    /**
     * The rate board.
     *
     * GET /api/v1/rates?currency=USD&type=cash&intent=sell&sort=best&city=Yerevan
     *
     * Returns every matching rate ranked against the whole market, then pages
     * it. Ranking before paging is the point: the badge, the market summary
     * and the savings figure all claim to be about the market, and would
     * quietly become claims about ten rows if the database did the paging.
     */
    public function index(RateBoardRequest $request): JsonResponse
    {
        $currency = $this->currency((string) $request->query('currency', 'USD'));
        $type = $this->rateType($request);
        $filters = $request->filters($currency, $type);

        $rates = $this->board->get($filters);
        $market = $this->ranking->apply($rates, $filters->intent, $filters->amount);

        $perPage = (int) $request->query('per_page', RateBoardRequest::PER_PAGE);
        $page = max(1, (int) $request->query('page', 1));
        $paged = $rates->forPage($page, $perPage)->values();

        return response()->json([
            'data' => $paged
                ->map(fn ($rate) => (new BoardRateResource($rate, $filters->intent, $filters->amount, $this->ranking))->resolve())
                ->all(),

            'meta' => [
                'currency' => $currency->code,
                'rate_type' => $type->value,
                'intent' => $filters->intent->value,
                'sort' => $filters->sort->value,
                'direction' => $filters->direction->value,
                'amount' => Decimal::money($filters->amount),
                'is_narrowed' => $filters->isNarrowed(),

                // What the board says about the market, computed over every
                // matching row rather than the page above.
                'market' => $market->toArray(),

                'available_rate_types' => $this->rates->availableTypes($currency)
                    ->map(fn ($rateType) => $rateType->value)->all(),

                // Somewhere to go when this combination has no rows, so an
                // empty result is never a dead end.
                'suggested_rate_type' => $this->rates->suggestedType($currency, $type)?->value,

                // The official reference rate, kept out of the board itself -
                // it is not a counter anyone can walk up to.
                'central_bank' => ($reference = $this->rates->centralBankRate($currency))
                    ? (new RateResource($reference))->resolve()
                    : null,

                'updated_at' => $rates->max(fn ($rate) => $rate->scraped_at)?->toIso8601String(),
            ],

            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $rates->count(),
                'last_page' => max(1, (int) ceil($rates->count() / $perPage)),
            ],
        ]);
    }

    /**
     * The best few rates for the leading currencies.
     *
     * GET /api/v1/rates/highlights?intent=buy&currencies=3&limit=5
     *
     * A teaser: enough to answer "what are the rates today" at a glance, with
     * the full board one link away. The home page is the obvious caller, but
     * a mobile opening screen and a bot answering the same question want the
     * same thing, so it is domain data rather than a page payload.
     *
     * The intent defaults to buying foreign currency, which is what the old
     * home page ranked by. It is a parameter rather than a constant because
     * the board defaults the other way, and the two should be able to agree
     * once someone decides which default is right.
     */
    public function highlights(Request $request): JsonResponse
    {
        $intent = RateIntent::fromRequest($request->query('intent', 'buy'));
        $currencies = max(1, min(11, (int) $request->query('currencies', RateHighlights::DEFAULT_CURRENCIES)));
        $limit = max(1, min(20, (int) $request->query('limit', RateHighlights::DEFAULT_LIMIT)));

        $highlights = $this->highlights->build($intent, $currencies, $limit);

        return response()->json([
            'data' => array_map(fn (array $entry) => [
                ...$entry,
                'rates' => array_map(
                    fn ($rates) => $rates
                        ->map(fn ($rate) => (new BoardRateResource($rate, $intent, null, $this->ranking))->resolve())
                        ->all(),
                    $entry['rates'],
                ),
            ], $highlights),

            'meta' => [
                'intent' => $intent->value,
                'currencies' => count($highlights),
                'limit' => $limit,
            ],
        ]);
    }

    /**
     * What the board can be narrowed by.
     *
     * GET /api/v1/rates/filters?currency=USD
     *
     * Its own endpoint rather than folded into the board above: these lists
     * are the same for every visitor whatever they filtered by, they change
     * daily at most, and a client building the controls needs exactly this and
     * nothing else.
     */
    public function filters(Request $request): JsonResponse
    {
        $code = $request->query('currency');
        $currency = $code === null ? null : $this->currency((string) $code);

        return response()->json(['data' => $this->filterOptions->forCurrency($currency)]);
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
