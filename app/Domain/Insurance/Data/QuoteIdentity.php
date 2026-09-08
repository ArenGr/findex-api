<?php

namespace App\Domain\Insurance\Data;

use JsonSerializable;

/**
 * The two identifiers an insurer needs to price compulsory motor TPL: the
 * vehicle's plate and the owner's passport, ID or PSC number.
 *
 * These are deliberately not columns on AutoInsuranceRequest. Insurers resolve
 * the vehicle and the owner's bonus-malus class out of the Motor Insurers'
 * Bureau registry themselves, so the pair is only ever an input to that
 * lookup - once a premium comes back, nothing here reads them again.
 *
 * So they live in this object, for the length of one HTTP request, and go no
 * further. See RedactsSensitiveValues for how that is enforced.
 *
 * Both values are upper-cased and trimmed on the way in. The Bureau rejects a
 * lower-cased plate outright with "Wrong plate number", and its own form
 * quietly upper-cases the field as somebody types - so the canonical form is
 * made the only form that exists here.
 */
final class QuoteIdentity implements JsonSerializable
{
    use RedactsSensitiveValues;

    public readonly string $plateNumber;

    public readonly string $idNumber;

    public function __construct(
        #[\SensitiveParameter]
        string $plateNumber,
        #[\SensitiveParameter]
        string $idNumber,
    ) {
        $this->plateNumber = mb_strtoupper(trim($plateNumber));
        $this->idNumber = mb_strtoupper(trim($idNumber));
    }

    /**
     * A cache key that is not the values.
     *
     * Premiums are worth caching - a refresh, a retry after a transient error,
     * or two people asking about the same vehicle should not each cost a fresh
     * pair of upstream calls - but a cache keyed on a plate and an ID number
     * is a database of plates and ID numbers. Hashing makes the key useless to
     * anybody who reads it and still identical for the same inputs.
     */
    public function cacheDigest(int $termMonths): string
    {
        return hash('sha256', implode('|', [$this->plateNumber, $this->idNumber, $termMonths]));
    }
}
