<?php

namespace App\Domain\Travel\Services;

use App\Enums\OrganizationType;
use App\Models\Organization;
use App\Models\QuoteRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which agencies a request should go to.
 *
 * This is the rule the whole marketplace turns on. Too narrow and a traveller
 * is told nobody covers their destination when somebody does; too wide and
 * agencies get leads they have said they do not want, and stop reading any of
 * them.
 */
class TravelPartnerMatching
{
    /**
     * How many agencies one request may be sent to.
     *
     * A cap because a traveller cannot read thirty offers, and because a
     * request that reaches everybody makes every one of them less likely to
     * bother answering.
     */
    public const MAX_PARTNERS_PER_REQUEST = 8;

    /** @return Collection<int, Organization> */
    public function forRequest(QuoteRequest $request): Collection
    {
        return $this->query(
            $request->destinations() ?: null,
            $request->partySize(),
            $request->matchingBudgetCeiling(),
        )
            // Shuffled rather than ordered, so the same few agencies do not
            // take every lead by virtue of being alphabetically first.
            ->inRandomOrder()
            ->limit(self::MAX_PARTNERS_PER_REQUEST)
            ->get();
    }

    /** How many would receive it, without pulling the rows. */
    public function countForRequest(QuoteRequest $request): int
    {
        return min(
            self::MAX_PARTNERS_PER_REQUEST,
            $this->query(
                $request->destinations() ?: null,
                $request->partySize(),
                $request->matchingBudgetCeiling(),
            )->count(),
        );
    }

    /**
     * @param  array<int, string>|null  $countries  Several destinations match an
     *   agency serving *any* of them, not all - an agency covering one leg of
     *   the trip still has something worth quoting. Null means "anywhere",
     *   which is what a traveller open to suggestions is saying, and every
     *   agency serving any active destination is then a candidate.
     */
    public function query(?array $countries, ?int $partySize = null, ?float $budgetAmd = null): Builder
    {
        return Organization::query()
            ->active()
            ->where('type', OrganizationType::TOURISM)

            /*
             * Reachable one way or the other: a connected Telegram chat we can
             * push to, or a dashboard account that can find the request in
             * their inbox. Before that inbox existed Telegram was the only way
             * to answer, so requiring it was the same as requiring
             * reachability. It is not any more, and an agency working from the
             * dashboard would silently receive nothing.
             */
            ->where(fn (Builder $query) => $query
                ->whereNotNull('telegram_chat_id')
                ->orWhereHas('users'))

            ->whereHas('tourismDestinations', fn (Builder $query) => $query
                ->active()
                ->when($countries !== null, fn (Builder $q) => $q->whereIn('country_code', $countries)))

            /*
             * A stated floor excludes a lead that cannot clear it - including
             * one that says nothing at all. That is deliberate: an agency
             * asking for parties of four and up has said they do not want to
             * read about a couple, and a request with no party size is not
             * evidence that it is a large one.
             */
            ->where(function (Builder $query) use ($partySize) {
                $query->whereNull('min_lead_party_size');

                if ($partySize !== null) {
                    $query->orWhere('min_lead_party_size', '<=', $partySize);
                }
            })
            ->where(function (Builder $query) use ($budgetAmd) {
                $query->whereNull('min_lead_budget_amd');

                if ($budgetAmd !== null) {
                    $query->orWhere('min_lead_budget_amd', '<=', $budgetAmd);
                }
            });
    }

    /**
     * The countries at least one reachable agency will currently quote for.
     *
     * Used to tell somebody up front that a destination has nobody behind it,
     * rather than taking their details and telling them afterwards.
     *
     * @return array<int, string>
     */
    public function servedCountries(): array
    {
        return $this->query(null)
            ->with('tourismDestinations')
            ->get()
            ->flatMap(fn (Organization $organization) => $organization->tourismDestinations
                ->where('is_paused', false)
                ->pluck('country_code'))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
