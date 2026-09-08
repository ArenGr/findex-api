<?php

namespace App\Domain\Mortgages\Data;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The borrower's situation a set of offers is ranked against.
 *
 * Every field except the amount and term has a default, so a page with no
 * form input can still rank against a representative scenario - which is what
 * makes the first, server-rendered view of the table meaningful rather than
 * empty.
 */
final class MortgageScenario
{
    public function __construct(
        public readonly float $amount,
        public readonly int $termMonths,
        public readonly ?float $downPaymentPercent = null,
        public readonly string $currency = 'AMD',
        public readonly string $category = 'secondary_market',
        private readonly ?CarbonInterface $asOf = null,
    ) {}

    /**
     * The neutral default: a mid-size AMD resale purchase over twenty years
     * with thirty percent down. Defined once, here, so the figure the page
     * first renders and the figure the API ranks against cannot drift apart.
     */
    public static function standard(string $currency = 'AMD', string $category = 'secondary_market'): self
    {
        return new self(
            amount: 30_000_000,
            termMonths: 240,
            downPaymentPercent: 30,
            currency: $currency,
            category: $category,
        );
    }

    public function asOf(): CarbonInterface
    {
        return $this->asOf ?? CarbonImmutable::now();
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'amount' => $this->amount,
            'term_months' => $this->termMonths,
            'down_payment_percent' => $this->downPaymentPercent,
            'currency' => $this->currency,
            'category' => $this->category,
        ];
    }
}
