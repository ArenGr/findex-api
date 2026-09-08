<?php

namespace App\Domain\Exchange\Services;

use App\Exceptions\DomainException;
use App\Models\Currency;
use App\Models\ExchangeQuoteRequest;
use App\Models\User;

/**
 * Asking offices to beat their board.
 *
 * The two refusals here both happen before anything is written, for the same
 * reason as travel: telling somebody afterwards that their request was too
 * small or that nobody deals in their currency is worse than telling them
 * first.
 */
class ExchangeRequestSubmission
{
    public function __construct(private readonly ExchangePartnerMatching $partners) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{request: ExchangeQuoteRequest, partners: int}
     */
    public function submit(array $input, ?User $user): array
    {
        $currency = Currency::query()
            ->active()
            ->whereRaw('UPPER(code) = ?', [strtoupper($input['currency_code'])])
            ->first();

        if ($currency === null) {
            throw new DomainException(
                'CURRENCY_NOT_BROKERED',
                'We do not broker exchanges in that currency.',
                status: 422,
            );
        }

        $this->assertLargeEnough($currency, (float) $input['amount']);

        $request = new ExchangeQuoteRequest([
            'user_id' => $user?->id,
            'guest_email' => $user ? null : ($input['guest_email'] ?? null),
            'locale' => $input['locale'] ?? 'hy',
            'currency_id' => $currency->id,
            'amount' => $input['amount'],
            'rate_field' => $input['rate_field'],
            'preferred_city' => $input['preferred_city'] ?? null,
            'notes' => $input['notes'] ?? null,
            'expires_at' => now()->addMinutes($this->validForMinutes($input['valid_for'] ?? null)),
        ]);

        $partnerCount = $this->partners->countFor($request);

        if ($partnerCount === 0) {
            throw new DomainException(
                'NO_OFFICES_FOR_REQUEST',
                'No exchange office is currently quoting this currency.',
                status: 422,
            );
        }

        $request->save();

        return ['request' => $request, 'partners' => $partnerCount];
    }

    /**
     * Below the bar the transaction is not worth an office renegotiating for,
     * and sending it anyway teaches them to ignore the channel.
     */
    private function assertLargeEnough(Currency $currency, float $amount): void
    {
        $minimum = config('exchange-quotes.minimum_amounts')[$currency->code] ?? null;

        if ($minimum === null) {
            throw new DomainException(
                'CURRENCY_NOT_BROKERED',
                'We do not broker exchanges in that currency.',
                status: 422,
            );
        }

        if ($amount < $minimum) {
            throw new DomainException(
                'BELOW_MINIMUM',
                "Requests start at {$minimum} {$currency->code}.",
                status: 422,
                context: ['minimum' => $minimum, 'currency' => $currency->code],
            );
        }
    }

    private function validForMinutes(?string $key): int
    {
        $windows = config('exchange-quotes.valid_for_minutes');

        return $windows[$key] ?? $windows[config('exchange-quotes.default_valid_for')];
    }
}
