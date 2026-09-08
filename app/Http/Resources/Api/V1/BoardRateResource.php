<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Rates\Data\RateIntent;
use App\Domain\Rates\Services\RateRanking;
use App\Models\Branch;
use App\Models\CurrencyRate;
use App\Support\Decimal;
use Illuminate\Http\Request;

/**
 * A rate as the board shows it.
 *
 * Extends the plain RateResource contract with the three things that only mean
 * anything in the context of a whole board: where this rate ranks in the
 * market, how far away the nearest branch is, and what the visitor's amount
 * comes to here. None of it is presentation - there are no labels, no classes
 * and no formatting decisions, just the numbers a client needs to lay a board
 * out however it likes.
 *
 * @property CurrencyRate $resource
 */
class BoardRateResource extends RateResource
{
    public function __construct(
        CurrencyRate $resource,
        private readonly RateIntent $intent,
        private readonly ?float $amount = null,
        private readonly ?RateRanking $ranking = null,
    ) {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $ranking = $this->ranking ?? app(RateRanking::class);
        $rate = $this->resource;

        return [
            ...parent::toArray($request),

            // Rank in the market, not on the page. Equal rates share a rank.
            'rank' => $rate->rank ?? null,

            // When this rate last actually moved, as opposed to when it was
            // last read. Null means it has not been seen to change since we
            // started recording, which is not the same as never having changed.
            'changed_at' => $rate->changed_at
                ? \Illuminate\Support\Carbon::parse($rate->changed_at)->toIso8601String()
                : null,

            'is_stale' => $ranking->isStale($rate),

            'distance_km' => $rate->distance_km ?? null,

            // Only present when a single branch is identifiable - see
            // RateBoardQuery::withNearestBranch().
            'branch' => $this->branch($rate->nearest_branch ?? null),

            // What the visitor's amount comes to at this rate. Null unless
            // they entered one.
            'converted' => $this->amount === null
                ? null
                : Decimal::money($ranking->convert($this->amount, (float) $rate->{$this->intent->column()}, $this->intent)),
        ];
    }

    /** @return array<string, mixed>|null */
    private function branch(?Branch $branch): ?array
    {
        if ($branch === null) {
            return null;
        }

        return [
            'name' => $branch->name,
            'address' => $branch->address,
            'city' => $branch->city,
            'latitude' => $branch->latitude,
            'longitude' => $branch->longitude,
            // Three states, not two: open, shut, and no hours on file.
            'is_open' => $branch->isOpenAt(),
            'hours_today' => $branch->hours()->on(now()),
            'directions_url' => $branch->directionsUrl(),
        ];
    }
}
