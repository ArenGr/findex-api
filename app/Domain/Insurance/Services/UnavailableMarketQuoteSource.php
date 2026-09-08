<?php

namespace App\Domain\Insurance\Services;

use App\Domain\Insurance\Data\MarketQuoteDetails;
use App\Domain\Insurance\Data\QuoteIdentity;
use App\Models\AutoInsuranceRequest;

/**
 * No pricing, and it says so.
 *
 * The default until the live source is migrated with the rest of the outbound
 * integrations. It reports unavailable rather than returning an empty premium
 * set, so the page can say "we cannot price this right now" instead of showing
 * six insurers who all appear to have declined - which would be a lie about
 * six businesses.
 */
class UnavailableMarketQuoteSource implements MarketQuoteSource
{
    public function premiums(
        AutoInsuranceRequest $request,
        QuoteIdentity $identity,
        MarketQuoteDetails $details,
    ): array {
        return [];
    }

    public function isAvailable(): bool
    {
        return false;
    }
}
