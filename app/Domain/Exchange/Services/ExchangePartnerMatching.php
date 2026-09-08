<?php

namespace App\Domain\Exchange\Services;

use App\Enums\OrganizationType;
use App\Enums\RateType;
use App\Models\Currency;
use App\Models\ExchangeQuoteRequest;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which offices can be asked to beat their posted rate.
 *
 * Deliberately exchange offices only, not the full set of organizations that
 * publish rates. A bank's counter rate is set centrally and a branch cannot
 * renegotiate it; asking one to is asking a question nobody there can answer.
 */
class ExchangePartnerMatching
{
    public const MAX_PARTNERS_PER_REQUEST = 8;

    /** @return Collection<int, Organization> */
    public function forRequest(ExchangeQuoteRequest $request): Collection
    {
        return $this->query($request->currency_id, $request->preferred_city)
            ->inRandomOrder()
            ->limit(self::MAX_PARTNERS_PER_REQUEST)
            ->get();
    }

    public function countFor(ExchangeQuoteRequest $request): int
    {
        return min(
            self::MAX_PARTNERS_PER_REQUEST,
            $this->query($request->currency_id, $request->preferred_city)->count(),
        );
    }

    public function query(int $currencyId, ?string $city = null): Builder
    {
        return Organization::query()
            ->active()
            ->where('type', OrganizationType::EXCHANGE)

            // Reachable, on the same terms as travel: a connected chat or
            // somebody who can read the dashboard.
            ->where(fn (Builder $query) => $query
                ->whereNotNull('telegram_chat_id')
                ->orWhereHas('users'))

            /*
             * Currently publishing a cash rate for this currency. An office
             * that does not deal in it has nothing to renegotiate, and one
             * whose board has gone quiet is not somewhere to send anybody.
             */
            ->whereHas('currencyRates', fn (Builder $rates) => $rates
                ->where('currency_id', $currencyId)
                ->where('rate_type', RateType::CASH))

            ->when($city, fn (Builder $query, string $where) => $query->whereHas(
                'branches',
                fn (Builder $branches) => $branches->active()->where('city', $where),
            ));
    }

    /**
     * Currencies somebody can actually ask about right now: brokered by us,
     * and quoted in cash by at least one reachable office.
     *
     * @return array<int, string>
     */
    public function availableCurrencies(): array
    {
        $brokered = array_keys(config('exchange-quotes.minimum_amounts'));

        return Currency::query()
            ->active()
            ->whereIn('code', $brokered)
            ->inDisplayOrder()
            ->get()
            ->filter(fn (Currency $currency) => $this->query($currency->id)->exists())
            ->pluck('code')
            ->values()
            ->all();
    }
}
