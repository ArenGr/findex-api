<?php

namespace App\Domain\Insurance\Data;

use JsonSerializable;

/**
 * The extra details some insurers demand before they will quote at all.
 *
 * One insurer's calculator will not return a premium without a phone number,
 * an email address and a bank account number - the last of which is far more
 * than a price comparison has any business asking for.
 *
 * That is why this is its own object rather than three more request fields:
 * it makes the boundary visible, and it makes the decision to ask for a bank
 * account something somebody has to look at rather than something that
 * accumulated.
 *
 * Like QuoteIdentity, none of it is ever stored: the bank account number in
 * particular exists only for the length of the outbound call.
 */
final class MarketQuoteDetails implements JsonSerializable
{
    use RedactsSensitiveValues;

    public function __construct(
        #[\SensitiveParameter]
        public readonly string $phone,
        #[\SensitiveParameter]
        public readonly string $email,
        #[\SensitiveParameter]
        public readonly string $bankAccountNumber,
    ) {}
}
