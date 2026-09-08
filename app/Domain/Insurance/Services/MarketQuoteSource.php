<?php

namespace App\Domain\Insurance\Services;

use App\Domain\Insurance\Data\MarketQuoteDetails;
use App\Domain\Insurance\Data\QuoteIdentity;
use App\Models\AutoInsuranceRequest;

/**
 * Where premiums come from.
 *
 * Compulsory motor TPL in Armenia is priced against the Motor Insurers'
 * Bureau, so one upstream call prices the whole market rather than one call
 * per insurer. That is the shape this interface exists to keep: a source
 * returns every insurer's premium at once, and there is no per-insurer
 * integration for one insurer's quirk to break.
 *
 * @return array<string, string> organization slug => premium amount
 */
interface MarketQuoteSource
{
    /**
     * @throws QuoteInputRejected when the upstream rejects the plate, ID,
     *                            bank details or email the visitor supplied -
     *                            which is a form error, not a failure.
     *
     * @return array<string, string>
     */
    public function premiums(
        AutoInsuranceRequest $request,
        QuoteIdentity $identity,
        MarketQuoteDetails $details,
    ): array;

    /** Whether this source can price anything at all right now. */
    public function isAvailable(): bool;
}
