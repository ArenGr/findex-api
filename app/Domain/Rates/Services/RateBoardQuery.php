<?php

namespace App\Domain\Rates\Services;

use App\Domain\Rates\Data\RateFilters;
use App\Domain\Rates\Data\RateSort;
use App\Models\Branch;
use App\Models\CurrencyRate;
use App\Models\CurrencyRateHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The filtered, ordered board.
 *
 * Returns every matching row rather than one page of them. The most any
 * currency and type has ever had is fourteen, and the page is ranked, averaged
 * and badged against the whole market - paging in SQL would quietly make "the
 * best rate" mean "the best rate on this page". Paging happens after ranking,
 * in the controller.
 */
class RateBoardQuery
{
    /**
     * @return Collection<int, CurrencyRate>
     */
    public function get(RateFilters $filters): Collection
    {
        $rates = $this->baseQuery($filters)->get();

        $rates = $this->withNearestBranch($rates, $filters);
        $rates = $this->withLastChanged($rates);
        $rates = $this->applySearch($rates, $filters);

        return $this->sort($rates, $filters);
    }

    private function baseQuery(RateFilters $filters): Builder
    {
        return CurrencyRate::query()
            ->with([
                'currency',
                // Branches are loaded inside the organization constraint
                // rather than as a separate with('organization.branches'):
                // declared afterwards, the nested form replaces the constraint
                // on 'organization' instead of adding to it.
                'organization' => fn ($query) => $query->with('branches'),
            ])
            ->where('currency_id', $filters->currency->id)
            ->where('rate_type', $filters->type)
            ->fromActiveOrganizations()
            ->when($filters->organizationType, fn ($query, $type) => $query->whereHas(
                'organization', fn ($organization) => $organization->where('type', $type)
            ))
            ->when($filters->organizationSlug, fn ($query, $slug) => $query->whereHas(
                'organization', fn ($organization) => $organization->where('slug', $slug)
            ))
            // Rates are not tied to a branch, so a city filter really means
            // "organizations with a branch in that city".
            ->when($filters->city, fn ($query, $city) => $query->whereHas(
                'organization.branches',
                fn ($branches) => $branches->active()->where('city', $city)
            ))
            ->when($filters->openNow, fn ($query) => $query->whereIn(
                'organization_id', $this->organizationsOpenNow()
            ));
    }

    /**
     * Organizations with at least one branch open right now.
     *
     * Evaluated in PHP rather than in SQL: the hours are a JSON column, the
     * dataset is a couple of dozen rows, and a JSON predicate would have to be
     * written once for MySQL and once for SQLite.
     *
     * Branches with no hours on file are excluded rather than assumed open.
     * "Open now" is a promise that someone is standing behind a counter, and
     * it should not be made on a guess.
     *
     * @return array<int, int>
     */
    private function organizationsOpenNow(): array
    {
        return Branch::query()
            ->active()
            ->whereNotNull('opening_hours')
            ->get()
            ->filter(fn (Branch $branch) => $branch->isOpenAt() === true)
            ->pluck('organization_id')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * A rate belongs to an organization, but you walk to a branch - and most
     * organizations here have more than one.
     *
     * A branch is attached only when a single one is identifiable: the nearest
     * once a location has been shared, the only one, or the only one in the
     * selected city. Guessing otherwise sends someone across town.
     *
     * @param  Collection<int, CurrencyRate>  $rates
     * @return Collection<int, CurrencyRate>
     */
    private function withNearestBranch(Collection $rates, RateFilters $filters): Collection
    {
        foreach ($rates as $rate) {
            $branches = $rate->organization->branches
                ->filter(fn (Branch $branch) => $branch->is_active);

            if ($filters->hasLocation()) {
                // sortBy, not min(): the branch that won is the one to send
                // people to, and a distance alone does not say which it was.
                $nearest = $branches
                    ->map(fn (Branch $branch) => [
                        $branch,
                        $branch->distanceInKmFrom($filters->latitude, $filters->longitude),
                    ])
                    ->reject(fn (array $pair) => $pair[1] === null)
                    ->sortBy(fn (array $pair) => $pair[1])
                    ->first();

                // Null when the organization has no branch with coordinates
                // on file at all - it still belongs on a distance-sorted
                // board, it just sorts to the bottom with no distance shown.
                $rate->nearest_branch = $nearest === null ? null : $nearest[0];
                $rate->distance_km = $nearest === null ? null : round($nearest[1], 2);

                continue;
            }

            $candidates = $branches
                ->filter(fn (Branch $branch) => $branch->latitude !== null && $branch->longitude !== null)
                ->when($filters->city !== null, fn ($rows) => $rows->where('city', $filters->city));

            $rate->nearest_branch = $candidates->count() === 1 ? $candidates->first() : null;
            $rate->distance_km = null;
        }

        return $rates;
    }

    /**
     * When each rate last actually moved, as opposed to when it was last
     * looked at.
     *
     * History is only appended when buy or sell changed, so the newest reading
     * is the last change - the more useful of the two facts. "Checked 22 hours
     * ago" is true of every organization at once; "unchanged for a week"
     * separates them.
     *
     * One grouped query for the whole board rather than one per row.
     *
     * @param  Collection<int, CurrencyRate>  $rates
     * @return Collection<int, CurrencyRate>
     */
    private function withLastChanged(Collection $rates): Collection
    {
        if ($rates->isEmpty()) {
            return $rates;
        }

        $changed = CurrencyRateHistory::query()
            ->whereIn('organization_id', $rates->pluck('organization_id')->unique())
            ->where('currency_id', $rates->first()->currency_id)
            ->where('rate_type', $rates->first()->rate_type)
            ->groupBy('organization_id')
            ->selectRaw('organization_id, MAX(recorded_at) as last_changed')
            ->pluck('last_changed', 'organization_id');

        foreach ($rates as $rate) {
            // A rate with no history has not been seen to move since we
            // started recording, which is not the same as never having
            // changed - so it stays null and the client says nothing.
            $rate->changed_at = $changed[$rate->organization_id] ?? null;
        }

        return $rates;
    }

    /**
     * A name search, applied in memory.
     *
     * Fourteen rows is the most this board ever holds, so this is a filter
     * over what is already loaded rather than a query - which is also why it
     * is kept out of the cache key.
     *
     * @param  Collection<int, CurrencyRate>  $rates
     * @return Collection<int, CurrencyRate>
     */
    private function applySearch(Collection $rates, RateFilters $filters): Collection
    {
        if ($filters->search === '') {
            return $rates;
        }

        $needle = mb_strtolower($filters->search);

        return $rates->filter(
            fn (CurrencyRate $rate) => str_contains(mb_strtolower($rate->organization->name), $needle)
        )->values();
    }

    /**
     * @param  Collection<int, CurrencyRate>  $rates
     * @return Collection<int, CurrencyRate>
     */
    private function sort(Collection $rates, RateFilters $filters): Collection
    {
        $descending = $filters->direction->isDescending();

        $key = match ($filters->sort) {
            RateSort::BEST => fn (CurrencyRate $rate) => (float) $rate->{$filters->intent->column()},
            RateSort::BUY => fn (CurrencyRate $rate) => (float) $rate->buy_rate,
            RateSort::SELL => fn (CurrencyRate $rate) => (float) $rate->sell_rate,
            RateSort::SPREAD => fn (CurrencyRate $rate) => (float) $rate->sell_rate - (float) $rate->buy_rate,
            // A rate with no reading time is not a fresh one, so it sorts as
            // though it were infinitely old rather than infinitely new.
            RateSort::UPDATED => fn (CurrencyRate $rate) => $rate->scraped_at?->getTimestamp() ?? 0,
            RateSort::NAME => fn (CurrencyRate $rate) => mb_strtolower($rate->organization->name),
            // An organization with no located branch sorts last either way -
            // "unknown distance" is not "nearby".
            RateSort::DISTANCE => fn (CurrencyRate $rate) => $rate->distance_km ?? INF,
        };

        if ($filters->sort === RateSort::DISTANCE) {
            // INF must stay at the bottom even when the order is reversed.
            return $rates
                ->sortBy(fn (CurrencyRate $rate) => [$rate->distance_km === null, $descending ? -($rate->distance_km ?? 0) : ($rate->distance_km ?? 0)])
                ->values();
        }

        return $rates->sortBy($key, SORT_REGULAR, $descending)->values();
    }
}
