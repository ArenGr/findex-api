<?php

namespace App\Domain\Insurance\Services;

use App\Domain\Insurance\Data\MarketQuoteDetails;
use App\Domain\Insurance\Data\QuoteIdentity;
use App\Enums\OrganizationType;
use App\Models\AutoInsuranceQuote;
use App\Models\AutoInsuranceRequest;
use App\Models\Organization;
use Illuminate\Support\Facades\Cache;

/**
 * Prices every insurer for one request.
 *
 * Run synchronously, and that is not only about showing results immediately: a
 * queued job's payload is serialized into the jobs table in plain text, and
 * this call carries the owner's ID number and their bank account. Both refuse
 * to serialize for exactly that reason, so moving this onto a queue fails
 * loudly rather than quietly logging them to the database.
 */
class AutoInsuranceQuoting
{
    public function __construct(private readonly MarketQuoteSource $market) {}

    public function isAvailable(): bool
    {
        return $this->market->isAvailable();
    }

    /**
     * @throws QuoteInputRejected
     */
    public function quote(
        AutoInsuranceRequest $request,
        QuoteIdentity $identity,
        MarketQuoteDetails $details,
    ): void {
        $premiums = $this->premiums($request, $identity, $details);

        $insurers = Organization::query()
            ->active()
            ->where('type', OrganizationType::INSURANCE)
            ->get();

        foreach ($insurers as $insurer) {
            $premium = $premiums[$insurer->slug] ?? null;

            /*
             * A declined row is written rather than skipped. "We asked six
             * insurers and one would not price this" is a more honest results
             * page than five rows and no account of where the sixth went.
             */
            AutoInsuranceQuote::updateOrCreate(
                [
                    'auto_insurance_request_id' => $request->id,
                    'organization_id' => $insurer->id,
                ],
                [
                    'status' => $premium === null
                        ? AutoInsuranceQuote::STATUS_DECLINED
                        : AutoInsuranceQuote::STATUS_QUOTED,
                    'premium_amount' => $premium,
                    'premium_currency' => $premium === null ? null : 'AMD',
                    'policy_term_months' => $request->contract_term_months,
                    'responded_at' => now(),
                ],
            );
        }
    }

    /**
     * Premiums, cached on a digest of the inputs rather than the inputs.
     *
     * Worth caching because a single upstream prices the whole market: a
     * refresh, a retry after a transient error, or two people asking about the
     * same vehicle should not each cost a fresh call. Tariffs do not move
     * minute to minute, so a short window is invisible.
     *
     * Keyed on a hash, never the raw values - a cache keyed on plates and ID
     * numbers is a database of plates and ID numbers, sitting somewhere nobody
     * thinks of as a database.
     *
     * @return array<string, string>
     */
    private function premiums(
        AutoInsuranceRequest $request,
        QuoteIdentity $identity,
        MarketQuoteDetails $details,
    ): array {
        $ttl = (int) config('insurance.quote_cache_ttl');

        if ($ttl <= 0) {
            return $this->market->premiums($request, $identity, $details);
        }

        return Cache::remember(
            'insurance.premiums.'.$identity->cacheDigest($request->contract_term_months),
            $ttl,
            fn () => $this->market->premiums($request, $identity, $details),
        );
    }
}
